<?php
/**
 * Automatische Saisonbestenliste (Einzelwertung) aus Sportwinner.
 *
 *  - Aktuelle Saison: woechentlich montags im Zeitraum 01.09.-01.05. aus
 *    command=GetSchnitt geholt und in `saison_bestenliste_cache` (JSON) abgelegt.
 *    Ausgeloest per CLI (bin/refresh_bestenliste.php, fuer einen Plesk-Task) ODER
 *    lazy beim ersten Seitenaufruf ab Montag.
 *  - Zurueckliegende Saisons: fest in data/bestenliste_historie.php.
 *
 * Erwartet eine offene PDO-Verbindung ($pdo aus db.php).
 */

require_once __DIR__ . '/sportwinner_helper.php';
require_once __DIR__ . '/saison_helper.php';

/** Matcht sowohl "SKV Nüünerkiller 16 Eisingen" als auch "SG ESG Karlsruhe / 9Killer 3 (G)". */
if (!defined('BL_TEAM_REGEX')) {
    define('BL_TEAM_REGEX', '/eisingen|n[üu]{1,2}nerkiller|9\s?killer/i');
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
 * Holt die Einzelwertung der aktuellen Saison aus Sportwinner und schreibt sie in
 * den Cache. Ohne $force nur, wenn bl_refresh_faellig() zutrifft – sonst wird der
 * gespeicherte Stand zurueckgegeben (auch bei API-Ausfall).
 *
 * @return array<int,array{name:string,name_sw:string,klub:string,spiele:int,
 *                          schnitt:float,best:int,mitglied_id:?int,match_score:int}>
 */
function refreshSaisonBestenliste(PDO $pdo, bool $force = false): array
{
    $s = bl_aktuelle_saison($pdo);
    if (!$s) {
        return [];
    }
    $saisonId = (int) $s['id'];

    if (!$force && !bl_refresh_faellig($pdo, $saisonId)) {
        return bl_cache_lesen($pdo, $saisonId);
    }
    if (empty($s['sw_saison_id']) || empty($s['sw_liga_id'])) {
        return bl_cache_lesen($pdo, $saisonId);
    }

    // Zeitstempel sofort anheben -> kein Ansturm paralleler Abrufe an einem Montag.
    $pdo->prepare(
        "INSERT INTO saison_bestenliste_cache (saison_id, daten) VALUES (:sid, JSON_ARRAY())
         ON DUPLICATE KEY UPDATE aktualisiert_am = CURRENT_TIMESTAMP"
    )->execute([':sid' => $saisonId]);

    $raw = fetchSportwinnerAPI([
        'command'     => 'GetSchnitt',
        'id_saison'   => $s['sw_saison_id'],
        'id_klub'     => 0,
        'id_liga'     => $s['sw_liga_id'],
        'sort'        => 0,
        'nr_spieltag' => 100,
        'anzahl'      => 1,
    ]);
    if (!is_array($raw) || !$raw) {
        return bl_cache_lesen($pdo, $saisonId); // API-Ausfall -> alten Stand behalten
    }

    $unsere = array_values(array_filter(
        parseSchnittZeilen($raw),
        static fn($r) => (bool) preg_match(BL_TEAM_REGEX, $r['klub'])
    ));

    // Namens-Zuordnung zu Mitgliedern
    $mitglieder = $pdo->query(
        "SELECT id, vorname, nachname FROM mitglieder WHERE status <> 'ausgeschieden'"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($unsere as &$r) {
        $bestId = 0;
        $bestScore = 0;
        foreach ($mitglieder as $m) {
            $sc = swNameMatchScore($r['name_sw'], (string) $m['vorname'], (string) $m['nachname']);
            if ($sc > $bestScore) {
                $bestScore = $sc;
                $bestId = (int) $m['id'];
            }
        }
        $r['mitglied_id'] = $bestId ?: null;
        $r['match_score'] = $bestScore;
        unset($r['altersklasse'], $r['spiele_heim'], $r['spiele_ausw']);
    }
    unset($r);

    $pdo->prepare(
        "INSERT INTO saison_bestenliste_cache (saison_id, daten) VALUES (:sid, :d)
         ON DUPLICATE KEY UPDATE daten = VALUES(daten), aktualisiert_am = CURRENT_TIMESTAMP"
    )->execute([':sid' => $saisonId, ':d' => json_encode($unsere, JSON_UNESCAPED_UNICODE)]);

    // All-Time 120: nur nach oben, nur bei eindeutigem Namens-Match (Score 2).
    $upd = $pdo->prepare(
        "UPDATE mitglieder
            SET best_120_wert = :w, best_120_datum = NULL, best_120_ort = :o
          WHERE id = :id AND (best_120_wert IS NULL OR best_120_wert < :w2)"
    );
    foreach ($unsere as $r) {
        if (($r['match_score'] ?? 0) === 2 && !empty($r['mitglied_id']) && (int) $r['best'] > 0) {
            $upd->execute([
                ':w'  => (int) $r['best'],
                ':o'  => 'Ligaspiel Saison ' . $s['label'],
                ':id' => (int) $r['mitglied_id'],
                ':w2' => (int) $r['best'],
            ]);
        }
    }

    return $unsere;
}

/* -------------------------------------------------------- Fuer die Ausgabe */

/**
 * Liefert die Bestenliste einer Saison (per Label) samt Meta-Angaben.
 * Historie-Datei hat Vorrang; sonst die aktuelle Saison live/aus dem Cache.
 *
 * @return array{quelle:string,liga:string,klub:string,stand:?string,rows:array}
 */
function getSaisonBestenliste(PDO $pdo, string $label): array
{
    $hist = getSaisonBestenlisteHistorie();
    if (isset($hist[$label])) {
        $h = $hist[$label];
        $rows = [];
        foreach (($h['spieler'] ?? []) as $p) {
            $rows[] = [
                'name'        => (string) $p['name'],
                'name_sw'     => (string) $p['name'],
                'spiele'      => (int) $p['spiele'],
                'schnitt'     => (float) $p['schnitt'],
                'best'        => (int) $p['best'],
                'mitglied_id' => null,
                'match_score' => 0,
            ];
        }
        return [
            'quelle' => 'historie',
            'liga'   => (string) ($h['liga'] ?? ''),
            'klub'   => (string) ($h['klub'] ?? ''),
            'stand'  => null,
            'rows'   => $rows,
        ];
    }

    $s = bl_aktuelle_saison($pdo);
    if ($s && $s['label'] === $label) {
        $rows = refreshSaisonBestenliste($pdo);
        return [
            'quelle' => 'live',
            'liga'   => '',
            'klub'   => '',
            'stand'  => bl_cache_stand($pdo, (int) $s['id']),
            'rows'   => $rows,
        ];
    }

    return ['quelle' => 'leer', 'liga' => '', 'klub' => '', 'stand' => null, 'rows' => []];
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
