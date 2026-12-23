<?php
/**
 * iCal-Export aller Vereinstermine.
 * Aufruf: /pages/termine/ical.php  (im Kalender als Abo-URL hinterlegbar)
 */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../site_helper.php';
$verein = @include __DIR__ . '/../../verein_info.php';
$vereinName = is_array($verein) && !empty($verein['name']) ? $verein['name'] : 'SKV9killer';
$heimOrt = is_array($verein)
    ? trim(($verein['strasse'] ?? '') . ', ' . ($verein['plz'] ?? '') . ' ' . ($verein['ort'] ?? ''), ', ')
    : '';

$rows = $pdo->query(
    "SELECT t.*, g.name AS gegner_name, g.strasse AS g_str, g.plz AS g_plz, g.ort AS g_ort
     FROM termine t
     LEFT JOIN gegner g ON g.id = t.gegner_id
     WHERE t.is_deleted = 0
     ORDER BY t.termin_datum ASC"
)->fetchAll(PDO::FETCH_ASSOC);

function icalEscape(string $s): string
{
    // Erst Backslash/Komma/Semikolon escapen, DANACH Zeilenumbrueche durch das
    // Zeichenpaar "\n" ersetzen – andersherum wuerde der Backslash des "\n" selbst
    // wieder escaped und im Kalender als Text "\n" statt als Umbruch erscheinen.
    $s = addcslashes($s, ",;\\");
    return str_replace(["\r\n", "\r", "\n"], '\\n', $s);
}
function icalFold(string $line): string
{
    // RFC5545: Zeilen auf max. 75 Oktett falten – und dabei keine UTF-8-Zeichen
    // (Umlaute, "–" ...) mittendrin zerschneiden.
    $out = '';
    $aktuell = '';
    foreach (preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $zeichen) {
        // Folgezeilen beginnen mit einem Leerzeichen und haben daher 1 Oktett weniger Platz
        $limit = $out === '' ? 75 : 74;
        if (strlen($aktuell) + strlen($zeichen) > $limit) {
            $out .= ($out === '' ? '' : "\r\n ") . $aktuell;
            $aktuell = '';
        }
        $aktuell .= $zeichen;
    }
    return $out === '' ? $aktuell : $out . "\r\n " . $aktuell;
}

$host = siteHost();
$lines = [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//' . $vereinName . '//Termine//DE',
    'CALSCALE:GREGORIAN',
    'METHOD:PUBLISH',
    'X-WR-CALNAME:' . icalEscape($vereinName . ' – Termine'),
    'X-WR-TIMEZONE:Europe/Berlin',
];

$now = gmdate('Ymd\THis\Z');
foreach ($rows as $t) {
    $datum = $t['termin_datum'];
    $zeit = $t['uhrzeit'] && $t['uhrzeit'] !== '00:00:00' ? $t['uhrzeit'] : null;

    $dtStart = str_replace('-', '', $datum) . ($zeit ? 'T' . str_replace(':', '', substr($zeit, 0, 8)) : '');
    $isDated = $zeit !== null;

    if ($t['typ'] === 'spiel') {
        $heim = (int) $t['heimspiel'] === 1;
        $titel = ($heim ? 'Heimspiel' : 'Auswärtsspiel') . ' gegen ' . ($t['gegner_name'] ?? 'Gegner');
        $ort = $heim
            ? $heimOrt
            : trim(($t['g_str'] ?? '') . ', ' . ($t['g_plz'] ?? '') . ' ' . ($t['g_ort'] ?? ''), ', ');
        $beschr = [];
        $tpZeit = ($t['treffpunkt_zeit'] && $t['treffpunkt_zeit'] !== '00:00:00') ? substr($t['treffpunkt_zeit'], 0, 5) : '';
        if ($heim && !$tpZeit && $zeit) {
            // Heimspiel: Treffpunkt immer 30 Min. vor Spielbeginn.
            $tpZeit = date('H:i', strtotime($zeit) - 30 * 60);
        }
        if ($tpZeit) {
            $beschr[] = 'Treffpunkt: ' . $tpZeit . ' Uhr'
                . ($heim ? ' – Vereinsheim' : ($t['treffpunkt_ort'] ? ' – ' . $t['treffpunkt_ort'] : ''));
        }
        if ($t['sw_spieltag'] > 0) {
            $beschr[] = 'Spieltag ' . (int) $t['sw_spieltag'];
        }
        $description = implode('\\n', array_map('icalEscape', $beschr));
    } else {
        $titel = $t['titel'] ?: ($t['veranstaltungsart'] ?: 'Vereinstermin');
        $ort = $t['ort'] ?? '';
        $description = icalEscape((string) ($t['beschreibung'] ?? ''));
    }

    $lines[] = 'BEGIN:VEVENT';
    $lines[] = 'UID:termin-' . $t['id'] . '@' . $host;
    $lines[] = 'DTSTAMP:' . $now;
    if ($isDated) {
        $lines[] = 'DTSTART;TZID=Europe/Berlin:' . $dtStart;
        // Spiel ~4h, Event ~2h annehmen (Server läuft auf Europe/Berlin)
        $endTs = strtotime($datum . ' ' . substr($zeit, 0, 8) . ' +' . ($t['typ'] === 'spiel' ? '4 hours' : '2 hours'));
        $lines[] = 'DTEND;TZID=Europe/Berlin:' . date('Ymd\THis', $endTs);
    } else {
        $lines[] = 'DTSTART;VALUE=DATE:' . $dtStart;
    }
    $lines[] = icalFold('SUMMARY:' . icalEscape($titel));
    if ($ort !== '') {
        $lines[] = icalFold('LOCATION:' . icalEscape($ort));
    }
    if ($description !== '') {
        $lines[] = icalFold('DESCRIPTION:' . $description);
    }
    $lines[] = 'END:VEVENT';
}
$lines[] = 'END:VCALENDAR';

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: inline; filename="skv9killer-termine.ics"');
header('Cache-Control: public, max-age=1800');
echo implode("\r\n", $lines) . "\r\n";
