<?php
session_start();
if (empty($_SESSION['permissions']['admin'])) {
    die("Zugriff verweigert: Nur für Admins.");
}

require_once __DIR__ . '/../../../db.php';

$error = '';
$label = '';
$start_jahr = (int) date('Y');
$ist_aktuell = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $label = trim($_POST['label'] ?? '');
    $start_jahr = (int) ($_POST['start_jahr'] ?? 0);
    $ist_aktuell = !empty($_POST['ist_aktuell']);

    if ($label === '' || $start_jahr < 2000 || $start_jahr > 2100) {
        $error = "Bitte gib eine Bezeichnung (z.B. 27/28) und ein gültiges Startjahr an.";
    } else {
        try {
            $pdo->beginTransaction();
            if ($ist_aktuell) {
                $pdo->exec("UPDATE saisons SET ist_aktuell = 0");
            }
            $stmt = $pdo->prepare(
                "INSERT INTO saisons (label, start_jahr, ist_aktuell, sortierung) VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([$label, $start_jahr, $ist_aktuell ? 1 : 0, $start_jahr]);
            $pdo->commit();
            $_SESSION['flash_success'] = "Saison \"$label\" wurde angelegt.";
            header("Location: uebersicht.php");
            exit;
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = (str_contains($e->getMessage(), 'uq_saisons_label'))
                ? "Eine Saison mit dieser Bezeichnung existiert bereits."
                : "Fehler beim Speichern: " . dbFehler($e);
        }
    }
}

$pageTitle = "Neue Saison";
require_once __DIR__ . '/../../../templates/header.php';
require_once __DIR__ . '/../../../templates/navigation.php';
?>

<main>
    <div class="action-bar"><a href="uebersicht.php" class="btn btn-secondary">&larr; Zurück</a></div>
    <h2>Neue Saison anlegen</h2>

    <?php if ($error): ?>
        <div class="alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="content-tile" style="max-width: 500px;">
        <form method="post">
        <?= csrf_field() ?>
            <div class="form-group">
                <label for="label">Bezeichnung *</label>
                <input type="text" id="label" name="label" class="form-control" required
                    value="<?= htmlspecialchars($label) ?>" placeholder="z.B. 27/28">
            </div>
            <div class="form-group">
                <label for="start_jahr">Startjahr *</label>
                <input type="number" id="start_jahr" name="start_jahr" class="form-control" required
                    min="2000" max="2100" value="<?= htmlspecialchars((string) $start_jahr) ?>">
                <small style="color: #666;">Das Jahr, in dem die Saison beginnt (bestimmt die Sortierung).</small>
            </div>
            <div class="form-group">
                <label>
                    <input type="checkbox" name="ist_aktuell" value="1" <?= $ist_aktuell ? 'checked' : '' ?>>
                    Als <strong>aktuelle</strong> Saison markieren (in Formularen vorausgewählt)
                </label>
            </div>
            <button type="submit" class="btn btn-primary">Saison speichern</button>
        </form>
    </div>
</main>

<?php require_once __DIR__ . '/../../../templates/footer.php'; ?>
