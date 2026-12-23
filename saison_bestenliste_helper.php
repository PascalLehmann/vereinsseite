<?php
/**
 * Automatische Saisonbestenliste (Einzelwertung) aus Sportwinner.
 *
 *  - Aktuelle Saison: woechentlich montags im Zeitraum 01.09.-01.05. aus
 *    command=GetSchnitt geholt und in `saison_bestenliste_cache` (JSON) abgelegt.
 *    Durchsucht werden ALLE Ligen der Saison (ein Spieler kann in mehreren
 *    Mannschaften/Ligen spielen); die Werte eines Spielers werden zusammengefuehrt
 *    (Spiele summiert, Schnitt gewichtet, bestes Einzelergebnis = Maximum).
 *    Ausgeloest per CLI (bin/refresh_bestenliste.php, fuer einen Plesk-Task) ODER
 *    lazy beim ersten Seitenaufruf ab Montag.
 *  - Zurueckliegende Saisons: fest in data/bestenliste_historie.php.
 *  - Angezeigt werden nur Spieler, die zu einem aktiven oder passiven Mitglied
 *    passen (Zuordnung ueber den Namen, siehe bl_match_mitglied()).
 *
 * Erwartet eine offene PDO-Verbindung ($pdo aus db.php).
 */

require_once __DIR__ . '/sportwinner_helper.php';
require_once __DIR__ . '/saison_helper.php';

/**
 * Gehoert der Klubname zu unserem Verein? Strenger als BL_TEAM_REGEX: "Eisingen"
 * allein reicht nicht, weil ueber alle Ligen hinweg auch fremde Vereine aus Eisingen
 * auftauchen (z.B. "KC 84 Eisingen"). Unsere Mannschaften heissen immer
 * "...Nüünerkiller..." oder "...9Killer...".
 */
function bl_ist_unser_klub(string $name): bool
{
    return (bool) preg_match('/n[üu]{1,2}nerkiller|9\s?killer/iu', $name);
}

/* ------------------------------------------------------------------ Historie */

/** @return array<string,array{sw_saison_id:string,sw_liga_id:string,liga:string,klub:string,spieler:array}> */
function getSaisonBestenlisteHistorie(): array
{
    static $h = null;
    if ($h === null) {
        $f = __DIR__ . '/data/bestenliste_historie.php';
        $h = is_file($f) ? (array) (require $f) : [];
    }
    return $h;
}

/* --------------------------------------------------------------- Zeitfenster */

/** true, wenn das Datum im Abruf-Zeitraum 01.09.-01.05. liegt (ausserhalb: Saisonpause). */
function bl_fenster_aktiv(?DateTimeImmutable $d = null): bool
{
    $d = $d ?? new DateTimeImmutable('today');
    $m = (int) $d->format('n');
    $day = (int) $d->format('j');
    if ($m >= 9 || $m < 5) {
        return true;
    }
    return $m === 5 && $day === 1;
}

/** Datum des juengsten (heutigen oder vergangenen) Montags, 00:00 Uhr. */
function bl_letzter_montag(?DateTimeImmutable $d = null): DateTimeImmutable
{
    $d = ($d ?? new DateTimeImmutable('now'))->setTime(0, 0, 0);
    return $d->modify('-' . ((int) $d->format('N') - 1) . ' days');
}

/* ------------------------------------------------------------------- Refresh */

/** Aktuelle Saison inkl. Sportwinner-IDs (getSaisons() liefert die nicht). */
function bl_aktuelle_saison(PDO $pdo): ?array
{
    $s = $pdo->query(
        "SELECT id, label, sw_saison_id, sw_liga_id FROM saisons WHERE ist_aktuell = 1
         ORDER BY start_jahr DESC LIMIT 1"
    )->fetch(PDO::FETCH_ASSOC);
    return $s ?: null;
}

function bl_cache_lesen(PDO $pdo, int $saisonId): array
{
    $st = $pdo->prepare("SELECT daten FROM saison_bestenliste_cache WHERE saison_id = ?");
    $st->execute([$saisonId]);
    $j = $st->fetchColumn();
    $d = $j ? json_decode((string) $j, true) : [];
    return is_array($d) ? $d : [];
}

function bl_cache_stand(PDO $pdo, int $saisonId): ?string
{
    $st = $pdo->prepare("SELECT aktualisiert_am FROM saison_bestenliste_cache WHERE saison_id = ?");
    $st->execute([$saisonId]);
    return $st->fetchColumn() ?: null;
}

/** true, wenn im Zeitfenster und der Cache aelter ist als der juengste Montag. */
function bl_refresh_faellig(PDO $pdo, int $saisonId): bool
{
    if (!bl_fenster_aktiv()) {
        return false;
    }
    $ts = bl_cache_stand($pdo, $saisonId);
    if (!$ts) {
        return true;
    }
    return new DateTimeImmutable($ts) < bl_letzter_montag();
}

/**
 * Alle Ligen einer Sportwinner-Saison (art=1: NBKV-Ligen) als [['id'=>..,'name'=>..], ...].
 */
function bl_sw_ligen(string $swSaisonId): array
{
    $raw = fetchSportwinnerAPI([
        'command'   => 'GetLigaArray',
        'id_saison' => $swSaisonId,
        'id_bezirk' => 0,
        'art'       => 1,
        'favorit'   => '',
    ]);
    $out = [];
    foreach ($raw as $l) {
        if (is_array($l) && isset($l[0], $l[2]) && is_numeric($l[0])) {
            // Klartext speichern (landet u.a. in mitglieder.best_120_ort); Escaping erst bei der Ausgabe
            $out[] = [
                'id'   => (string) $l[0],
                'name' => html_entity_decode(trim(cleanSportwinnerHtml($l[2])), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            ];
        }
    }
    return $out;
}

/**
 * Fuehrt die Einzelwertungen mehrerer Ligen zu einer Liste je Spieler zusammen.
 * Schluessel ist der normalisierte Name (Reihenfolge/Gross-Klein egal).
 *
 * @param array<int,array{id:string,name:string,rows:array}> $proLiga
 * @return array<int,array{name:string,name_sw:string,klub:string,spiele:int,schnitt:float,
 *                          best:int,best_liga:string,ligen:array}>
 */
function bl_spieler_zusammenfuehren(array $proLiga): array
{
    $map = [];
    foreach ($proLiga as $liga) {
        foreach ($liga['rows'] as $r) {
            $key = implode(' ', swNameTokens($r['name_sw']));
            if ($key === '') {
                continue;
            }
            if (!isset($map[$key])) {
                $map[$key] = [
                    'name' => $r['name'], 'name_sw' => $r['name_sw'], 'klub' => $r['klub'],
                    'spiele' => 0, 'summe' => 0.0, 'best' => 0, 'best_liga' => '', 'ligen' => [],
                ];
            }
            $m = &$map[$key];
            $m['spiele'] += (int) $r['spiele'];
            $m['summe']  += (float) $r['schnitt'] * (int) $r['spiele'];
            if ((int) $r['best'] > $m['best']) {
                $m['best'] = (int) $r['best'];
                $m['best_liga'] = $liga['name'];
            }
            $m['ligen'][] = [
                'liga_id' => $liga['id'], 'liga' => $liga['name'],
                'spiele'  => (int) $r['spiele'], 'schnitt' => (float) $r['schnitt'], 'best' => (int) $r['best'],
            ];
            unset($m);
        }
    }

    $out = [];
    foreach ($map as $m) {
        $m['schnitt'] = $m['spiele'] > 0 ? round($m['summe'] / $m['spiele'], 2) : 0.0;
        unset($m['summe']);
        $out[] = $m;
    }
    return $out;
}

/**
 * Holt die Einzelwertung der aktuellen Saison aus Sportwinner – ueber ALLE Ligen der
 * Saison, nicht nur die in saisons.sw_liga_id hinterlegte – und schreibt sie in den
 * Cache. Ohne $force nur, wenn bl_refresh_faellig() zutrifft – sonst wird der
 * gespeicherte Stand zurueckgegeben (auch bei API-Ausfall oder Abbruch).
 *
 * @param array|null $info Wird (falls uebergeben) mit Kennzahlen gefuellt:
 *        ligen (Anzahl durchsucht), ligen_mit_spielern (Namen), abgebrochen (bool),
 *        api_fehler (bool), aktualisiert (bool), all_time (Anzahl neuer Bestwerte)
 * @return array<int,array{name:string,name_sw:string,klub:string,spiele:int,schnitt:float,
 *                          best:int,best_liga:string,ligen:array}>
 */
function refreshSaisonBestenliste(PDO $pdo, bool $force = false, ?array &$info = null): array
{
    $info = [
        'ligen' => 0, 'ligen_mit_spielern' => [], 'abgebrochen' => false,
        'api_fehler' => false, 'aktualisiert' => false, 'all_time' => 0,
    ];

    $s = bl_aktuelle_saison($pdo);
    if (!$s) {
        return [];
    }
    $saisonId = (int) $s['id'];

    if (!$force && !bl_refresh_faellig($pdo, $saisonId)) {
        return bl_cache_lesen($pdo, $saisonId);
    }
    if (empty($s['sw_saison_id'])) {
        return bl_cache_lesen($pdo, $saisonId);
    }

    // Zeitstempel sofort anheben -> kein Ansturm paralleler Abrufe an einem Montag.
    $pdo->prepare(
        "INSERT INTO saison_bestenliste_cache (saison_id, daten) VALUES (:sid, JSON_ARRAY())
         ON DUPLICATE KEY UPDATE aktualisiert_am = CURRENT_TIMESTAMP"
    )->execute([':sid' => $saisonId]);

    // Zeitbudget: Der Seitenaufruf (lazy) darf nicht lange haengen, der manuelle/CLI-Lauf schon.
    $budget = $force ? 90 : 12;
    if ($force && PHP_SAPI !== 'cli') {
        @set_time_limit(180);
    }
    $start = microtime(true);

    $ligen = bl_sw_ligen((string) $s['sw_saison_id']);
    // Die hinterlegte Haupt-Liga auch dann beruecksichtigen, wenn sie nicht in der Liste steht.
    if (!empty($s['sw_liga_id']) && !in_array((string) $s['sw_liga_id'], array_column($ligen, 'id'), true)) {
        $ligen[] = ['id' => (string) $s['sw_liga_id'], 'name' => ''];
    }
    if (!$ligen) {
        $info['api_fehler'] = true;
        return bl_cache_lesen($pdo, $saisonId); // API-Ausfall -> alten Stand behalten
    }

    $proLiga = [];
    $irgendeineAntwort = false;
    foreach ($ligen as $liga) {
        if (microtime(true) - $start > $budget) {
            $info['abgebrochen'] = true;
            break;
        }
        $params = [
            'command'     => 'GetSchnitt',
            'id_saison'   => $s['sw_saison_id'],
            'id_klub'     => 0,
            'id_liga'     => $liga['id'],
            'sort'        => 0,
            'nr_spieltag' => 100,
            'anzahl'      => 1,
        ];
        $raw = fetchSportwinnerAPI($params);
        if (!$raw) {
            usleep(300000);
            $raw = fetchSportwinnerAPI($params); // einmal wiederholen (Aussetzer vs. leere Liga)
        }
        $info['ligen']++;
        if (!$raw) {
            continue;
        }
        $irgendeineAntwort = true;

        $unsere = array_values(array_filter(
            parseSchnittZeilen($raw),
            static fn($r) => bl_ist_unser_klub($r['klub'])
        ));
        if ($unsere) {
            $proLiga[] = ['id' => $liga['id'], 'name' => $liga['name'], 'rows' => $unsere];
            $info['ligen_mit_spielern'][] = $liga['name'] !== '' ? $liga['name'] : ('Liga ' . $liga['id']);
        }
        usleep(40000);
    }

    // Unvollstaendiger oder fehlgeschlagener Durchlauf -> den bisherigen Stand NICHT ueberschreiben
    if (!$irgendeineAntwort) {
        $info['api_fehler'] = true;
        return bl_cache_lesen($pdo, $saisonId);
    }
    if ($info['abgebrochen']) {
        return bl_cache_lesen($pdo, $saisonId);
    }

    $spieler = bl_spieler_zusammenfuehren($proLiga);

    $pdo->prepare(
        "INSERT INTO saison_bestenliste_cache (saison_id, daten) VALUES (:sid, :d)
         ON DUPLICATE KEY UPDATE daten = VALUES(daten), aktualisiert_am = CURRENT_TIMESTAMP"
    )->execute([':sid' => $saisonId, ':d' => json_encode($spieler, JSON_UNESCAPED_UNICODE)]);
    $info['aktualisiert'] = true;

    // All-Time 120: nur nach oben, nur bei eindeutigem Namens-Match (Score 2) und nur
    // fuer aktive/passive Mitglieder. Es zaehlt das beste Ergebnis ueber alle Ligen.
    $mitglieder = bl_aktive_mitglieder($pdo, true);
    $upd = $pdo->prepare(
        "UPDATE mitglieder
            SET best_120_wert = :w, best_120_datum = NULL, best_120_ort = :o
          WHERE id = :id AND status IN ('aktiv', 'passiv')
            AND (best_120_wert IS NULL OR best_120_wert < :w2)"
    );
    foreach ($spieler as $r) {
        if ((int) $r['best'] <= 0) {
            continue;
        }
        $m = bl_match_mitglied($r['name_sw'], $mitglieder);
        if ($m && $m['score'] === 2) {
            $upd->execute([
                ':w'  => (int) $r['best'],
                ':o'  => 'Ligaspiel Saison ' . $s['label'] . ($r['best_liga'] !== '' ? ' (' . $r['best_liga'] . ')' : ''),
                ':id' => $m['id'],
                ':w2' => (int) $r['best'],
            ]);
            $info['all_time'] += $upd->rowCount();
        }
    }

    return $spieler;
}

/* ------------------------------------------------------ Mitglieder-Zuordnung */

/**
 * Aktive und passive Mitglieder (ausgeschiedene sind bewusst draussen).
 * @return array<int,array{id:int,vorname:string,nachname:string}>
 */
function bl_aktive_mitglieder(PDO $pdo, bool $frisch = false): array
{
    static $cache = null;
    if ($cache === null || $frisch) {
        $cache = $pdo->query(
            "SELECT id, vorname, nachname FROM mitglieder WHERE status IN ('aktiv', 'passiv')"
        )->fetchAll(PDO::FETCH_ASSOC);
    }
    return $cache;
}

/**
 * Ordnet einen Sportwinner-Namen einem Mitglied zu.
 *
 * Score 2 = Nachname und Vorname passen exakt (oder der Vorname ist eine bekannte
 * Namensvariante, "Bernd" = "Bernhard"). Score 1 = Nachname passt und der Vorname
 * ist eine Abkuerzung/Kurzform ("Bernd" ~ "Bernhard", "D." ~ "Dieter"). Passt der
 * Vorname gar nicht (anderer Spieler gleichen Nachnamens), gibt es KEINE Zuordnung –
 * anders als swNameMatchScore(), das so einen Fall als "unsicher" (1) meldet.
 *
 * @return array{id:int,score:int,name:string}|null  name = "Vorname Nachname" laut Mitgliederliste
 */
function bl_match_mitglied(string $swName, array $mitglieder): ?array
{
    $swTokens = swNameTokens($swName);
    if (!$swTokens) {
        return null;
    }
    $best = null;
    foreach ($mitglieder as $m) {
        $sc = swNameMatchScore($swName, (string) $m['vorname'], (string) $m['nachname']);
        if ($sc === 1) {
            // Nur die "Kurzform"-Faelle durchlassen, nicht "Vorname passt gar nicht"
            $rest = array_values(array_diff($swTokens, swNameTokens((string) $m['nachname'])));
            $sc = 0;
            foreach (swNameTokens((string) $m['vorname']) as $vt) {
                foreach ($rest as $rt) {
                    $short = min(strlen($vt), strlen($rt));
                    if ($short >= 1 && strncmp($vt, $rt, min(3, $short)) === 0) {
                        $sc = 1;
                        break 2;
                    }
                }
            }
        }
        if ($sc > 0 && ($best === null || $sc > $best['score'])) {
            $best = [
                'id'    => (int) $m['id'],
                'score' => $sc,
                'name'  => trim($m['vorname'] . ' ' . $m['nachname']),
            ];
        }
    }
    return $best;
}

/* -------------------------------------------------------- Fuer die Ausgabe */

/**
 * Liefert die Bestenliste einer Saison (per Label) samt Meta-Angaben.
 * Historie-Datei hat Vorrang; sonst die aktuelle Saison live/aus dem Cache.
 *
 * Es werden nur Spieler geliefert, die zu einem aktiven oder passiven Mitglied
 * passen (`mitglied_id` ist dann gesetzt); bei eindeutiger Zuordnung steht in `name`
 * der Name aus der Mitgliederliste (`name_sw` behaelt die Sportwinner-Schreibweise). Wer nicht (mehr) im Verein ist, bleibt
 * draussen; `ausgeblendet` nennt die Anzahl.
 *
 * @return array{quelle:string,liga:string,klub:string,stand:?string,ligen:array,
 *               ausgeblendet:int,rows:array}
 */
function getSaisonBestenliste(PDO $pdo, string $label): array
{
    $hist = getSaisonBestenlisteHistorie();
    $res = ['quelle' => 'leer', 'liga' => '', 'klub' => '', 'stand' => null, 'ligen' => [],
            'ausgeblendet' => 0, 'rows' => []];
    $rows = [];

    if (isset($hist[$label])) {
        $h = $hist[$label];
        foreach (($h['spieler'] ?? []) as $p) {
            $rows[] = [
                'name'    => (string) $p['name'],
                'name_sw' => (string) $p['name'],
                'spiele'  => (int) $p['spiele'],
                'schnitt' => (float) $p['schnitt'],
                'best'    => (int) $p['best'],
                'ligen'   => [],
            ];
        }
        $res['quelle'] = 'historie';
        $res['liga']   = (string) ($h['liga'] ?? '');
        $res['klub']   = (string) ($h['klub'] ?? '');
    } else {
        $s = bl_aktuelle_saison($pdo);
        if ($s && $s['label'] === $label) {
            $rows = refreshSaisonBestenliste($pdo);
            $res['quelle'] = 'live';
            $res['stand']  = bl_cache_stand($pdo, (int) $s['id']);
        }
    }

    // Nur aktive/passive Mitglieder (Zuordnung ueber den Namen)
    $mitglieder = bl_aktive_mitglieder($pdo);
    $ligen = [];
    foreach ($rows as $r) {
        $m = bl_match_mitglied((string) ($r['name_sw'] ?? $r['name']), $mitglieder);
        if (!$m) {
            $res['ausgeblendet']++;
            continue;
        }
        $r['mitglied_id'] = $m['id'];
        $r['match_score'] = $m['score'];
        if ($m['score'] === 2) {
            // Bei eindeutiger Zuordnung gilt der Name aus der Mitgliederliste, nicht die
            // (manchmal abweichende) Schreibweise in Sportwinner.
            $r['name'] = $m['name'];
        }
        foreach (($r['ligen'] ?? []) as $l) {
            if (($l['liga'] ?? '') !== '') {
                $ligen[$l['liga']] = true;
            }
        }
        $res['rows'][] = $r;
    }
    $res['ligen'] = array_keys($ligen);

    return $res;
}

/**
 * Alle waehlbaren Saison-Labels fuer den oeffentlichen Umschalter:
 * interne Saisons (aus `saisons`) + Historie-Datei, dedupliziert, neueste zuerst.
 *
 * @return array<int,array{label:string,ist_aktuell:bool,start_jahr:int}>
 */
function getSaisonBestenlisteLabels(PDO $pdo): array
{
    $map = [];
    foreach (getSaisons($pdo) as $s) {
        $map[$s['label']] = [
            'label'       => $s['label'],
            'ist_aktuell' => !empty($s['ist_aktuell']),
            'start_jahr'  => (int) $s['start_jahr'],
        ];
    }
    foreach (getSaisonBestenlisteHistorie() as $label => $_h) {
        if (!isset($map[$label])) {
            $jahr = (int) ('20' . substr((string) $label, 0, 2)); // "22/23" -> 2022
            $map[$label] = ['label' => $label, 'ist_aktuell' => false, 'start_jahr' => $jahr];
        }
    }
    $list = array_values($map);
    usort($list, fn($a, $b) => $b['start_jahr'] <=> $a['start_jahr']);
    return $list;
}
