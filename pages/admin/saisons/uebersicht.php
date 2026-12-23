<?php
session_start();
if (empty($_SESSION['permissions']['admin'])) {
    die("Zugriff verweigert: Nur für Admins.");
}

require_once __DIR__ . '/../../../db.php';

$flash_error = $_SESSION['flash_error'] ?? null;
$flash_success = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_error'], $_SESSION['flash_success']);

$saisons = $pdo->query(
    "SELECT s.*,
            (SELECT COUNT(*) FROM gegner_saison gs WHERE gs.saison_id = s.id) AS anzahl_gegner,
            (SELECT COUNT(*) FROM termine t WHERE t.saison_id = s.id)          AS anzahl_termine
     FROM saisons s
     ORDER BY s.sortierung DESC, s.start_jahr DESC, s.label DESC"
)->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Saisons verwalten";
require_once __DIR__ . '/../../../templates/header.php';
require_once __DIR__ . '/../../../templates/navigation.php';
?>

<main>
    <div class="action-bar">
        <a href="../dashboard.php" class="btn btn-secondary">&larr; Zurück zum Dashboard</a>
        <a href="erstellen.php" class="btn btn-primary">+ Neue Saison anlegen</a>
    </div>

    <h2>Saisons verwalten</h2>
    <p style="margin-bottom: 25px; color: #666;">
        Saisons ordnest du den Gegnern und den Ligaspiel-Terminen zu. Die als
        <strong>aktuell</strong> markierte Saison ist in den Formularen vorausgewählt.
    </p>

    <?php if ($flash_error): ?>
        <div class="alert-error"><?= htmlspecialchars($flash_error) ?></div>
    <?php endif; ?>
    <?php if ($flash_success): ?>
        <div style="color: #155724; background: #d4edda; border: 1px solid #c3e6cb; padding: 12px; border-radius: 4px; margin-bottom: 15px;">
            <?= htmlspecialchars($flash_success) ?>
        </div>
    <?php endif; ?>

    <div class="content-tile">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Saison</th>
                    <th>Startjahr</th>
                    <th>Aktuell</th>
                    <th>Gegner</th>
                    <th>Ligaspiele</th>
                    <th>Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($saisons): ?>
                    <?php foreach ($saisons as $s): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($s['label']) ?></strong></td>
                            <td><?= htmlspecialchars($s['start_jahr']) ?></td>
                            <td style="text-align: center;">
                                <?php if ($s['ist_aktuell']): ?>
                                    <span style="color: #27ae60; font-weight: bold;"><i class="fas fa-check-circle"></i> aktuell</span>
                                <?php else: ?>
                                    <a href="aktuell_setzen.php?id=<?= (int) $s['id'] ?>&<?= csrf_query() ?>" class="action-link"
                                        title="Als aktuelle Saison markieren">als aktuell setzen</a>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center;"><?= (int) $s['anzahl_gegner'] ?></td>
                            <td style="text-align: center;"><?= (int) $s['anzahl_termine'] ?></td>
                            <td style="width: 110px;">
                                <a href="bearbeiten.php?id=<?= (int) $s['id'] ?>" class="action-link" title="Bearbeiten"><i class="fas fa-edit"></i></a>
                                <a href="loeschen.php?id=<?= (int) $s['id'] ?>&<?= csrf_query() ?>" class="delete-link" title="Löschen"
                                    onclick="return confirm(<?= htmlspecialchars(json_encode('Saison "' . $s['label'] . '" wirklich löschen? Die Zuordnung zu Gegnern und Terminen geht dabei verloren.', JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>);"><i class="fas fa-trash"></i></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="6" style="text-align: center;">Noch keine Saisons angelegt.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</main>

<?php require_once __DIR__ . '/../../../templates/footer.php'; ?>
