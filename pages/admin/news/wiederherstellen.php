<?php
session_start();
$perms = $_SESSION['permissions'] ?? [];
if (empty($perms['news_delete_hard'])) {
    die("Zugriff verweigert: Du benötigst das Recht zum endgültigen Löschen, um News wiederherzustellen.");
}
require_once __DIR__ . '/../../../db.php';
csrf_verify();
$id = $_GET['id'] ?? 0;
if ($id) {
    $pdo->prepare("UPDATE news SET is_deleted = 0 WHERE id = ?")->execute([$id]);
}
header("Location: uebersicht.php");
exit;