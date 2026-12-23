<?php
/**
 * Dynamische XML-Sitemap.
 *
 * Ersetzt die frueher statische sitemap.xml: die Detailseiten (News, Galerie-
 * Kategorien) kamen dort nie an, obwohl genau sie den durchsuchbaren Inhalt
 * tragen. Erreichbar bleibt sie unter /sitemap.xml (RewriteRule in .htaccess).
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/site_helper.php';

header('Content-Type: application/xml; charset=UTF-8');

$basis = siteBasisUrl();

/** @var array<int, array{0:string,1:string,2:?string}> [Pfad, changefreq, lastmod] */
$urls = [
    ['/', 'weekly', null],
    ['/pages/news/news.php', 'weekly', null],
    ['/pages/termine/termine.php', 'weekly', null],
    ['/pages/verein/tabelle.php', 'daily', null],
    ['/pages/verein/vorstand.php', 'monthly', null],
    ['/pages/verein/spieler.php', 'monthly', null],
    ['/pages/verein/bestenliste.php', 'monthly', null],
    ['/pages/verein/ueber-uns.php', 'yearly', null],
    ['/pages/galerie/galerie.php', 'monthly', null],
    // gegner-bilanz.php fehlt hier bewusst: nur fuer eingeloggte Nutzer sichtbar,
    // gehoert damit nicht in den Suchmaschinen-Index.
    ['/pages/rechtliches/impressum.php', 'yearly', null],
    ['/pages/rechtliches/datenschutz.php', 'yearly', null],
];

try {
    // News-Detailseiten
    $stmt = $pdo->query("SELECT id, erstellt_am FROM news WHERE is_deleted = 0 ORDER BY erstellt_am DESC");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $n) {
        $urls[] = [
            '/pages/news/news-details.php?id=' . (int) $n['id'],
            'monthly',
            $n['erstellt_am'] ? date('Y-m-d', strtotime($n['erstellt_am'])) : null,
        ];
    }

    // Galerie-Kategorien
    $stmt = $pdo->query("SELECT id FROM galerie_kategorien WHERE is_deleted = 0 ORDER BY id");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $k) {
        $urls[] = ['/pages/galerie/galerie-details.php?id=' . (int) $k['id'], 'monthly', null];
    }
} catch (PDOException $e) {
    // Bei DB-Problemen liefern wir wenigstens die statischen Seiten aus.
    error_log('Sitemap: ' . $e->getMessage());
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as [$pfad, $freq, $lastmod]) {
    echo '  <url><loc>' . htmlspecialchars($basis . $pfad, ENT_XML1) . '</loc>';
    if ($lastmod) {
        echo '<lastmod>' . $lastmod . '</lastmod>';
    }
    echo '<changefreq>' . $freq . '</changefreq></url>' . "\n";
}
echo '</urlset>' . "\n";
