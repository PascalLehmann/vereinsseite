<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli-server' ? '1' : '0');

// 1. ZUGRIFFSPRÜFUNG (RBAC - Wie ein #ifdef)
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: ../login.php");
    exit;
}

$roles = $_SESSION['roles'] ?? [];
if (!in_array('admin', $roles) && !in_array('autor', $roles)) {
    die("Zugriff verweigert: Du hast nicht die nötigen Rechte für diese Seite.");
}
$pageTitle = "Gegner Verwaltung";
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../saison_helper.php';

$saisons = getSaisons($pdo);
$aktuelle_saison_id = getAktuelleSaisonId($pdo);

// Filter: ?saison=alle | <id> ; Default = aktuelle Saison (falls vorhanden)
$filter_saison = $_GET['saison'] ?? (string) ($aktuelle_saison_id ?? 'alle');

$where = '';
$params = [];
if ($filter_saison !== 'alle' && ctype_digit((string) $filter_saison)) {
    $where = "WHERE EXISTS (SELECT 1 FROM gegner_saison gsf WHERE gsf.gegner_id = g.id AND gsf.saison_id = :sid)";
    $params[':sid'] = (int) $filter_saison;
}

require_once __DIR__ . '/../../../templates/header.php';
require_once __DIR__ . '/../../../templates/navigation.php';
?>

<main>
    <h2>Gegner verwalten</h2>

    <div class="action-bar">
        <a href="../dashboard.php" class="btn btn-secondary">&larr; Zurück zum Dashboard</a>
        <a href="erstellen.php" class="btn btn-secondary">+ Neuen Gegner anlegen</a>
    </div>

    <form method="get" style="margin-bottom: 15px;">
        <label for="saison" style="font-weight: bold; margin-right: 8px;">Saison:</label>
        <select id="saison" name="saison" class="form-control" style="width: auto; display: inline-block;"
            onchange="this.form.submit()">
            <option value="alle" <?= $filter_saison === 'alle' ? 'selected' : '' ?>>Alle Saisons</option>
            <?php foreach ($saisons as $s): ?>
                <option value="<?= (int) $s['id'] ?>" <?= (string) $filter_saison === (string) $s['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($s['label']) ?><?= $s['ist_aktuell'] ? ' (aktuell)' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
        <noscript><button type="submit" class="btn btn-secondary btn-sm">Filtern</button></noscript>
    </form>

    <table class="admin-table">
        <thead>
            <tr>
                <th>ID</th>
                <th>Verein</th>
                <th>Saison(s)</th>
                <th>Spieltag</th>
                <th>Std. Spielzeit</th>
                <th>Bahnen</th>
                <th>Aktionen</th>
            </tr>
        </thead>
        <tbody>
            <?php
            try {
                $stmt = $pdo->prepare(
                    "SELECT g.*,
                            (SELECT GROUP_CONCAT(s.label ORDER BY s.sortierung DESC, s.start_jahr DESC SEPARATOR ', ')
                             FROM gegner_saison gs JOIN saisons s ON s.id = gs.saison_id
                             WHERE gs.gegner_id = g.id) AS saison_labels
                     FROM gegner g
                     $where
                     ORDER BY g.name ASC"
                );
                $stmt->execute($params);
                $gegner_liste = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (count($gegner_liste) > 0) {
                    foreach ($gegner_liste as $g) {
                        echo "<tr>";
                        echo "<td>" . htmlspecialchars($g['id']) . "</td>";
                        echo "<td><strong>" . htmlspecialchars($g['name']) . "</strong></td>";
                        echo "<td>" . htmlspecialchars($g['saison_labels'] ?? '');
                        if (empty($g['saison_labels'])) {
                            echo "<span style='color:#c0392b;'>keine</span>";
                        }
                        echo "</td>";
                        echo "<td>" . htmlspecialchars(!empty($g['wochentag']) ? $g['wochentag'] : '-') . "</td>";
                        echo "<td>" . (!empty($g['spielzeit']) ? date('H:i', strtotime($g['spielzeit'])) . ' Uhr' : '-') . "</td>";
                        echo "<td>" . htmlspecialchars($g['bahnen'] ?? '-') . "</td>";
                        echo "<td>";
                        echo "<a href='bearbeiten.php?id=" . $g['id'] . "' class='action-link' title='Bearbeiten'><i class='fas fa-edit'></i></a>";
                        echo "<a href='loeschen.php?id=" . (int) $g['id'] . "&" . csrf_query() . "' class='delete-link' title='Löschen' onclick='return confirm(\"Wirklich löschen?\");'><i class='fas fa-trash'></i></a>";
                        echo "</td>";
                        echo "</tr>";
                    }
                } else {
                    echo "<tr><td colspan='7' style='text-align: center;'>Keine Gegner für diese Auswahl.</td></tr>";
                }
            } catch (PDOException $e) {
                echo "<tr><td colspan='7' class='alert-error'>Datenbank-Fehler: " . dbFehler($e) . "</td></tr>";
            }
            ?>
        </tbody>
    </table>
</main>
<?php
require_once __DIR__ . '/../../../templates/footer.php';
?>
