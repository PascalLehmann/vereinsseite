<?php
/**
 * Erzeugt fehlende Galerie-Thumbnails fuer den Altbestand.
 *
 *     php /pfad/zu/httpdocs/bin/generate_thumbs.php          (nur fehlende)
 *     php /pfad/zu/httpdocs/bin/generate_thumbs.php --force  (alle neu erzeugen)
 *
 * Neue Uploads bekommen ihr Thumbnail direkt beim Hochladen; dieses Skript ist
 * fuer Bilder gedacht, die vor der Umstellung hochgeladen wurden. Mehrfaches
 * Ausfuehren schadet nicht. Nur ueber die Kommandozeile aufrufbar.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Dieses Skript laeuft nur ueber die Kommandozeile.\n");
}

$force = in_array('--force', $argv ?? [], true);

require_once __DIR__ . '/../bild_helper.php';
require_once __DIR__ . '/../pages/admin/image_helper.php';

$root = dirname(__DIR__);
$verzeichnis = $root . '/uploads/galerie/';

if (!is_dir($verzeichnis)) {
    exit("Kein Galerie-Verzeichnis unter $verzeichnis gefunden.\n");
}

$erzeugt = 0;
$uebersprungen = 0;
$fehler = 0;
$gespartGesamt = 0;

foreach (glob($verzeichnis . '*') as $datei) {
    if (!is_file($datei)) {
        continue;
    }
    $name = basename($datei);

    // Thumbnails selbst nicht wieder als Quelle verwenden
    if (str_contains($name, '_thumb.webp')) {
        continue;
    }
    if (!@getimagesize($datei)) {
        continue; // keine Bilddatei
    }

    $ziel = $verzeichnis . galerieThumbPfad($name);

    if (!$force && is_file($ziel)) {
        $uebersprungen++;
        continue;
    }

    if (createThumbWebp($datei, $ziel, GALERIE_THUMB_WIDTH)) {
        $vorher = filesize($datei);
        $nachher = filesize($ziel);
        $gespartGesamt += ($vorher - $nachher);
        printf(
            "  OK  %-42s %7s KB  ->  %6s KB\n",
            $name,
            number_format($vorher / 1024, 0, ',', '.'),
            number_format($nachher / 1024, 0, ',', '.')
        );
        $erzeugt++;
    } else {
        printf("  FEHLER  %s (GD konnte das Bild nicht verarbeiten)\n", $name);
        $fehler++;
    }
}

printf(
    "\n%d Thumbnail(s) erzeugt, %d bereits vorhanden, %d Fehler. Ersparnis pro Kachelansicht: %s KB.\n",
    $erzeugt,
    $uebersprungen,
    $fehler,
    number_format($gespartGesamt / 1024, 0, ',', '.')
);
