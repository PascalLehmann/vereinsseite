<?php
/**
 * CSRF-Schutz. Wird von db.php eingebunden, daher auf fast jeder Seite verfügbar.
 *
 *  - In Formularen:   <?= csrf_field() ?>
 *  - In GET-Links:    ...loeschen.php?id=5&<?= csrf_query() ?>
 *  - In Handlern:     csrf_verify();   (ganz oben, nach der Login-Prüfung)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function csrf_token(): string
{
    return $_SESSION['csrf_token'] ?? '';
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES) . '">';
}

function csrf_query(): string
{
    return 'csrf_token=' . urlencode(csrf_token());
}

/**
 * Schützt state-changing Requests gegen CSRF. Zwei Mechanismen (einer muss greifen):
 *   1) gültiges csrf_token in POST/GET  (Formulare)
 *   2) Fetch-Metadata: Sec-Fetch-Site = same-origin/same-site  (Klick auf eigene Links)
 * Zusammen mit dem SameSite=Lax-Cookie deckt das die relevanten CSRF-Vektoren ab.
 * Bei Fehler: Abbruch mit HTTP 419.
 */
function csrf_verify(): void
{
    $sent = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
    if (is_string($sent) && $sent !== '' && hash_equals(csrf_token(), $sent)) {
        return;
    }

    $sfs = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? null;
    if ($sfs !== null && in_array($sfs, ['same-origin', 'same-site'], true)) {
        return;
    }

    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>Sicherheitsfehler</title>'
        . '<div style="font-family:sans-serif;max-width:500px;margin:60px auto;text-align:center">'
        . '<h2>Sicherheitsfehler</h2>'
        . '<p>Diese Aktion konnte nicht bestätigt werden.</p>'
        . '<p>Bitte gehe zurück, lade die Seite neu und versuche es erneut.</p>'
        . '<p><a href="javascript:history.back()">&laquo; Zurück</a></p></div>';
    exit;
}
