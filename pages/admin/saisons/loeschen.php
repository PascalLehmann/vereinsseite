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
        // gegner_saison haengt per ON DELETE CASCADE ab, termine.saison_id per ON DELETE SET NULL.
        $pdo->prepare("DELETE FROM saisons WHERE id = ?")->execute([$id]);
        $_SESSION['flash_success'] = "Saison \"$label\" wurde gelöscht.";
    }
}

header("Location: uebersicht.php");
exit;
