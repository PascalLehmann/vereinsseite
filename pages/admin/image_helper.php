<?php
/**
 * Obergrenze fuer die Pixelzahl eines Uploads. GD haelt das Bild unkomprimiert im
 * Speicher (ca. 4 Byte/Pixel); ein kleines, aber extrem grosses PNG ("Decompression
 * Bomb") wuerde sonst das PHP-Speicherlimit sprengen.
 */
const BILD_MAX_PIXEL = 40000000; // 40 Megapixel

function bildGroesseErlaubt(array $info): bool
{
    return ($info[0] ?? 0) > 0 && ($info[1] ?? 0) > 0 && ($info[0] * $info[1]) <= BILD_MAX_PIXEL;
}

/**
 * Skaliert und komprimiert ein Bild.
 * @param string $sourcePath Temporärer Pfad des hochgeladenen Bildes
 * @param string $targetPath Zielpfad auf dem Server
 * @param int $maxWidth Maximale Breite in Pixeln
 * @param int $quality Bildqualität (0-100)
 * @return bool True bei Erfolg, sonst False
 */
function resizeAndCompressImage($sourcePath, $targetPath, $maxWidth = 1920, $quality = 80)
{
    // Prüfen, ob die GD-Bibliothek auf dem Server aktiviert ist
    if (!extension_loaded('gd'))
        return false;

    $info = @getimagesize($sourcePath);
    if (!$info || !bildGroesseErlaubt($info))
        return false;

    $mime = $info['mime'];
    $width = $info[0];
    $height = $info[1];

    // Nur verkleinern, wenn das Bild breiter als $maxWidth ist
    if ($width > $maxWidth) {
        $newWidth = $maxWidth;
        $newHeight = (int) max(1, round(($height / $width) * $maxWidth));
    } else {
        $newWidth = $width;
        $newHeight = $height;
    }

    $image = null;
    switch ($mime) {
        case 'image/jpeg':
            $image = @imagecreatefromjpeg($sourcePath);
            break;
        case 'image/png':
            $image = @imagecreatefrompng($sourcePath);
            break;
        case 'image/webp':
            $image = @imagecreatefromwebp($sourcePath);
            break;
        default:
            return false; // Nicht unterstütztes Format
    }

    if (!$image)
        return false;

    $newImage = imagecreatetruecolor($newWidth, $newHeight);

    // Transparenz für PNG und WebP erhalten
    if ($mime == 'image/png' || $mime == 'image/webp') {
        imagealphablending($newImage, false);
        imagesavealpha($newImage, true);
        $transparent = imagecolorallocatealpha($newImage, 255, 255, 255, 127);
        imagefilledrectangle($newImage, 0, 0, $newWidth, $newHeight, $transparent);
    }

    imagecopyresampled($newImage, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

    $success = false;
    switch ($mime) {
        case 'image/jpeg':
            $success = imagejpeg($newImage, $targetPath, $quality);
            break;
        case 'image/png':
            // PNG nutzt ein Kompressionslevel von 0 bis 9
            $pngQuality = round((100 - $quality) / 10);
            $success = imagepng($newImage, $targetPath, max(0, min(9, $pngQuality)));
            break;
        case 'image/webp':
            $success = imagewebp($newImage, $targetPath, $quality);
            break;
    }

    return $success;
}

/**
 * Skaliert ein hochgeladenes Bild und speichert es IMMER als WebP.
 * Spart gegenüber JPEG/PNG typisch ~25-35 % Dateigröße bei gleicher Optik.
 *
 * @param string $sourcePath      Temporärer Pfad des Uploads
 * @param string $targetPathNoExt Zielpfad OHNE Endung (".webp" wird angehängt)
 * @param int    $maxWidth        Maximale Breite in Pixeln
 * @param int    $quality         WebP-Qualität (0-100)
 * @return string|null  Der finale Dateiname (Basename inkl. ".webp") oder null bei Fehler
 */
function resizeCompressToWebp($sourcePath, $targetPathNoExt, $maxWidth = 1600, $quality = 82)
{
    if (!extension_loaded('gd') || !function_exists('imagewebp')) {
        return null;
    }

    $info = @getimagesize($sourcePath);
    if (!$info || !bildGroesseErlaubt($info)) {
        return null;
    }
    $mime = $info['mime'];
    $width = $info[0];
    $height = $info[1];

    switch ($mime) {
        case 'image/jpeg':
            $image = @imagecreatefromjpeg($sourcePath);
            break;
        case 'image/png':
            $image = @imagecreatefrompng($sourcePath);
            break;
        case 'image/webp':
            $image = @imagecreatefromwebp($sourcePath);
            break;
        default:
            return null;
    }
    if (!$image) {
        return null;
    }

    if ($width > $maxWidth) {
        $newWidth = $maxWidth;
        $newHeight = (int) max(1, round(($height / $width) * $maxWidth));
    } else {
        $newWidth = $width;
        $newHeight = $height;
    }

    $newImage = imagecreatetruecolor($newWidth, $newHeight);
    // Transparenz erhalten (PNG / WebP)
    imagealphablending($newImage, false);
    imagesavealpha($newImage, true);
    $transparent = imagecolorallocatealpha($newImage, 255, 255, 255, 127);
    imagefilledrectangle($newImage, 0, 0, $newWidth, $newHeight, $transparent);

    imagecopyresampled($newImage, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

    $targetPath = $targetPathNoExt . '.webp';
    $success = imagewebp($newImage, $targetPath, $quality);

    return $success ? basename($targetPath) : null;
}

/**
 * Erzeugt ein Thumbnail als WebP unter einem exakt vorgegebenen Zielpfad.
 *
 * Unterschied zu resizeCompressToWebp(): der Zielpfad wird 1:1 uebernommen (inkl.
 * Endung) und die EXIF-Orientierung wird beruecksichtigt – GD ignoriert sie sonst,
 * wodurch Handyfotos im Thumbnail quer liegen wuerden.
 *
 * @param string $sourcePath Pfad des Quellbildes
 * @param string $targetPath Vollstaendiger Zielpfad (".webp")
 * @param int    $maxWidth   Maximale Breite in Pixeln
 * @param int    $quality    WebP-Qualitaet (0-100)
 * @return bool True bei Erfolg
 */
function createThumbWebp($sourcePath, $targetPath, $maxWidth = 500, $quality = 78)
{
    if (!extension_loaded('gd') || !function_exists('imagewebp')) {
        return false;
    }

    $info = @getimagesize($sourcePath);
    if (!$info || !bildGroesseErlaubt($info)) {
        return false;
    }

    switch ($info['mime']) {
        case 'image/jpeg':
            $image = @imagecreatefromjpeg($sourcePath);
            break;
        case 'image/png':
            $image = @imagecreatefrompng($sourcePath);
            break;
        case 'image/webp':
            $image = @imagecreatefromwebp($sourcePath);
            break;
        default:
            return false;
    }
    if (!$image) {
        return false;
    }

    // EXIF-Orientierung anwenden (nur JPEG traegt sie ueberhaupt)
    if ($info['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($sourcePath);
        switch ($exif['Orientation'] ?? 1) {
            case 3:
                $image = imagerotate($image, 180, 0);
                break;
            case 6:
                $image = imagerotate($image, -90, 0);
                break;
            case 8:
                $image = imagerotate($image, 90, 0);
                break;
        }
    }

    // Masse nach einer moeglichen Drehung neu bestimmen
    $width = imagesx($image);
    $height = imagesy($image);

    if ($width > $maxWidth) {
        $newWidth = $maxWidth;
        $newHeight = (int) max(1, round(($height / $width) * $maxWidth));
    } else {
        $newWidth = $width;
        $newHeight = $height;
    }

    $thumb = imagecreatetruecolor($newWidth, $newHeight);
    imagealphablending($thumb, false);
    imagesavealpha($thumb, true);
    $transparent = imagecolorallocatealpha($thumb, 255, 255, 255, 127);
    imagefilledrectangle($thumb, 0, 0, $newWidth, $newHeight, $transparent);

    imagecopyresampled($thumb, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

    $success = imagewebp($thumb, $targetPath, $quality);

    return (bool) $success;
}