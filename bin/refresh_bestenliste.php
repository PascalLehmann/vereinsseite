<?php
/**
 * Aktualisiert aus Sportwinner
 *   1. die Saisonbestenliste der laufenden Saison (ALLE Ligen) und
 *   2. die Mannschaftsrekorde Heim/Auswaerts ueber alle Saisons.
 *
 * Fuer einen woechentlichen Plesk Scheduled Task (montags frueh):
 *     php /pfad/zu/httpdocs/bin/refresh_bestenliste.php
 * Mit --voll werden zusaetzlich alle zurueckliegenden Saisons komplett neu abgeglichen.
 *
 * Ohne diesen Task greift fuer Schritt 1 der Lazy-Fallback beim ersten Seitenaufruf ab
 * Montag (siehe saison_bestenliste_helper.php); die Mannschaftsrekorde werden nur hier
 * und ueber den Admin-Button aktualisiert. Nur ueber die Kommandozeile aufrufbar.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Dieses Skript laeuft nur ueber die Kommandozeile.\n");
}

// Kein Session-Store noetig/verfuegbar im Cron -> Warnung aus csrf.php vermeiden.
if (!is_dir((string) ini_get('session.save_path')) || !is_writable((string) ini_get('session.save_path'))) {
    @ini_set('session.save_path', sys_get_temp_dir());
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../saison_bestenliste_helper.php';
require_once __DIR__ . '/../mannschaftsrekord_helper.php';

$s = bl_aktuelle_saison($pdo);
if (!$s) {
    fwrite(STDERR, "Keine aktuelle Saison markiert (saisons.ist_aktuell).\n");
    exit(1);
}

$voll = in_array('--voll', $argv ?? [], true);

$info = null;
$rows = refreshSaisonBestenliste($pdo, true, $info);
$stand = bl_cache_stand($pdo, (int) $s['id']);

fwrite(STDOUT, sprintf(
    "[%s] Saison %s: %d Spieler aus %d Ligen durchsucht (%s). Stand: %s%s%s\n",
    date('c'),
    $s['label'],
    count($rows),
    $info['ligen'],
    $info['ligen_mit_spielern'] ? implode(', ', $info['ligen_mit_spielern']) : 'keine Treffer',
    $stand ?? 'unbekannt',
    $info['api_fehler'] ? ' [Sportwinner nicht erreichbar - alter Stand behalten]' : '',
    $info['abgebrochen'] ? ' [Zeitbudget ueberschritten - alter Stand behalten]' : ''
));

$mr = mr_import($pdo, $voll, 300);
if (!$mr['ok']) {
    fwrite(STDERR, "Mannschaftsrekorde: " . $mr['fehler'] . "\n");
    exit(1);
}
$rek = mr_rekorde($pdo);
fwrite(STDOUT, sprintf(
    "[%s] Mannschaftsrekorde: %d Saison(en), %d Liga-Spielplaene, %d eigene Spiele geprueft, %d neu erfasst, %d ohne Holz, %d noch offen.%s%s\n",
    date('c'),
    $mr['saisons'],
    $mr['ligen'],
    $mr['spiele'],
    $mr['neu'],
    $mr['ohne_holz'],
    $mr['offen'],
    $mr['abgebrochen'] ? ' [abgebrochen - naechster Lauf macht weiter]' : '',
    $mr['holz_fehler'] ? ' [Spielerdetails nicht abrufbar - Fingerprint data/sw_thumbmark.json pruefen]' : ''
));
foreach (['heim' => 'Heim-Rekord', 'auswaerts' => 'Auswaerts-Rekord'] as $k => $titel) {
    if ($rek[$k]) {
        fwrite(STDOUT, sprintf(
            "  %s: %d Holz gegen %s (%s)\n",
            $titel,
            $rek[$k]['holz'],
            $rek[$k]['gegner'],
            $rek[$k]['datum'] ?? 'Datum unbekannt'
        ));
    }
}
