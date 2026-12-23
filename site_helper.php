<?php
/**
 * Kleine Helfer fuer absolute URLs.
 *
 * $_SERVER['HTTP_HOST'] kommt vom Client und darf nicht ungeprueft in Canonical-,
 * og:url-, Sitemap- oder iCal-Ausgaben landen (Host-Header-Injection / Cache-
 * Poisoning). Es wird deshalb nur die eigene Domain (bzw. localhost fuer die
 * lokale Entwicklung) akzeptiert, alles andere faellt auf die Hauptdomain zurueck.
 */

if (!function_exists('siteHost')) {
    function siteHost(): string
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if (preg_match('/^((www\.)?skv9killer\.de|localhost|127\.0\.0\.1)(:\d{1,5})?$/', $host)) {
            return $host;
        }
        return 'skv9killer.de';
    }
}

if (!function_exists('siteBasisUrl')) {
    /** Schema + Host ohne abschliessenden Slash, z.B. "https://skv9killer.de". */
    function siteBasisUrl(): string
    {
        $host = siteHost();
        $istLokal = str_starts_with($host, 'localhost') || str_starts_with($host, '127.0.0.1');
        $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['SERVER_PORT'] ?? '') == 443;
        return (($https || !$istLokal) ? 'https' : 'http') . '://' . $host;
    }
}

if (!function_exists('assetUrl')) {
    /**
     * Haengt die Aenderungszeit der Datei als ?v=... an einen /assets/-Pfad. So holen
     * Browser und Service Worker nach einem Deployment sofort die neue Version, statt
     * bis zu 7 Tage eine alte CSS-/JS-Datei aus dem Cache zu verwenden.
     */
    function assetUrl(string $pfad): string
    {
        $datei = __DIR__ . $pfad;
        return is_file($datei) ? $pfad . '?v=' . filemtime($datei) : $pfad;
    }
}
