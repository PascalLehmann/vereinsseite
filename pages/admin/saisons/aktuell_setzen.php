<?php
session_start();
if (empty($_SESSION['permissions']['admin'])) {
    die("Zugriff verweigert.");
}
require_once __DIR__ . '/../../../db.php';
csrf_verify();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id) {
    $stmt = $pdo->prepare("SELECT label FROM saisons WHERE id = ?");
    $stmt->execute([$id]);
    $label = $stmt->fetchColumn();

    if ($label !== false) {
        $pdo->beginTransaction();
        $pdo->exec("UPDATE saisons SET ist_aktuell = 0");
        $pdo->prepare("UPDATE saisons SET ist_aktuell = 1 WHERE id = ?")->execute([$id]);
        $pdo->commit();
        $_SESSION['flash_success'] = "\"$label\" ist jetzt die aktuelle Saison.";
    }
}

header("Location: uebersicht.php");
exit;
