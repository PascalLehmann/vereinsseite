<?php
/**
 * Aktualisiert die Saisonbestenliste der laufenden Saison aus Sportwinner.
 *
 * Fuer einen woechentlichen Plesk Scheduled Task (montags frueh):
 *     php /pfad/zu/httpdocs/bin/refresh_bestenliste.php
 *
 * Ohne diesen Task greift der Lazy-Fallback beim ersten Seitenaufruf ab Montag
 * (siehe saison_bestenliste_helper.php). Nur ueber die Kommandozeile aufrufbar.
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

$s = bl_aktuelle_saison($pdo);
if (!$s) {
    fwrite(STDERR, "Keine aktuelle Saison markiert (saisons.ist_aktuell).\n");
    exit(1);
}

$rows = refreshSaisonBestenliste($pdo, true);
$stand = bl_cache_stand($pdo, (int) $s['id']);

fwrite(STDOUT, sprintf(
    "[%s] Saison %s: %d Spieler in der Bestenliste. Stand: %s\n",
    date('c'),
    $s['label'],
    count($rows),
    $stand ?? 'unbekannt'
));
