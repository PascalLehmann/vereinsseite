<?php
/**
 * Mannschaftsrekorde (Heim / Auswaerts) ueber alle Saisons.
 *
 * Beim Bestenlisten-Import (Admin-Button bzw. bin/refresh_bestenliste.php) werden ALLE
 * Sportwinner-Saisons und ALLE Ligen durchsucht. Jedes bereits gespielte Spiel einer
 * unserer Mannschaften landet mit Mannschafts-Holz in `mannschaft_spiele`
 * (Quelle: GetSpielplan fuer die Spielliste, GetSpielerInfo fuer die Holz-Summenzeile).
 * Daraus ergeben sich Heim- und Auswaertsrekord (hoechstes Mannschaftsergebnis im
 * 120-Wurf-Spiel). In die Rekorde fliessen nur die Mannschaften aus
 * MR_REKORD_MANNSCHAFTEN ein; hoeherklassige Mannschaften des Vereins (z.B.
 * "SG ESG Karlsruhe / 9Killer 1" und "... 2") zaehlen nicht.
 *
 * Inkrementell: ein einmal erfasstes Spiel wird nicht erneut geladen, zurueckliegende
 * Saisons werden nach vollstaendigem Durchlauf nicht mehr durchsucht (--voll bzw. die
 * Checkbox im Admin erzwingt einen kompletten Neuabgleich).
 *
 * Erwartet eine offene PDO-Verbindung ($pdo aus db.php).
 */

require_once __DIR__ . '/sportwinner_helper.php';
require_once __DIR__ . '/saison_bestenliste_helper.php';

/** Nach so vielen erfolglosen Detail-Abrufen wird ein Spiel nicht mehr automatisch versucht. */
const MR_MAX_VERSUCHE = 3;

/** Einstellung (system_settings): Sportwinner-Saison-IDs, die komplett durchsucht wurden. */
const MR_SETTING_SCAN = 'mr_scan_saisons';

/**
 * Mannschaften, die fuer Heim-/Auswaertsrekord zaehlen (Regex auf den Mannschaftsnamen
 * laut Sportwinner). Alles andere – auch andere Mannschaften des Vereins, die hoeher
 * spielen, z.B. "SG ESG Karlsruhe / 9Killer 1" (Landesliga) und "... 2" (Bezirksliga) –
 * bleibt ausserhalb der Rekorde. Zum Erweitern hier einen Eintrag ergaenzen; bereits
 * importierte Spiele muessen dafuer nicht neu geladen werden.
 */
const MR_REKORD_MANNSCHAFTEN = [
    '/n[üu]{1,2}nerkiller/iu',                      // "SKV Nüünerkiller 16 Eisingen 1"
    '/^9\s?killer\b/iu',                            // Mannschaften, die nur "9Killer ..." heissen
    '/^SG ESG Karlsruhe\s*\/\s*9\s?Killer 3\b/iu', // "SG ESG Karlsruhe / 9Killer 3 (G)"
];

/** Zaehlt diese Mannschaft fuer die Heim-/Auswaertsrekorde? */
function mr_zaehlt_fuer_rekord(string $mannschaft): bool
{
    $mannschaft = trim(html_entity_decode($mannschaft, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    foreach (MR_REKORD_MANNSCHAFTEN as $regex) {
        if (preg_match($regex, $mannschaft)) {
            return true;
        }
    }
    return false;
}

/* ------------------------------------------------------------------- Schema */

function mr_tabelle_sicherstellen(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS system_settings (
        setting_key VARCHAR(50) PRIMARY KEY,
        setting_value VARCHAR(255)
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS `mannschaft_spiele` (
        `sw_spiel_id`     INT NOT NULL,
        `sw_saison_id`    VARCHAR(10)  NOT NULL,
        `sw_liga_id`      VARCHAR(20)  NOT NULL,
        `liga`            VARCHAR(150) NOT NULL DEFAULT '',
        `spieltag`        SMALLINT NULL,
        `spiel_datum`     DATE NULL,
        `heimspiel`       TINYINT(1)   NOT NULL,
        `mannschaft`      VARCHAR(150) NOT NULL DEFAULT '',
        `gegner`          VARCHAR(150) NOT NULL DEFAULT '',
        `holz_wir`        INT NULL,
        `holz_gegner`     INT NULL,
        `mp_wir`          DECIMAL(4,1) NULL,
        `mp_gegner`       DECIMAL(4,1) NULL,
        `ist_120`         TINYINT(1)   NOT NULL DEFAULT 0,
        `holz_versuche`   TINYINT      NOT NULL DEFAULT 0,
        `aktualisiert_am` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`sw_spiel_id`),
        KEY `idx_ms_rekord` (`heimspiel`, `ist_120`, `holz_wir`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** @return string[] */
function mr_gescannte_saisons(PDO $pdo): array
{
    $st = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
    $st->execute([MR_SETTING_SCAN]);
    $v = (string) $st->fetchColumn();
    return $v === '' ? [] : array_values(array_filter(explode(',', $v), 'strlen'));
}

function mr_gescannte_saisons_speichern(PDO $pdo, array $ids): void
{
    $ids = array_values(array_unique(array_map('strval', $ids)));
    sort($ids, SORT_NATURAL);
    $pdo->prepare("REPLACE INTO system_settings (setting_key, setting_value) VALUES (?, ?)")
        ->execute([MR_SETTING_SCAN, substr(implode(',', $ids), 0, 250)]);
}

/* ------------------------------------------------------------------ Parser */

/** Sportwinner-Jahr (Saisonbeginn) -> Label, z.B. 2026 -> "26/27". */
function mr_saison_label(int $startJahr): string
{
    return sprintf('%02d/%02d', $startJahr % 100, ($startJahr + 1) % 100);
}

/** Spieldatum -> Saison-Label (ab Juli beginnt die neue Saison). */
function mr_saison_label_zu_datum(?string $isoDatum): ?string
{
    if (!$isoDatum || !preg_match('/^(\d{4})-(\d{2})-/', $isoDatum, $m)) {
        return null;
    }
    return mr_saison_label((int) $m[2] >= 7 ? (int) $m[1] : (int) $m[1] - 1);
}

/**
 * Liest die Spiele UNSERER Mannschaften aus einem GetSpielplan-Ergebnis.
 *
 * Zeilenformat: [0] "1. Spieltag"  [1] id_spiel  [2] lfd. Nr.  [3] "Sa. 19.09.2026 - 13:30"
 *               [4] Heim  [5] Gast  [6] "6 : 2"  [7] MP Heim  [8] MP Gast
 *
 * @return array{spiele:array,offen:int}  spiele = bereits gespielte Spiele, offen = noch
 *                                        nicht gespielte Spiele unserer Mannschaften
 */
function mr_parse_spielplan(array $plan): array
{
    $out = ['spiele' => [], 'offen' => 0];
    $plan = $plan['data'] ?? $plan;
    foreach ($plan as $row) {
        if (!is_array($row) || count($row) < 9) {
            continue;
        }
        $row  = array_values($row);
        $id   = trim(strip_tags((string) $row[1]));
        $heim = cleanSportwinnerHtml($row[4]);
        $gast = cleanSportwinnerHtml($row[5]);
        if (!ctype_digit($id) || strlen($id) < 5) {
            continue; // anderes/aelteres Zeilenformat
        }
        $wirHeim = bl_ist_unser_klub($heim);
        $wirGast = bl_ist_unser_klub($gast);
        if ($wirHeim === $wirGast) {
            continue; // nicht unser Spiel (oder Vereinsduell: keine eindeutige Seite)
        }

        $erg = cleanSportwinnerHtml($row[6]);
        $mpH = str_replace(',', '.', trim(strip_tags((string) $row[7])));
        $mpG = str_replace(',', '.', trim(strip_tags((string) $row[8])));
        if (strpos($erg, '--') !== false || !is_numeric($mpH) || !is_numeric($mpG)) {
            $out['offen']++;
            continue;
        }

        $datum = null;
        if (preg_match('/(\d{1,2})\.(\d{1,2})\.(\d{4})/', cleanSportwinnerHtml($row[3]), $d)) {
            $datum = sprintf('%04d-%02d-%02d', $d[3], $d[2], $d[1]);
        }
        $spieltag = preg_match('/\d+/', cleanSportwinnerHtml($row[0]), $st) ? (int) $st[0] : null;

        $out['spiele'][] = [
            'sw_spiel_id' => (int) $id,
            'spieltag'    => $spieltag,
            'datum'       => $datum,
            'heimspiel'   => $wirHeim ? 1 : 0,
            'mannschaft'  => $wirHeim ? $heim : $gast,
            'gegner'      => $wirHeim ? $gast : $heim,
            'mp_wir'      => (float) ($wirHeim ? $mpH : $mpG),
            'mp_gegner'   => (float) ($wirHeim ? $mpG : $mpH),
        ];
    }
    return $out;
}

/**
 * Liest aus einer GetSpielerInfo-Antwort die Mannschafts-Holzsummen (Summenzeile).
 * Layout wie in pages/news/news-details.php: 120-Wurf-Spiele haben >= 15 Spalten.
 *
 * @return array{ist_120:bool,holz_heim:int,holz_gast:int}|null
 */
function mr_parse_holz(array $rows): ?array
{
    $rows = $rows['data'] ?? $rows;
    $ist120 = false;
    foreach ($rows as $r) {
        if (is_array($r) && count($r) >= 15) {
            $ist120 = true;
            break;
        }
    }

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $c = array_values($row);
        $n = count($c);
        if ($n < 10) {
            continue;
        }
        $heimName = swSpielerName($c[0] ?? '');
        $gastName = swSpielerName($c[$n - 1] ?? '');
        $heimHolz = (int) cleanSportwinnerHtml((string) ($ist120 ? ($c[5] ?? '') : ($c[4] ?? '')));
        $gastHolz = (int) cleanSportwinnerHtml((string) ($ist120 ? ($c[$n - 6] ?? '') : ($c[$n - 5] ?? '')));

        $istSumme = stripos($heimName, 'Gesamt') !== false
            || stripos($gastName, 'Gesamt') !== false
            || ($heimName === '' && $heimHolz > 500);
        if ($istSumme && $heimHolz > 0 && $gastHolz > 0) {
            return ['ist_120' => $ist120, 'holz_heim' => $heimHolz, 'holz_gast' => $gastHolz];
        }
    }
    return null;
}

/* ------------------------------------------------------------------ Import */

/**
 * Durchsucht alle Sportwinner-Saisons und -Ligen nach Spielen unserer Mannschaften und
 * traegt neue Spiele samt Mannschafts-Holz in `mannschaft_spiele` ein.
 *
 * @param bool $voll       true = Marker ignorieren und alle Spiele neu abgleichen
 * @param int  $zeitbudget Sekunden, danach wird sauber abgebrochen (naechster Lauf macht weiter)
 * @return array{ok:bool,fehler:string,saisons:int,saisons_uebersprungen:int,ligen:int,
 *               spiele:int,neu:int,ohne_holz:int,offen:int,abgebrochen:bool,holz_fehler:bool}
 */
function mr_import(PDO $pdo, bool $voll = false, int $zeitbudget = 100): array
{
    $res = [
        'ok' => false, 'fehler' => '', 'saisons' => 0, 'saisons_uebersprungen' => 0, 'ligen' => 0,
        'spiele' => 0, 'neu' => 0, 'ohne_holz' => 0, 'offen' => 0,
        'abgebrochen' => false, 'holz_fehler' => false,
    ];
    if (PHP_SAPI !== 'cli') {
        @set_time_limit($zeitbudget + 60);
    }
    $start = microtime(true);
    $zeitUm = static fn(): bool => (microtime(true) - $start) > $zeitbudget;

    mr_tabelle_sicherstellen($pdo);

    $saisons = [];
    foreach (fetchSportwinnerAPI(['command' => 'GetSaisonArray']) as $s) {
        if (is_array($s) && isset($s[0], $s[1]) && is_numeric($s[0]) && is_numeric($s[1])) {
            $saisons[(int) $s[0]] = (int) $s[1]; // sw_saison_id => Startjahr
        }
    }
    if (!$saisons) {
        $res['fehler'] = 'Sportwinner ist nicht erreichbar (Saisonliste leer).';
        return $res;
    }
    krsort($saisons);
    $neuesteId = (int) array_key_first($saisons);

    $thumb = swThumbmark();
    if ($thumb === '') {
        $res['holz_fehler'] = true; // ohne Fingerprint liefert Sportwinner keine Spielerdetails
    }

    // Bereits bekannte Spiele (id => [holz_wir, versuche])
    $bekannt = [];
    foreach ($pdo->query("SELECT sw_spiel_id, holz_wir, holz_versuche FROM mannschaft_spiele") as $r) {
        $bekannt[(int) $r['sw_spiel_id']] = [
            'holz' => $r['holz_wir'] === null ? null : (int) $r['holz_wir'],
            'versuche' => (int) $r['holz_versuche'],
        ];
    }

    $upsert = $pdo->prepare(
        "INSERT INTO mannschaft_spiele
            (sw_spiel_id, sw_saison_id, sw_liga_id, liga, spieltag, spiel_datum, heimspiel,
             mannschaft, gegner, holz_wir, holz_gegner, mp_wir, mp_gegner, ist_120, holz_versuche)
         VALUES
            (:id, :saison, :liga_id, :liga, :spieltag, :datum, :heim,
             :mannschaft, :gegner, :hw, :hg, :mpw, :mpg, :ist120, :versuche)
         ON DUPLICATE KEY UPDATE
            sw_saison_id = VALUES(sw_saison_id), sw_liga_id = VALUES(sw_liga_id), liga = VALUES(liga),
            spieltag = VALUES(spieltag), spiel_datum = VALUES(spiel_datum), heimspiel = VALUES(heimspiel),
            mannschaft = VALUES(mannschaft), gegner = VALUES(gegner),
            holz_wir = VALUES(holz_wir), holz_gegner = VALUES(holz_gegner),
            mp_wir = VALUES(mp_wir), mp_gegner = VALUES(mp_gegner),
            ist_120 = VALUES(ist_120), holz_versuche = VALUES(holz_versuche)"
    );

    $fertig = mr_gescannte_saisons($pdo);
    $erfolge = 0;
    $fehlschlaege = []; // Spiele ohne Detail-Antwort (werden nur gezaehlt, wenn die API sonst antwortet)
    $aufeinanderFehl = 0;

    foreach ($saisons as $swSaisonId => $startJahr) {
        $sid = (string) $swSaisonId;
        $istNeueste = $swSaisonId === $neuesteId;
        if (!$voll && !$istNeueste && in_array($sid, $fertig, true)) {
            $res['saisons_uebersprungen']++;
            continue;
        }
        if ($zeitUm()) {
            $res['abgebrochen'] = true;
            break;
        }

        $ligen = bl_sw_ligen($sid);
        if (!$ligen) {
            continue;
        }
        $res['saisons']++;
        $saisonKomplett = true;
        $ausstehend = 0;

        foreach ($ligen as $liga) {
            if ($zeitUm()) {
                $res['abgebrochen'] = true;
                $saisonKomplett = false;
                break 2;
            }
            $plan = fetchSportwinnerAPI(['command' => 'GetSpielplan', 'id_saison' => $sid, 'id_liga' => $liga['id']]);
            $res['ligen']++;
            usleep(40000);
            if (!$plan) {
                continue;
            }
            $geparst = mr_parse_spielplan($plan);
            $res['offen'] += $geparst['offen'];
            if ($geparst['offen'] > 0 && !$istNeueste) {
                $saisonKomplett = false; // alte Saison mit nachgeholten Spielen: weiter beobachten
            }

            foreach ($geparst['spiele'] as $g) {
                $res['spiele']++;
                $b = $bekannt[$g['sw_spiel_id']] ?? null;
                $braucht = $voll
                    ? true
                    : (!$b || ($b['holz'] === null && $b['versuche'] < MR_MAX_VERSUCHE));
                if (!$braucht) {
                    continue;
                }
                if ($res['holz_fehler'] && $aufeinanderFehl >= 4 && $erfolge === 0) {
                    $res['ohne_holz']++;
                    $saisonKomplett = false;
                    continue;
                }
                if ($zeitUm()) {
                    $res['abgebrochen'] = true;
                    $saisonKomplett = false;
                    break 2;
                }
                if ($thumb === '') {
                    $res['ohne_holz']++;
                    $saisonKomplett = false;
                    continue;
                }

                $info = fetchSportwinnerAPI([
                    'command'   => 'GetSpielerInfo',
                    'id_saison' => $sid,
                    'id_spiel'  => $g['sw_spiel_id'],
                    'wertung'   => '1',
                    'thumbmark' => $thumb,
                ]);
                usleep(40000);
                $holz = $info ? mr_parse_holz($info) : null;

                $basis = [
                    ':id' => $g['sw_spiel_id'], ':saison' => $sid, ':liga_id' => $liga['id'],
                    ':liga' => $liga['name'], ':spieltag' => $g['spieltag'], ':datum' => $g['datum'],
                    ':heim' => $g['heimspiel'], ':mannschaft' => $g['mannschaft'], ':gegner' => $g['gegner'],
                    ':mpw' => $g['mp_wir'], ':mpg' => $g['mp_gegner'],
                ];

                if ($holz) {
                    $wirHeim = $g['heimspiel'] === 1;
                    $upsert->execute($basis + [
                        ':hw' => $wirHeim ? $holz['holz_heim'] : $holz['holz_gast'],
                        ':hg' => $wirHeim ? $holz['holz_gast'] : $holz['holz_heim'],
                        ':ist120' => $holz['ist_120'] ? 1 : 0,
                        ':versuche' => 0,
                    ]);
                    $bekannt[$g['sw_spiel_id']] = ['holz' => 1, 'versuche' => 0];
                    $res['neu']++;
                    $erfolge++;
                    $aufeinanderFehl = 0;
                } elseif ($b && $b['holz'] !== null) {
                    // Neuabgleich (--voll) ohne Antwort: den bereits gespeicherten Wert behalten
                    $res['ohne_holz']++;
                } else {
                    $aufeinanderFehl++;
                    $res['ohne_holz']++;
                    $fehlschlaege[] = $basis + [
                        ':hw' => null, ':hg' => null, ':ist120' => 0,
                        ':versuche' => ($b['versuche'] ?? 0) + 1,
                    ];
                    if (($b['versuche'] ?? 0) + 1 < MR_MAX_VERSUCHE) {
                        $ausstehend++;
                    }
                    if ($erfolge === 0 && $aufeinanderFehl >= 4) {
                        $res['holz_fehler'] = true; // vermutlich ungueltiger Fingerprint / API gestoert
                    }
                }
            }
        }

        if ($saisonKomplett && !$istNeueste && $ausstehend === 0 && !$res['abgebrochen']) {
            $fertig[] = $sid;
        }
    }

    // Fehlversuche nur festhalten, wenn nicht der Fingerprint/die API schuld sein koennte –
    // sonst wuerden wir gute Spiele dauerhaft "parken". Einzelne Spiele ohne Details
    // (z.B. kampflos gewertet) werden so nach MR_MAX_VERSUCHE Laeufen in Ruhe gelassen.
    if ($erfolge > 0 || !$res['holz_fehler']) {
        foreach ($fehlschlaege as $p) {
            $upsert->execute($p);
        }
    }

    mr_gescannte_saisons_speichern($pdo, $fertig);
    $res['ok'] = true;
    return $res;
}

/* ------------------------------------------------------------------ Rekorde */

/**
 * Heim- und Auswaertsrekord (hoechstes Mannschafts-Holz im 120-Wurf-Spiel) ueber alle
 * Saisons. Quellen: `mannschaft_spiele` (Import) und bereits gespeicherte Spielberichte
 * (`news_spielberichte`) – der hoehere Wert zaehlt.
 *
 * Nur Mannschaften gemaess mr_zaehlt_fuer_rekord() werden beruecksichtigt.
 *
 * @return array{heim:?array,auswaerts:?array}  je Rekord: holz, gegner, datum (Y-m-d|null),
 *         saison (Label|null), mannschaft, liga
 */
function mr_rekorde(PDO $pdo): array
{
    $rek = ['heim' => null, 'auswaerts' => null];
    $kandidat = static function (string $art, array $r) use (&$rek): void {
        if ($r['holz'] <= 0) {
            return;
        }
        $cur = $rek[$art];
        // Bei Gleichstand gilt der frueheste Erreicher
        if (!$cur || $r['holz'] > $cur['holz']
            || ($r['holz'] === $cur['holz'] && $r['datum'] !== null && ($cur['datum'] === null || $r['datum'] < $cur['datum']))) {
            $rek[$art] = $r;
        }
    };

    // 1. Import-Tabelle (fehlt sie noch, ist das kein Fehler: dann nur Quelle 2)
    try {
        $st = $pdo->query(
            "SELECT heimspiel, holz_wir, gegner, spiel_datum, mannschaft, liga
               FROM mannschaft_spiele
              WHERE ist_120 = 1 AND holz_wir > 0"
        );
        foreach ($st as $r) {
            if (!mr_zaehlt_fuer_rekord((string) $r['mannschaft'])) {
                continue;
            }
            $kandidat($r['heimspiel'] ? 'heim' : 'auswaerts', [
                'holz'       => (int) $r['holz_wir'],
                'gegner'     => (string) $r['gegner'],
                'datum'      => $r['spiel_datum'] ?: null,
                'saison'     => mr_saison_label_zu_datum($r['spiel_datum'] ?: null),
                'mannschaft' => (string) $r['mannschaft'],
                'liga'       => (string) $r['liga'],
            ]);
        }
    } catch (PDOException $e) {
        // Tabelle noch nicht angelegt
    }

    // 2. Gespeicherte Spielberichte (News)
    try {
        $st = $pdo->query("SELECT heim, gast, holz_heim, holz_gast, datum FROM news_spielberichte WHERE is120Wurf = 1");
        foreach ($st as $r) {
            $wirHeim = bl_ist_unser_klub((string) $r['heim']);
            $wirGast = bl_ist_unser_klub((string) $r['gast']);
            if ($wirHeim === $wirGast || !mr_zaehlt_fuer_rekord((string) ($wirHeim ? $r['heim'] : $r['gast']))) {
                continue;
            }
            $datum = null;
            if (preg_match('/(\d{1,2})\.(\d{1,2})\.(\d{4})/', (string) $r['datum'], $d)) {
                $datum = sprintf('%04d-%02d-%02d', $d[3], $d[2], $d[1]);
            }
            $kandidat($wirHeim ? 'heim' : 'auswaerts', [
                'holz'       => (int) ($wirHeim ? $r['holz_heim'] : $r['holz_gast']),
                'gegner'     => trim((string) ($wirHeim ? $r['gast'] : $r['heim'])),
                'datum'      => $datum,
                'saison'     => mr_saison_label_zu_datum($datum),
                'mannschaft' => trim((string) ($wirHeim ? $r['heim'] : $r['gast'])),
                'liga'       => '',
            ]);
        }
    } catch (PDOException $e) {
        // Spielbericht-Tabelle fehlt (sollte nicht vorkommen)
    }

    return $rek;
}
