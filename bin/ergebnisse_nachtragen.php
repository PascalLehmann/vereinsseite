<?php
/**
 * Traegt Ergebnisse aus bereits gecachten Spielberichten in die Termine nach.
 *
 *     php /pfad/zu/httpdocs/bin/ergebnisse_nachtragen.php
 *
 * Neue Spielberichte landen automatisch im Termin (siehe swErgebnisInTermin(),
 * aufgerufen aus pages/news/news-details.php). Dieses Skript ist fuer Berichte,
 * die vor der Umstellung gecacht wurden – oder fuer Termine, die erst nach dem
 * Spielbericht angelegt wurden. Ein bereits erfasstes Ergebnis wird nie
 * ueberschrieben, mehrfaches Ausfuehren schadet also nicht.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Dieses Skript laeuft nur ueber die Kommandozeile.\n");
}

if (!is_dir((string) ini_get('session.save_path')) || !is_writable((string) ini_get('session.save_path'))) {
    @ini_set('session.save_path', sys_get_temp_dir());
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../sportwinner_helper.php';

$berichte = $pdo->query("
    SELECT news_id, datum, heim, gast, punkte_heim, punkte_gast, holz_heim, holz_gast
    FROM news_spielberichte
    ORDER BY news_id
")->fetchAll(PDO::FETCH_ASSOC);

$uebernommen = 0;
$ohneZuordnung = 0;

foreach ($berichte as $b) {
    $terminId = swErgebnisInTermin(
        $pdo,
        (string) $b['datum'],
        (string) $b['heim'],
        (string) $b['gast'],
        $b['punkte_heim'],
        $b['punkte_gast'],
        $b['holz_heim'],
        $b['holz_gast']
    );

    if ($terminId) {
        printf(
            "  OK  %-14s %-34s %s:%s  -> Termin #%d\n",
            $b['datum'],
            mb_strimwidth($b['heim'] . ' - ' . $b['gast'], 0, 34, '…'),
            $b['punkte_heim'],
            $b['punkte_gast'],
            $terminId
        );
        $uebernommen++;
    } else {
        printf(
            "  --  %-14s %-34s (kein passender Termin ohne Ergebnis)\n",
            $b['datum'],
            mb_strimwidth($b['heim'] . ' - ' . $b['gast'], 0, 34, '…')
        );
        $ohneZuordnung++;
    }
}

printf(
    "\n%d Spielbericht(e) geprueft: %d uebernommen, %d ohne Zuordnung.\n",
    count($berichte),
    $uebernommen,
    $ohneZuordnung
);
