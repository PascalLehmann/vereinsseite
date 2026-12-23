<?php
/**
 * Gemeinsame Helfer rund um die Sportwinner-API und das Parsen von Spielberichten.
 *
 * Die ersten drei Funktionen (fetchSportwinnerAPI / fetchSportwinnerCached /
 * cleanSportwinnerHtml) sind 1:1 identisch zu den lokalen Definitionen in
 * pages/verein/tabelle.php bzw. pages/news/news-details.php. Sie sind hier mit
 * function_exists()-Guard hinterlegt, damit dieser Helfer auch in Dateien
 * eingebunden werden kann, die diese Funktionen bereits selbst definieren.
 */

if (!function_exists('fetchSportwinnerAPI')) {
    function fetchSportwinnerAPI($params)
    {
        $apiUrl = 'https://blbk.sportwinner.de/php/blbk/service.php';
        $options = [
            'http' => [
                'method' => 'POST',
                'timeout' => 6,
                'header' => "Content-type: application/x-www-form-urlencoded\r\n" .
                    "Accept: application/json, text/javascript, */*; q=0.01\r\n" .
                    "X-Requested-With: XMLHttpRequest\r\n" .
                    "Referer: https://blbk.sportwinner.de/\r\n" .
                    "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36\r\n",
                'content' => http_build_query($params)
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true
            ]
        ];
        $context = stream_context_create($options);
        $json = @file_get_contents($apiUrl, false, $context);
        $daten = $json ? json_decode($json, true) : null;
        // Immer ein Array liefern (Sportwinner antwortet bei Stoerungen teils mit -1/null)
        return is_array($daten) ? $daten : [];
    }
}

if (!function_exists('swH')) {
    /**
     * HTML-Escaping fuer ALLE Sportwinner-Werte, die in eine Seite ausgegeben werden.
     * cleanSportwinnerHtml() entfernt nur Tags (strip_tags); Zeichen wie < > " ' & bleiben
     * erhalten. double_encode=false laesst bereits kodierte Entities der API (z.B. "&amp;"
     * in Vereinsnamen) unveraendert, damit daraus kein "&amp;amp;" wird.
     */
    function swH($wert): string
    {
        return htmlspecialchars((string) $wert, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    }
}

if (!function_exists('fetchSportwinnerCached')) {
    /**
     * Wie fetchSportwinnerAPI, aber mit Datei-Cache (Default 10 Min).
     * Bei API-Ausfall wird ein evtl. vorhandener (auch abgelaufener) Cache weiterverwendet.
     */
    function fetchSportwinnerCached(array $params, int $ttl = 600)
    {
        $dir = sys_get_temp_dir() . '/svk9_sw_cache';
        @mkdir($dir, 0700, true);
        $file = $dir . '/' . md5(json_encode($params)) . '.json';

        if (is_file($file) && (time() - filemtime($file)) < $ttl) {
            $cached = json_decode((string) file_get_contents($file), true);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $data = fetchSportwinnerAPI($params);
        if (is_array($data) && $data) {
            @file_put_contents($file, json_encode($data), LOCK_EX);
            return $data;
        }

        if (is_file($file)) {
            $stale = json_decode((string) file_get_contents($file), true);
            if (is_array($stale)) {
                return $stale;
            }
        }
        return [];
    }
}

if (!function_exists('swSucheSpielFuerSpieltag')) {
    /**
     * Sucht im Spielplan (GetSpielplan) das eigene Spiel eines bestimmten Spieltags
     * und extrahiert id_spiel + Kopfdaten (Datum, Zeit, Teams, Punkte/Holz laut
     * Spielplan). Deckt beide bekannten Sportwinner-Antwortformate ab. Wird sowohl
     * fuer die Anzeige (news-details.php) als auch zum Zuruecksetzen des
     * Negativ-Caches (spielbericht_neu_laden.php) verwendet.
     *
     * @return array{id_spiel:int,datum:string,zeit:string,heim:string,gast:string,
     *               holz_heim:string,holz_gast:string,punkte_heim:string,punkte_gast:string,
     *               spielplan_data:array}|null
     */
    function swSucheSpielFuerSpieltag(string $saisonId, string $ligaId, int $spieltag): ?array
    {
        $spielplanResponse = fetchSportwinnerAPI([
            'command' => 'GetSpielplan',
            'id_saison' => $saisonId,
            'id_liga' => $ligaId
        ]);
        $spielplanData = $spielplanResponse['data'] ?? $spielplanResponse;
        if (!is_array($spielplanData)) {
            $spielplanData = [];
        }

        $unserSpiel = null;
        $match_counter = 0;
        foreach ($spielplanData as $match) {
            if (!is_array($match)) {
                continue;
            }
            $rowString = implode(' ', $match);
            if (swIstEigeneMannschaft($rowString)) {
                $match_counter++;
                $row_spieltag_raw = cleanSportwinnerHtml($match[0] ?? '');
                preg_match('/\d+/', $row_spieltag_raw, $m);
                $row_spieltag = isset($m[0]) ? (int) $m[0] : 0;
                if ($row_spieltag === $spieltag || $match_counter === $spieltag) {
                    $unserSpiel = $match;
                    break;
                }
            }
        }
        if (!$unserSpiel) {
            return null;
        }

        $id_spiel = 0;
        $raw_id = trim(strip_tags($unserSpiel[1] ?? ''));
        if (isset($unserSpiel[4]) && isset($unserSpiel[5]) && preg_match('/^\d{5,}$/', $raw_id)) {
            // NEUES FORMAT (z.B. ID in Spalte 1, Datum/Zeit in Spalte 3)
            $id_spiel = (int) $raw_id;
            $dz_parts = explode('-', cleanSportwinnerHtml($unserSpiel[3] ?? ''));
            return [
                'id_spiel' => $id_spiel,
                'datum' => trim($dz_parts[0] ?? ''),
                'zeit' => trim($dz_parts[1] ?? ''),
                'heim' => cleanSportwinnerHtml($unserSpiel[4]),
                'gast' => cleanSportwinnerHtml($unserSpiel[5]),
                'holz_heim' => '-',
                'holz_gast' => '-',
                'punkte_heim' => cleanSportwinnerHtml($unserSpiel[7] ?? '-'),
                'punkte_gast' => cleanSportwinnerHtml($unserSpiel[8] ?? '-'),
                'spielplan_data' => $spielplanData,
            ];
        }

        // ALTES FORMAT
        if (!empty($unserSpiel['DT_RowId'])) {
            $id_spiel = (int) preg_replace('/\D/', '', $unserSpiel['DT_RowId']);
        }
        if (!$id_spiel) {
            $rowString = implode(' ', $unserSpiel);
            if (preg_match('/bericht.*?(\d{3,})/i', $rowString, $matches)) {
                $id_spiel = (int) $matches[1];
            } elseif (preg_match('/id_spiel=(\d+)/i', $rowString, $matches)) {
                $id_spiel = (int) $matches[1];
            } else {
                $cleanRow = strip_tags($rowString);
                if (preg_match('/(?<!\d)(\d{5,})(?!\d)/', $cleanRow, $matches)) {
                    $id_spiel = (int) $matches[1];
                }
            }
        }

        return [
            'id_spiel' => $id_spiel,
            'datum' => cleanSportwinnerHtml($unserSpiel[1] ?? ''),
            'zeit' => cleanSportwinnerHtml($unserSpiel[2] ?? ''),
            'heim' => cleanSportwinnerHtml($unserSpiel[3] ?? 'Heimmannschaft'),
            'gast' => cleanSportwinnerHtml($unserSpiel[4] ?? 'Gastmannschaft'),
            'holz_heim' => cleanSportwinnerHtml($unserSpiel[5] ?? '-'),
            'holz_gast' => cleanSportwinnerHtml($unserSpiel[6] ?? '-'),
            'punkte_heim' => cleanSportwinnerHtml($unserSpiel[7] ?? '-'),
            'punkte_gast' => cleanSportwinnerHtml($unserSpiel[8] ?? '-'),
            'spielplan_data' => $spielplanData,
        ];
    }
}

if (!function_exists('swThumbmark')) {
    /**
     * Sportwinner verlangt bei GetSpielerInfo einen "thumbmark"-Browser-Fingerprint
     * (erzeugt von der thumbmarkjs-Bibliothek im offiziellen Sportwinner-Frontend).
     * Ohne diesen Parameter bleibt die Antwort leer, obwohl kein Fehler gemeldet wird.
     * Da eine echte Fingerprint-Berechnung einen Browser voraussetzt (Canvas, WebGL,
     * Schriftarten, ...), verwenden wir einen einmalig im Browser erfassten, gueltigen
     * Wert aus data/sw_thumbmark.json. Getestet: derselbe Wert laesst sich fuer mehrere
     * Spiele wiederverwenden (kein Einmal-Token).
     */
    function swThumbmark(): string
    {
        static $cached = null;
        if ($cached === null) {
            $file = __DIR__ . '/data/sw_thumbmark.json';
            $cached = is_file($file) ? trim((string) file_get_contents($file)) : '';
        }
        return $cached;
    }
}

if (!function_exists('swSpielberichtKuerzlichFehlgeschlagen')) {
    /**
     * Negativ-Cache fuer GetSpielbericht/GetBericht: Sportwinner liefert fuer diese
     * Befehle teils dauerhaft "-1" zurueck (z.B. bei einer Stoerung auf Sportwinner-
     * Seite). Ohne diesen Cache wuerde jeder Seitenaufruf erneut alle Detail-Anfragen
     * gegen die tote API abfeuern. $key sollte pro Spiel eindeutig sein (z.B. id_spiel).
     */
    function swSpielberichtKuerzlichFehlgeschlagen(string $key, int $ttl = 1800): bool
    {
        $file = sys_get_temp_dir() . '/svk9_sw_failcache/' . md5($key) . '.fail';
        return is_file($file) && (time() - filemtime($file)) < $ttl;
    }
}

if (!function_exists('swSpielberichtAlsFehlgeschlagenMarkieren')) {
    function swSpielberichtAlsFehlgeschlagenMarkieren(string $key): void
    {
        $dir = sys_get_temp_dir() . '/svk9_sw_failcache';
        @mkdir($dir, 0700, true);
        @file_put_contents($dir . '/' . md5($key) . '.fail', (string) time(), LOCK_EX);
    }
}

if (!function_exists('swSpielberichtFehlschlagZuruecksetzen')) {
    /**
     * Loescht einen evtl. gesetzten Negativ-Cache-Eintrag, damit ein manuelles
     * "Neu laden" nicht durch die Cooldown-Zeit blockiert wird.
     */
    function swSpielberichtFehlschlagZuruecksetzen(string $key): void
    {
        $file = sys_get_temp_dir() . '/svk9_sw_failcache/' . md5($key) . '.fail';
        if (is_file($file)) {
            @unlink($file);
        }
    }
}

if (!function_exists('cleanSportwinnerHtml')) {
    function cleanSportwinnerHtml($html)
    {
        if ($html === null || $html === '')
            return '';
        // Sportwinner schickt Zellen manchmal als reine Zahl (int/float) statt als String
        if (is_numeric($html))
            return (string) $html;
        if (!is_string($html))
            return '';
        $cleaned = preg_replace('/<div[^>]*class="[^"]*float-right[^"]*"[^>]*>.*?<\/div>/is', '', $html);
        $text = strip_tags($cleaned);
        $text = str_replace(['&nbsp;', '&#160;', "\xC2\xA0"], ' ', $text);
        return trim(preg_replace('/\s+/', ' ', $text));
    }
}

/**
 * Zieht den reinen Spielernamen aus einer Sportwinner-Zelle (Name steht vor einem
 * eventuellen <br> mit den V/A/F-Statistiken).
 */
function swSpielerName($cell): string
{
    if ($cell === null || $cell === '') {
        return '';
    }
    $parts = preg_split('/<br[^>]*>/i', (string) $cell);
    return trim(str_ireplace('undefined', '', cleanSportwinnerHtml($parts[0] ?? '')));
}

/**
 * Parst die rohen Spielbericht-Zeilen (wie in news_spielberichte.spielbericht_data
 * gecacht) und liefert je echter Spielerzeile einen Eintrag pro Seite zurück.
 *
 * Spaltenlogik identisch zu pages/news/news-details.php:
 *   120 Wurf: Heim-Gesamt = row[5],  Gast-Gesamt = row[count-6]
 *   100 Wurf: Heim-Gesamt = row[4],  Gast-Gesamt = row[count-5]
 *   Heim-Name = row[0], Gast-Name = row[count-1]
 *
 * @param array $rows   Dekodiertes Array aus spielbericht_data
 * @param bool  $is120  true = 120-Wurf-Layout
 * @return array<int,array{seite:string,name:string,holz:int}>
 */
function parseSpielberichtSpieler(array $rows, bool $is120): array
{
    $out = [];

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $colValues = array_values($row);
        $colCount = count($colValues);
        if ($colCount < 10) {
            continue;
        }

        // Kommentar-/Auswechslungszeilen abfangen
        $rawRowHtml = implode(' ', array_map('strval', $colValues));
        $longestText = '';
        foreach ($colValues as $col) {
            $t = trim(strip_tags(str_replace(['<br>', '<br/>', '&nbsp;'], ' ', (string) $col)));
            if (strlen($t) > strlen($longestText) && stripos($t, 'undefined') === false) {
                $longestText = $t;
            }
        }
        if (stripos($rawRowHtml, 'colspan') !== false && strlen($longestText) > 10) {
            continue;
        }
        if (preg_match('/(f[üu]r.*?nach.*?Wurf|Auswechslung)/i', $longestText)) {
            continue;
        }

        $heimName = swSpielerName($colValues[0] ?? '');
        $gastName = swSpielerName($colValues[$colCount - 1] ?? '');

        $heimHolz = (int) cleanSportwinnerHtml((string) ($is120 ? ($colValues[5] ?? '') : ($colValues[4] ?? '')));
        $gastHolz = (int) cleanSportwinnerHtml((string) ($is120 ? ($colValues[$colCount - 6] ?? '') : ($colValues[$colCount - 5] ?? '')));

        // Summenzeile abfangen
        $isSum = stripos($heimName, 'Gesamt') !== false
            || stripos($gastName, 'Gesamt') !== false
            || (($heimName === '') && $heimHolz > 700);
        if ($isSum) {
            continue;
        }

        if ($heimName !== '' && $heimHolz > 0) {
            $out[] = ['seite' => 'heim', 'name' => $heimName, 'holz' => $heimHolz];
        }
        if ($gastName !== '' && $gastHolz > 0) {
            $out[] = ['seite' => 'gast', 'name' => $gastName, 'holz' => $gastHolz];
        }
    }

    return $out;
}

/**
 * Normalisiert einen Namen zu einer sortierten Tokenliste (lowercase, ohne Titel,
 * ohne Klammerzusätze, Bindestriche werden zu Leerzeichen).
 * @return string[]
 */
function swNameTokens(string $name): array
{
    $name = mb_strtolower(trim($name));
    $name = preg_replace('/\([^)]*\)/', ' ', $name);          // Klammerzusätze weg
    $name = preg_replace('/\b(dr|prof|jun|sen|jr|sr)\.?\b/u', ' ', $name);
    $name = str_replace([',', '-', '/', '.'], ' ', $name);
    $name = preg_replace('/\s+/', ' ', trim($name));
    if ($name === '') {
        return [];
    }
    $tokens = array_values(array_filter(explode(' ', $name), fn($t) => $t !== ''));
    sort($tokens);
    return $tokens;
}

/**
 * Gleichwertige Schreibweisen/Formen desselben Vornamens (normalisiert: kleingeschrieben,
 * Umlaute als ae/oe/ue). Sportwinner und Vereinsliste schreiben Namen nicht immer gleich
 * ("Bernd" statt "Bernhard"). Wer zur selben Gruppe gehoert, gilt als derselbe Vorname.
 * Bei Bedarf einfach eine Gruppe ergaenzen.
 */
const SW_VORNAMEN_GRUPPEN = [
    ['bernd', 'berndt', 'bernhard', 'bernhardt'],
    ['guenter', 'guenther', 'gunter', 'gunther'],
    ['dieter', 'diether'],
    ['markus', 'marcus'],
    ['matthias', 'mathias'],
    ['thomas', 'tom'],
    ['juergen', 'jurgen'],
    ['walter', 'walther'],
    ['johann', 'johannes'],
    ['antonio', 'antonios'],
    ['stefan', 'stephan'],
    ['stefanie', 'stephanie', 'steffi'],
    ['karl', 'carl'],
    ['klaus', 'claus'],
    ['christian', 'kristian'],
    ['katharina', 'katarina', 'catharina'],
];

/** Vorname fuer den Vergleich normalisieren (Kleinschreibung, Umlaute/Akzente aufloesen). */
function swVornameNorm(string $v): string
{
    return strtr(mb_strtolower(trim($v)), [
        'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a', 'ó' => 'o', 'ò' => 'o', 'í' => 'i', 'ú' => 'u',
    ]);
}

/** Sind das dieselben Vornamen (gleich geschrieben oder gleiche Namensgruppe)? */
function swVornamenGleich(string $a, string $b): bool
{
    $a = swVornameNorm($a);
    $b = swVornameNorm($b);
    if ($a === '' || $b === '') {
        return false;
    }
    if ($a === $b) {
        return true;
    }
    foreach (SW_VORNAMEN_GRUPPEN as $gruppe) {
        if (in_array($a, $gruppe, true) && in_array($b, $gruppe, true)) {
            return true;
        }
    }
    return false;
}

/**
 * Bewertet, wie sicher ein Sportwinner-Name zu einem Mitglied (Vor-/Nachname) passt.
 *
 *   2 = eindeutig  (Nachname trifft + Vorname trifft exakt oder ist eine bekannte
 *                   Namensvariante, z.B. "Bernd" = "Bernhard", siehe SW_VORNAMEN_GRUPPEN)
 *   1 = unsicher   (Nachname trifft, Vorname nur als Präfix/Initiale, oder Name
 *                   mehrdeutig)
 *   0 = kein Treffer
 */
function swNameMatchScore(string $swName, string $vorname, string $nachname): int
{
    $swTokens = swNameTokens($swName);
    if (!$swTokens) {
        return 0;
    }
    $vor = swNameTokens($vorname);
    $nach = swNameTokens($nachname);
    if (!$nach) {
        return 0;
    }

    // Nachname: jedes Nachnamen-Token muss im SW-Namen vorkommen
    foreach ($nach as $nt) {
        if (!in_array($nt, $swTokens, true)) {
            return 0;
        }
    }

    // Übrige SW-Tokens = mutmaßliche Vornamens-Bestandteile
    $rest = array_values(array_diff($swTokens, $nach));

    if (!$vor) {
        // Mitglied hat keinen Vornamen hinterlegt -> nur Nachnamen-Treffer
        return 1;
    }

    // Exakter Vornamen-Treffer?
    foreach ($vor as $vt) {
        if (in_array($vt, $rest, true)) {
            return 2;
        }
    }

    // Bekannte Namensvariante (z.B. "Bernd" = "Bernhard")?
    foreach ($vor as $vt) {
        foreach ($rest as $rt) {
            if (swVornamenGleich($vt, $rt)) {
                return 2;
            }
        }
    }

    // Präfix / Initiale (z.B. "Dirk" ~ "Dirko", "D." ~ "Dieter")?
    foreach ($vor as $vt) {
        foreach ($rest as $rt) {
            $short = min(strlen($vt), strlen($rt));
            if ($short >= 1 && strncmp($vt, $rt, min(3, $short)) === 0) {
                return 1;
            }
        }
    }

    // Nachname passt, Vorname gar nicht -> trotzdem unsicherer Kandidat
    return 1;
}

/**
 * "Nachname, Vorname" (Sportwinner-Schreibweise) -> "Vorname Nachname".
 * Ohne Komma wird der String nur getrimmt zurueckgegeben.
 */
function swNameZuAnzeige(string $name): string
{
    $name = trim(cleanSportwinnerHtml($name));
    if (strpos($name, ',') === false) {
        return $name;
    }
    [$nach, $vor] = array_map('trim', explode(',', $name, 2));
    return trim($vor . ' ' . $nach);
}

/**
 * Parst die Zeilen einer Sportwinner-GetSchnitt-Antwort (sort=0 / Gesamtwertung).
 *
 * Spaltenlayout (bei sort=0), identisch zur Nutzung in
 * pages/admin/gegner/import_sportwinner.php:
 *   [1] "Nachname, Vorname"   [2] Klub          [3] Altersklasse
 *   [4] Spiele Heim           [5] Spiele Ausw.  [6] Spiele gesamt
 *   [7] Schnitt Heim          [8] Schnitt Ausw. [9] Schnitt gesamt
 *   [13] bestes Einzelergebnis der Saison
 *
 * @param array $rows Dekodierte GetSchnitt-Antwort
 * @return array<int,array{name_sw:string,name:string,klub:string,altersklasse:string,
 *                         spiele:int,spiele_heim:int,spiele_ausw:int,schnitt:float,best:int}>
 */
function parseSchnittZeilen(array $rows): array
{
    $out = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $c = array_values($row);
        if (count($c) < 14) {
            continue;
        }
        $nameSw = trim(cleanSportwinnerHtml($c[1] ?? ''));
        $klub   = trim(cleanSportwinnerHtml($c[2] ?? ''));
        if ($nameSw === '' || $klub === '') {
            continue;
        }
        $toFloat = static function ($v): float {
            $v = str_replace(',', '.', trim(strip_tags((string) $v)));
            return is_numeric($v) ? (float) $v : 0.0;
        };
        $toInt = static fn($v): int => (int) trim(strip_tags((string) $v));

        $out[] = [
            'name_sw'      => $nameSw,
            'name'         => swNameZuAnzeige($nameSw),
            'klub'         => $klub,
            'altersklasse' => trim(cleanSportwinnerHtml($c[3] ?? '')),
            'spiele_heim'  => $toInt($c[4] ?? 0),
            'spiele_ausw'  => $toInt($c[5] ?? 0),
            'spiele'       => $toInt($c[6] ?? 0),
            'schnitt'      => round($toFloat($c[9] ?? 0), 2),
            'best'         => $toInt($c[13] ?? 0),
        ];
    }
    return $out;
}

/**
 * Erkennt anhand des Mannschaftsnamens, ob es sich um die eigene Mannschaft
 * handelt. Sportwinner schreibt den Verein je nach Liga unterschiedlich
 * ("SKV Nüünerkiller 16 Eisingen", "9 Killer Eisingen", "9Killer" ...).
 */
function swIstEigeneMannschaft(string $name): bool
{
    return (bool) preg_match('/eisingen|n[üu]{1,2}nerkiller|9\s?killer/i', $name);
}

/**
 * Holt die aktuelle Liga-Tabelle (gecacht) und liefert daraus kompakt den
 * eigenen Tabellenstand – fuer die Startseiten-Kachel.
 *
 * @return array{platz:int,mannschaft:string,spiele:string,tp:string,mp:string}|null
 *         null, wenn die Tabelle nicht konfiguriert/erreichbar ist oder die
 *         eigene Mannschaft nicht darin vorkommt.
 */
function swEigenerTabellenstand(PDO $pdo): ?array
{
    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('sportwinner_saison_id', 'sportwinner_liga_id')");
        $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $e) {
        return null;
    }

    $saison = $settings['sportwinner_saison_id'] ?? '';
    $liga = $settings['sportwinner_liga_id'] ?? '';
    if (!$saison || !$liga) {
        return null;
    }

    $daten = fetchSportwinnerCached([
        'command' => 'GetTabelle',
        'id_saison' => $saison,
        'id_liga' => $liga,
        'sort' => 0,
        'nr_spieltag' => 100,
    ]);
    if (empty($daten) || !is_array($daten)) {
        return null;
    }

    $platz = 0;
    foreach ($daten as $row) {
        $platz++;
        $mannschaft = trim(str_ireplace(['(NBKV)', 'NBKV'], '', cleanSportwinnerHtml($row[2] ?? '')));
        if (!swIstEigeneMannschaft($mannschaft)) {
            continue;
        }
        return [
            'platz' => $platz,
            'gesamt' => count($daten),
            'mannschaft' => $mannschaft,
            'spiele' => cleanSportwinnerHtml($row[4] ?? ''),
            'tp' => cleanSportwinnerHtml($row[7] ?? '0') . ' - ' . cleanSportwinnerHtml($row[10] ?? '0'),
            'mp' => str_replace('.0', '', cleanSportwinnerHtml($row[13] ?? '0'))
                . ' - ' . str_replace('.0', '', cleanSportwinnerHtml($row[16] ?? '0')),
        ];
    }
    return null;
}

/**
 * Uebernimmt das Ergebnis eines geparsten Spielberichts in den passenden Termin.
 *
 * Bisher wurden MP/Holz doppelt gefuehrt: einmal aus Sportwinner geparst in
 * news_spielberichte, einmal von Hand im Termin. Diese Funktion schliesst die
 * Luecke – sie wird direkt nach dem Cachen eines Spielberichts aufgerufen.
 *
 * Sicherungen:
 *  - Ein bereits gefuelltes Ergebnis wird NIE ueberschrieben (Handeingabe gewinnt).
 *  - Zugeordnet wird ueber das Datum; zusaetzlich muss die Heim/Auswaerts-Lage
 *    zum Termin passen, sonst wird nichts geschrieben.
 *
 * @param string $datum      Sportwinner-Datum, z.B. "So. 19.04.2026"
 * @param string $heim       Heimmannschaft laut Spielbericht
 * @param string $gast       Gastmannschaft laut Spielbericht
 * @return int|null  ID des aktualisierten Termins, sonst null
 */
function swErgebnisInTermin(
    PDO $pdo,
    string $datum,
    string $heim,
    string $gast,
    $punkteHeim,
    $punkteGast,
    $holzHeim,
    $holzGast
): ?int {
    // "So. 19.04.2026" / "19.04.2026" -> 2026-04-19
    if (!preg_match('/(\d{1,2})\.(\d{1,2})\.(\d{4})/', $datum, $m)) {
        return null;
    }
    $iso = sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);

    $wirSindHeim = swIstEigeneMannschaft($heim);
    $wirSindGast = swIstEigeneMannschaft($gast);
    if ($wirSindHeim === $wirSindGast) {
        return null; // weder eindeutig unser Spiel noch zuordenbar
    }

    $toFloat = static function ($v): ?float {
        $v = str_replace(',', '.', trim(strip_tags((string) $v)));
        return is_numeric($v) ? (float) $v : null;
    };
    $toInt = static function ($v): ?int {
        $v = trim(strip_tags((string) $v));
        return is_numeric($v) ? (int) $v : null;
    };

    $mpWir = $toFloat($wirSindHeim ? $punkteHeim : $punkteGast);
    $mpGeg = $toFloat($wirSindHeim ? $punkteGast : $punkteHeim);
    $holzWir = $toInt($wirSindHeim ? $holzHeim : $holzGast);
    $holzGeg = $toInt($wirSindHeim ? $holzGast : $holzHeim);

    if ($mpWir === null || $mpGeg === null) {
        return null;
    }

    try {
        // Nur Termine ohne bereits erfasstes Ergebnis, mit passender Heim-Lage
        $stmt = $pdo->prepare("
            SELECT id FROM termine
            WHERE is_deleted = 0
              AND typ = 'spiel'
              AND termin_datum = :datum
              AND heimspiel = :heim
              AND mp_wir IS NULL
              AND mp_gegner IS NULL
            LIMIT 2
        ");
        $stmt->execute([':datum' => $iso, ':heim' => $wirSindHeim ? 1 : 0]);
        $treffer = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // Nur bei genau einem Treffer schreiben – sonst ist die Zuordnung unklar
        if (count($treffer) !== 1) {
            return null;
        }
        $terminId = (int) $treffer[0];

        $pdo->prepare("
            UPDATE termine
            SET mp_wir = :mpw, mp_gegner = :mpg, holz_wir = :hw, holz_gegner = :hg
            WHERE id = :id
        ")->execute([
            ':mpw' => $mpWir,
            ':mpg' => $mpGeg,
            ':hw' => $holzWir,
            ':hg' => $holzGeg,
            ':id' => $terminId,
        ]);

        return $terminId;
    } catch (PDOException $e) {
        error_log('Ergebnis-Uebernahme: ' . $e->getMessage());
        return null;
    }
}
