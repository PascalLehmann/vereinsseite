<?php
session_start();
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../sportwinner_helper.php';
csrf_verify();

// --- Berechtigungen pruefen ---
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("HTTP/1.1 403 Forbidden");
    exit;
}
if (empty($_SESSION['permissions']['news_edit'])) {
    die("Zugriff verweigert.");
}

$news_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$news_id) {
    die("Ungültige News-ID.");
}

$stmt = $pdo->prepare("SELECT sw_saison_id, sw_liga_id, sw_spieltag FROM news WHERE id = :id AND is_deleted = 0");
$stmt->execute([':id' => $news_id]);
$news = $stmt->fetch(PDO::FETCH_ASSOC);

if ($news && !empty($news['sw_saison_id']) && !empty($news['sw_liga_id']) && !empty($news['sw_spieltag'])) {
    // Gecachtes Ergebnis verwerfen, damit news-details.php beim naechsten Aufruf
    // wieder frisch von Sportwinner abfragt.
    $pdo->prepare("DELETE FROM news_spielberichte WHERE news_id = :id")->execute([':id' => $news_id]);

    // Negativ-Cache fuer dieses Spiel zuruecksetzen, damit der manuelle Versuch
    // nicht durch die Cooldown-Zeit uebersprungen wird.
    $spielInfo = swSucheSpielFuerSpieltag(
        (string) $news['sw_saison_id'],
        (string) $news['sw_liga_id'],
        (int) $news['sw_spieltag']
    );
    if ($spielInfo) {
        swSpielberichtFehlschlagZuruecksetzen('spielbericht_detail_' . $spielInfo['id_spiel']);
    }
}

header("Location: news-details.php?id=" . $news_id);
exit;
