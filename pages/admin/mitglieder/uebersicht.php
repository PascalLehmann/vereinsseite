<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli-server' ? '1' : '0');

// 1. ZUGRIFFSPRÜFUNG
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: ../login.php");
    exit;
}

$perms = $_SESSION['permissions'] ?? [];
$isAdmin = !empty($perms['admin']);
$canCreate = $isAdmin || !empty($perms['mitglieder_create']);
$canEditAll = $isAdmin || !empty($perms['mitglieder_edit']);
$canDelete = $isAdmin || !empty($perms['mitglieder_delete']);
$canBestleistungen = $isAdmin || !empty($perms['mitglieder_bestleistungen']);

if (!$canCreate && !$canEditAll && !$canDelete && !$canBestleistungen && !$isAdmin) {
    die("Zugriff verweigert: Du hast keine Berechtigung für diese Seite.");
}

// 2. DATENBANK & LAYOUT EINBINDEN
require_once __DIR__ . '/../../../db.php';

// Mitglieder nach Status gruppieren
$gruppen = ['aktiv' => [], 'passiv' => [], 'ausgeschieden' => []];
$db_fehler = null;
try {
    $rows = $pdo->query("SELECT * FROM mitglieder ORDER BY nachname ASC, vorname ASC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $m) {
        $st = $m['status'] ?? (($m['ist_aktiv'] ?? 1) ? 'aktiv' : 'passiv');
        if (!isset($gruppen[$st])) {
            $st = 'aktiv';
        }
        $gruppen[$st][] = $m;
    }
} catch (PDOException $e) {
    $db_fehler = dbFehler($e);
}

// Rendert eine Mitglieder-Zeile
function renderMitgliedRow($m, $canEditAll, $canBestleistungen, $canDelete)
{
    $bildPfad = !empty($m['profilbild'])
        ? '/assets/img/mitglieder/' . htmlspecialchars($m['profilbild'])
        : '/assets/img/mitglieder/default-user.png';

    $st = $m['status'] ?? (($m['ist_aktiv'] ?? 1) ? 'aktiv' : 'passiv');
    $badge = [
        'ausgeschieden' => "<span style='color: #7f8c8d; font-weight: bold;'><i class='fa-solid fa-user-xmark'></i> Ausgeschieden</span>",
        'passiv' => "<span style='color: #e74c3c; font-weight: bold;'><i class='fa-solid fa-user-slash'></i> Passiv</span>",
        'aktiv' => "<span style='color: #27ae60; font-weight: bold;'><i class='fa-solid fa-user-check'></i> Aktiv</span>",
    ][$st] ?? '';

    echo "<tr>";
    echo "<td><div class='spieler-avatar' style='width:50px; height:50px; margin:0;'><img src='" . $bildPfad . "' alt='Profil'></div></td>";

    echo "<td><strong>" . htmlspecialchars($m['vorname'] . " " . $m['nachname']) . "</strong>";
    echo "<div style='margin-top: 5px; font-size: 0.85rem; display: flex; gap: 10px; flex-wrap: wrap;'>";
    if ($m['im_vorstand']) {
        echo "<span style='color: #e67e22; font-weight: bold;'><i class='fa-solid fa-star'></i> " . htmlspecialchars($m['vorstands_rolle']) . "</span>";
    }
    if (!empty($m['ist_gruendungsmitglied'])) {
        echo "<span style='color: #2980b9; font-weight: bold;'><i class='fa-solid fa-certificate'></i> Gründer</span>";
    }
    echo $badge;
    echo "</div></td>";

    echo "<td>";
    if ($canEditAll || $canBestleistungen) {
        echo "<a href='bearbeiten.php?id=" . $m['id'] . "' class='action-link' title='Bearbeiten'><i class='fas fa-edit'></i></a>";
    }
    if ($canDelete) {
        echo "<a href='loeschen.php?id=" . (int) $m['id'] . "&" . csrf_query() . "' class='delete-link' title='Löschen' onclick='return confirm(\"Wirklich löschen?\");'><i class='fas fa-trash'></i></a>";
    }
    echo "</td>";
    echo "</tr>";
}

$pageTitle = "Mitglieder verwalten";
require_once __DIR__ . '/../../../templates/header.php';
require_once __DIR__ . '/../../../templates/navigation.php';
?>

<main>
    <h2>Mitglieder verwalten</h2>

    <div class="action-bar">
        <a href="../dashboard.php" class="btn btn-secondary">&larr; Zurück zum Dashboard</a>
        <?php if ($canCreate): ?>
            <a href="erstellen.php" class="btn btn-secondary">+ Neues Mitglied anlegen</a>
        <?php endif; ?>
    </div>

    <?php if ($db_fehler): ?>
        <div class="alert-error">Datenbank-Fehler: <?= htmlspecialchars($db_fehler) ?></div>
    <?php elseif (!array_filter($gruppen)): ?>
        <p class="content-tile" style="text-align: center;">Keine Mitglieder vorhanden.</p>
    <?php else: ?>
        <?php
        $abschnitte = [
            'aktiv' => ['Aktive Spieler', '#27ae60', '1'],
            'passiv' => ['Passive Spieler', '#e74c3c', '1'],
            'ausgeschieden' => ['Ausgeschiedene Mitglieder', '#7f8c8d', '0.65'],
        ];
        foreach ($abschnitte as $key => [$titel, $farbe, $opacity]):
            if (!$gruppen[$key]) {
                continue;
            }
            ?>
            <h3 style="margin-top: 30px; color: <?= $farbe ?>; border-bottom: 2px solid <?= $farbe ?>; padding-bottom: 5px;">
                <?= htmlspecialchars($titel) ?> (<?= count($gruppen[$key]) ?>)
            </h3>
            <table class="admin-table" style="opacity: <?= $opacity ?>;">
                <thead>
                    <tr>
                        <th style="width: 80px;">Bild</th>
                        <th>Name &amp; Status</th>
                        <th style="width: 120px;">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($gruppen[$key] as $m) {
                        renderMitgliedRow($m, $canEditAll, $canBestleistungen, $canDelete);
                    } ?>
                </tbody>
            </table>
        <?php endforeach; ?>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../../../templates/footer.php'; ?>
