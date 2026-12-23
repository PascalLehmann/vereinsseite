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
$canEditAll = $isAdmin || !empty($perms['mitglieder_edit']);

if (!$canEditAll) {
    die("Zugriff verweigert: Du benötigst Bearbeitungsrechte für Mitglieder, um Daten zu importieren.");
}

require_once __DIR__ . '/../../../db.php';

$error = '';
$success = '';
$previewData = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $url = trim($_POST['url'] ?? '');

    if (empty($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
        $error = "Bitte gib eine gültige URL ein.";
    } else {
        // Damit Sportwinner uns nicht als "Bot" blockiert, geben wir uns als normaler Firefox/Chrome Browser aus
        $options = [
            'http' => [
                'method' => "GET",
                'header' => "Accept-language: de\r\n" .
                    "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/110.0.0.0 Safari/537.36\r\n"
            ]
        ];
        $context = stream_context_create($options);

        // Webseite im Hintergrund herunterladen
        $html = @file_get_contents($url, false, $context);

        if ($html === false) {
            $error = "Die URL konnte nicht abgerufen werden. Bitte prüfe, ob der Link korrekt ist.";
        } else {
            // HTML parsen
            libxml_use_internal_errors(true); // HTML5 Warnungen unterdrücken
            $dom = new DOMDocument();
            $dom->loadHTML($html);
            libxml_clear_errors();
            $xpath = new DOMXPath($dom);

            // Finde alle Zeilen (tr) in allen Tabellen (table)
            $rows = $xpath->query('//table//tr');

            foreach ($rows as $row) {
                $rowData = [];
                $cells = $xpath->query('td | th', $row);
                foreach ($cells as $cell) {
                    $rowData[] = trim($cell->nodeValue);
                }
                // Nur Zeilen behalten, die mindestens 3 Spalten haben (Ignoriert leere Design-Zeilen)
                if (count($rowData) >= 3) {
                    $previewData[] = $rowData;
                }
            }

            if (count($previewData) > 0) {
                $success = "Daten erfolgreich von Sportwinner abgerufen! Bitte prüfe die Vorschau unten.";
            } else {
                $error = "Die Seite wurde abgerufen, aber es konnten keine Tabellendaten gefunden werden.";
            }
        }
    }
}

$pageTitle = "Sportwinner Import";
require_once __DIR__ . '/../../../templates/header.php';
require_once __DIR__ . '/../../../templates/navigation.php';
?>

<main>
    <h2>Sportwinner Daten-Import (Schritt 1: Vorschau)</h2>
    <div class="action-bar"><a href="uebersicht.php" class="btn btn-secondary">&larr; Zurück zur Übersicht</a></div>

    <div class="content-tile" style="max-width: 800px;">
        <?php if ($error): ?>
            <div class="alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <?php if ($success): ?>
            <div
                style="color: #155724; background: #d4edda; border: 1px solid #c3e6cb; padding: 15px; border-radius: 4px; margin-bottom: 15px; font-weight: bold;">
                <?= htmlspecialchars($success) ?></div><?php endif; ?>

        <form method="POST">
        <?= csrf_field() ?>
            <div class="form-group">
                <label>Sportwinner URL der Schnittliste:</label>
                <input type="url" name="url" class="form-control"
                    placeholder="https://blbk.sportwinner.de/?bereich=schnittliste..." required
                    value="<?= htmlspecialchars($_POST['url'] ?? '') ?>">
            </div>
            <button type="submit" class="btn btn-primary" style="width: 100%; padding: 12px; font-size: 1.1rem;"><i
                    class="fa-solid fa-magnifying-glass"></i> Daten abrufen & Vorschau anzeigen</button>
        </form>
    </div>

    <?php if (!empty($previewData)): ?>
        <div class="content-tile" style="overflow-x: auto;">
            <h3>Gefundene Rohdaten (Vorschau)</h3>
            <p style="margin-bottom: 15px; color: #666;">Prüfe, ob hier die gesuchten Spielernamen und Schnitt-Zahlen
                auftauchen. Wenn ja, können wir in Schritt 2 die automatische Speicherung in deine Datenbank aktivieren!</p>
            <table class="admin-table" style="font-size: 0.9rem;">
                <?php foreach ($previewData as $index => $row): ?>
                    <tr>
                        <td style="color: #999; width: 30px;">#<?= $index ?></td><?php foreach ($row as $cell): ?>
                            <td><?= htmlspecialchars($cell) ?></td><?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../../../templates/footer.php'; ?>