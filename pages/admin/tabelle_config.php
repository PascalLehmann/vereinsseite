<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli-server' ? '1' : '0');

// 1. ZUGRIFFSPRÜFUNG
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}
$perms = $_SESSION['permissions'] ?? [];
if (empty($perms['admin'])) {
    die("Zugriff verweigert: Du hast keine Administrator-Rechte.");
}

require_once __DIR__ . '/../../db.php';

// Tabelle für Systemeinstellungen erstellen, falls sie noch nicht existiert
$pdo->exec("CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(50) PRIMARY KEY,
    setting_value VARCHAR(255)
)");

require_once __DIR__ . '/../../sportwinner_helper.php'; // fetchSportwinnerAPI

$success = '';
$error = '';

// Speichern der Liga
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_tabelle'])) {
    csrf_verify();
    $saison_id = $_POST['saison_id'] ?? '';
    $liga_id = $_POST['liga_id'] ?? '';
    $liveview_active = $_POST['liveview_active'] ?? '1';

    if (!empty($saison_id) && !empty($liga_id)) {
        $stmt = $pdo->prepare("REPLACE INTO system_settings (setting_key, setting_value) VALUES ('sportwinner_saison_id', ?), ('sportwinner_liga_id', ?), ('liveview_active', ?)");
        $stmt->execute([$saison_id, $liga_id, $liveview_active]);
        $success = "Einstellungen erfolgreich gespeichert!";
    } else {
        $error = "Bitte wähle Saison und Liga aus.";
    }
}

// Aktuelle Werte aus der Datenbank laden
$stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('sportwinner_saison_id', 'sportwinner_liga_id', 'liveview_active')");
$settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$saved_saison_id = $settings['sportwinner_saison_id'] ?? '';
$saved_liga_id = $settings['sportwinner_liga_id'] ?? '';
$saved_liveview_active = $settings['liveview_active'] ?? '1';

// Für das Formular: Wenn eine Saison gewechselt wird, diese nehmen, sonst die gespeicherte
$current_saison_id = $_GET['saison_id'] ?? $_POST['saison_id'] ?? $saved_saison_id;

$saisons = fetchSportwinnerAPI(['command' => 'GetSaisonArray']);
if (!$current_saison_id && !empty($saisons)) {
    $current_saison_id = $saisons[0][0]; // Automatisch die aktuellste Saison auswählen
}

$ligen = [];
if ($current_saison_id) {
    $ligen = fetchSportwinnerAPI([
        'command' => 'GetLigaArray',
        'id_saison' => $current_saison_id,
        'id_bezirk' => 0,
        'art' => 1, // 1 = NBKV-Ligen
        'favorit' => ''
    ]);
}

$pageTitle = "System-Einstellungen";
require_once __DIR__ . '/../../templates/header.php';
require_once __DIR__ . '/../../templates/navigation.php';
?>

<main class="content">
    <h2>System- & Tabellen-Einstellungen</h2>
    <div class="action-bar"><a href="dashboard.php" class="btn btn-secondary">&larr; Zurück zum Dashboard</a></div>

    <div class="content-tile" style="max-width: 800px;">
        <?php if ($success): ?>
            <div
                style="color: #155724; background: #d4edda; padding: 15px; border-radius: 4px; margin-bottom: 15px; font-weight: bold;">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert-error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST">
        <?= csrf_field() ?>
            <h3 style="margin-bottom: 15px; color: var(--sidebar-color); border-bottom: 2px solid #eee; padding-bottom: 10px;">Sportwinner Tabelle</h3>
            <p style="margin-bottom: 20px;">Wähle hier die Liga aus, die auf der Webseite angezeigt werden soll.</p>

            <div style="display: flex; gap: 15px; margin-bottom: 15px;">
                <div class="form-group" style="flex: 1;">
                    <label>Saison:</label>
                    <select name="saison_id" class="form-control"
                        onchange="window.location.href='?saison_id='+this.value" required>
                        <?php foreach ($saisons as $s): ?>
                            <option value="<?= htmlspecialchars($s[0]) ?>" <?= $current_saison_id == $s[0] ? 'selected' : '' ?>
                                >Saison
                                <?= htmlspecialchars($s[1]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="flex: 2;">
                    <label>Liga:</label>
                    <select name="liga_id" class="form-control" required>
                        <option value="">-- Bitte wählen --</option>
                        <?php foreach ($ligen as $liga): ?>
                            <option value="<?= htmlspecialchars($liga[0]) ?>" <?= ($_POST['liga_id'] ?? $saved_liga_id) == $liga[0] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($liga[2]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <h3 style="margin-top: 30px; margin-bottom: 15px; color: var(--sidebar-color); border-bottom: 2px solid #eee; padding-bottom: 10px;">Modul-Steuerung</h3>
            <p style="margin-bottom: 20px;">Hier kannst du globale Funktionen der Webseite aktivieren oder deaktivieren.</p>
            
            <div class="form-group" style="margin-bottom: 25px;">
                <label>Liveview Status:</label>
                <select name="liveview_active" class="form-control">
                    <option value="1" <?= $saved_liveview_active == '1' ? 'selected' : '' ?>>🟢 Aktiviert (Normale Funktion an Spieltagen)</option>
                    <option value="0" <?= $saved_liveview_active == '0' ? 'selected' : '' ?>>🔴 Deaktiviert (Wird überall ausgeblendet)</option>
                </select>
            </div>

            <button type="submit" name="save_tabelle" class="btn btn-primary"
                style="width: 100%; padding: 12px; font-size: 1.1rem;"><i class="fa-solid fa-save"></i> Einstellungen speichern</button>
        </form>
    </div>
</main>

<?php require_once __DIR__ . '/../../templates/footer.php'; ?>