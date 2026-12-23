<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli-server' ? '1' : '0');

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: ../login.php");
    exit;
}
$roles = $_SESSION['roles'] ?? [];
if (!in_array('admin', $roles) && !in_array('autor', $roles)) {
    die("Zugriff verweigert.");
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../saison_helper.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $spielzeit = !empty($_POST['spielzeit']) ? $_POST['spielzeit'] : null;
    $wochentag = !empty($_POST['wochentag']) ? $_POST['wochentag'] : null;
    $bahnen = trim($_POST['bahnen'] ?? '');
    $saison_ids = (array) ($_POST['saison_ids'] ?? []);

    $stmt = $pdo->prepare("UPDATE gegner SET name = ?, strasse = ?, plz = ?, ort = ?, spielzeit = ?, wochentag = ?, bahnen = ? WHERE id = ?");
    $stmt->execute([$_POST['name'], $_POST['strasse'], $_POST['plz'], $_POST['ort'], $spielzeit, $wochentag, $bahnen, $_POST['id']]);

    setSaisonIdsFuerGegner($pdo, (int) $_POST['id'], $saison_ids);
}
header("Location: uebersicht.php?updated=1");
exit;