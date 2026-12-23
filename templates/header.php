<?php
// Zentrale Vereins-Stammdaten (Name etc.) fuer Meta-Tags
$__verein = @include __DIR__ . '/../verein_info.php';
$__siteName = is_array($__verein) && !empty($__verein['name']) ? $__verein['name'] : 'SKV9killer.de';

$__title = isset($pageTitle) ? ($pageTitle . ' · ' . $__siteName) : $__siteName;
$__desc = isset($metaDescription) && $metaDescription !== ''
    ? $metaDescription
    : 'Sportkegeln beim ' . $__siteName . ' – Termine, Spieltage, Ergebnisse, News und aktuelle Liga-Tabelle.';
require_once __DIR__ . '/../site_helper.php';
// Basis-URL aus geprueftem Host (nicht blind aus dem Host-Header des Clients)
$__basis = siteBasisUrl();
$__url = $__basis . strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
// Statische Social-Card (1200x630). Das animierte Vereinslogo taugt dafuer nicht:
// 100x100 klein und als GIF von den meisten Netzwerken gar nicht als Vorschau gerendert.
$__ogImage = $__basis . '/assets/img/verein/og-image.jpg';
?>
<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($__title) ?></title>
    <meta name="description" content="<?= htmlspecialchars($__desc) ?>">
    <link rel="canonical" href="<?= htmlspecialchars($__url) ?>">

    <!-- Open Graph / Social -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= htmlspecialchars($__siteName) ?>">
    <meta property="og:title" content="<?= htmlspecialchars($__title) ?>">
    <meta property="og:description" content="<?= htmlspecialchars($__desc) ?>">
    <meta property="og:url" content="<?= htmlspecialchars($__url) ?>">
    <meta property="og:image" content="<?= htmlspecialchars($__ogImage) ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="theme-color" content="#f97316">

    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="apple-touch-icon" href="/assets/img/verein/logo-180.png">
    <link rel="manifest" href="/site.webmanifest">

    <?php /* Einzelne <link>-Tags statt einer @import-Kette in style.css: die drei
             Dateien laden so parallel statt nacheinander (spart Render-Roundtrips). */ ?>
    <link rel="stylesheet" href="<?= assetUrl('/assets/css/base.css') ?>">
    <link rel="stylesheet" href="<?= assetUrl('/assets/css/layout.css') ?>">
    <link rel="stylesheet" href="<?= assetUrl('/assets/css/components.css') ?>">
    <link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">

    <script src="/assets/vendor/jquery-3.7.1.min.js"></script>

    <?php if (!empty($useSelect2)): ?>
        <link href="/assets/vendor/select2/select2.min.css" rel="stylesheet">
        <script src="/assets/vendor/select2/select2.min.js"></script>
    <?php endif; ?>

    <?php if (!empty($useEditor)): ?>
        <script src="/assets/vendor/ckeditor/ckeditor.js"></script>
    <?php endif; ?>

    <?php
    // Strukturierte Daten (schema.org). Der Verein steht auf jeder Seite; die
    // Spieltage liefert nur die Termin-Seite ueber $strukturierteTermine mit.
    require_once __DIR__ . '/../strukturierte_daten.php';
    if (is_array($__verein)) {
        jsonLdAusgeben(jsonLdVerein($__verein, $__basis));
        foreach (jsonLdTermine($strukturierteTermine ?? [], $__verein, $__basis) as $__ev) {
            jsonLdAusgeben($__ev);
        }
    }
    ?>

    <style>
        /* Kleiner Fix für Select2 im Design */
        .select2-container--default .select2-selection--single {
            border-radius: 10px;
            height: 40px;
            border: 1px solid #ddd;
            padding-top: 5px;
        }
    </style>
</head>

<body>
    <!-- Verhindert das helle Flackern beim Seitenwechsel im Dark Mode -->
    <script>
        document.body.classList.add('no-transitions');
        if (localStorage.getItem('darkMode') === 'enabled') {
            document.body.classList.add('dark-mode');
        }
    </script>
