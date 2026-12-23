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

// 2. DATENBANK EINBINDEN
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../saison_helper.php';

$error = '';
$success = '';

$saisons = getSaisons($pdo);
$aktuelle_saison_id = getAktuelleSaisonId($pdo);

$pageTitle = "Gegner hinzufügen";

// 3. LAYOUT EINBINDEN
require_once __DIR__ . '/../../../templates/header.php';
require_once __DIR__ . '/../../../templates/navigation.php';

?>

<main>
    <h2>Neuen Gegner anlegen</h2>

    <div style="margin-bottom: 20px;">
        <a href="uebersicht.php" class="btn btn-secondary">&larr; Zurück zur Übersicht</a>
    </div>

    <form action="speichern.php" method="POST" style="max-width: 600px;">
        <?= csrf_field() ?>
        <div class="form-group">
            <label>Vereinsname:</label>
            <input type="text" name="name" class="form-control" required placeholder="z.B. Alle Neune e.V.">
        </div>

        <div class="form-group">
            <label>Spielt mit uns in Saison:</label>
            <?php if ($saisons): ?>
                <div style="display: flex; flex-wrap: wrap; gap: 15px; margin-top: 5px;">
                    <?php foreach ($saisons as $s): ?>
                        <label style="font-weight: normal;">
                            <input type="checkbox" name="saison_ids[]" value="<?= (int) $s['id'] ?>"
                                <?= ((int) $s['id'] === (int) $aktuelle_saison_id) ? 'checked' : '' ?>>
                            <?= htmlspecialchars($s['label']) ?><?= $s['ist_aktuell'] ? ' (aktuell)' : '' ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <small style="color: #666;">Noch keine Saisons angelegt &ndash;
                    <a href="../saisons/uebersicht.php">jetzt anlegen</a>.</small>
            <?php endif; ?>
        </div>

        <div style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:15px; margin-bottom: 15px;">
            <div class="form-group" style="margin-bottom: 0;">
                <label>Spieltag (gegen uns):</label>
                <select name="wochentag" class="form-control">
                    <option value="">--</option>
                    <?php foreach (['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'] as $tag): ?>
                        <option value="<?= $tag ?>"><?= $tag ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label>Standard-Spielzeit (Heimspiel des Gegners):</label>
                <input type="time" name="spielzeit" class="form-control">
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label>Zu spielende Bahnen:</label>
                <input type="text" name="bahnen" class="form-control" placeholder="z.B. 1-4">
            </div>
        </div>

        <div style="display:grid; grid-template-columns: 2fr 1fr 2fr; gap:15px;">
            <div class="form-group">
                <label>Straße:</label>
                <input type="text" name="strasse" class="form-control">
            </div>
            <div class="form-group">
                <label>PLZ:</label>
                <input type="text" name="plz" class="form-control">
            </div>
            <div class="form-group">
                <label>Ort:</label>
                <input type="text" name="ort" class="form-control">
            </div>
        </div>

        <button type="submit" class="btn btn-primary">Gegner speichern</button>
    </form>
</main>

<?php require_once __DIR__ . '/../../../templates/footer.php'; ?>