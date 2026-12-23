<?php
/**
 * Helfer rund um Galerie-Bildpfade (oeffentlich + Admin nutzbar).
 *
 * Zu jedem Galeriebild liegt ein verkleinertes Thumbnail neben dem Original:
 *   /uploads/galerie/abc.webp  ->  /uploads/galerie/abc_thumb.webp
 *   /uploads/galerie/abc.jpg   ->  /uploads/galerie/abc_thumb.webp
 *
 * Thumbnails werden beim Upload erzeugt (pages/admin/galerie/hochladen.php)
 * bzw. fuer den Altbestand einmalig per bin/generate_thumbs.php.
 */

/** Breite, auf die Galerie-Thumbnails verkleinert werden (deckt 250px-Kacheln auch bei 2x-Displays ab). */
const GALERIE_THUMB_WIDTH = 500;

/**
 * Wandelt einen Bildpfad in den zugehoerigen Thumbnail-Pfad um (rein rechnerisch,
 * ohne zu pruefen ob die Datei existiert).
 */
function galerieThumbPfad(string $bildPfad): string
{
    return preg_replace('/\.[^.\/]+$/', '', $bildPfad) . '_thumb.webp';
}

/**
 * Liefert den anzuzeigenden Pfad fuer eine Galerie-Kachel: das Thumbnail, falls
 * vorhanden – sonst als Fallback das Originalbild (Altbestand ohne Thumbnail,
 * oder GD-Fehler bei der Generierung).
 */
function galerieThumb(?string $bildPfad): string
{
    if (!$bildPfad) {
        return '';
    }
    $thumb = galerieThumbPfad($bildPfad);
    if (is_file(__DIR__ . $thumb)) {
        return $thumb;
    }
    return $bildPfad;
}
