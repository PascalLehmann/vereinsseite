<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli-server' ? '1' : '0');

// 1. ZUGRIFFSPRÜFUNG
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
    $name = trim($_POST['name'] ?? '');
    $strasse = trim($_POST['strasse'] ?? '');
    $plz = trim($_POST['plz'] ?? '');
    $ort = trim($_POST['ort'] ?? '');
    $spielzeit = !empty($_POST['spielzeit']) ? $_POST['spielzeit'] : null;
    $wochentag = !empty($_POST['wochentag']) ? $_POST['wochentag'] : null;
    $bahnen = trim($_POST['bahnen'] ?? '');
    $saison_ids = (array) ($_POST['saison_ids'] ?? []);

    if (!empty($name)) {
        $stmt = $pdo->prepare("INSERT INTO gegner (name, strasse, plz, ort, spielzeit, wochentag, bahnen) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$name, $strasse, $plz, $ort, $spielzeit, $wochentag, $bahnen]);
        setSaisonIdsFuerGegner($pdo, (int) $pdo->lastInsertId(), $saison_ids);
    }
    header("Location: uebersicht.php?success=1");
    exit;
}
header("Location: uebersicht.php");
exit;