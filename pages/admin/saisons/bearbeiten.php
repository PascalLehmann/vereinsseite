<?php
session_start();
if (empty($_SESSION['permissions']['admin'])) {
    die("Zugriff verweigert: Nur für Admins.");
}

require_once __DIR__ . '/../../../db.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    header("Location: uebersicht.php");
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM saisons WHERE id = ?");
$stmt->execute([$id]);
$s = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$s) {
    header("Location: uebersicht.php");
    exit;
}

$error = '';
$label = $s['label'];
$start_jahr = (int) $s['start_jahr'];
$ist_aktuell = (bool) $s['ist_aktuell'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $label = trim($_POST['label'] ?? '');
    $start_jahr = (int) ($_POST['start_jahr'] ?? 0);
    $ist_aktuell = !empty($_POST['ist_aktuell']);

    if ($label === '' || $start_jahr < 2000 || $start_jahr > 2100) {
        $error = "Bitte gib eine Bezeichnung und ein gültiges Startjahr an.";
    } else {
        try {
            $pdo->beginTransaction();
            if ($ist_aktuell) {
                $pdo->exec("UPDATE saisons SET ist_aktuell = 0");
            }
            $upd = $pdo->prepare(
                "UPDATE saisons SET label = ?, start_jahr = ?, ist_aktuell = ?, sortierung = ? WHERE id = ?"
            );
            $upd->execute([$label, $start_jahr, $ist_aktuell ? 1 : 0, $start_jahr, $id]);
            $pdo->commit();
            $_SESSION['flash_success'] = "Saison \"$label\" wurde aktualisiert.";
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

$pageTitle = "Saison bearbeiten";
require_once __DIR__ . '/../../../templates/header.php';
require_once __DIR__ . '/../../../templates/navigation.php';
?>

<main>
    <div class="action-bar"><a href="uebersicht.php" class="btn btn-secondary">&larr; Zurück</a></div>
    <h2>Saison bearbeiten</h2>

    <?php if ($error): ?>
        <div class="alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="content-tile" style="max-width: 500px;">
        <form method="post">
        <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $id ?>">
            <div class="form-group">
                <label for="label">Bezeichnung *</label>
                <input type="text" id="label" name="label" class="form-control" required
                    value="<?= htmlspecialchars($label) ?>" placeholder="z.B. 27/28">
            </div>
            <div class="form-group">
                <label for="start_jahr">Startjahr *</label>
                <input type="number" id="start_jahr" name="start_jahr" class="form-control" required
                    min="2000" max="2100" value="<?= htmlspecialchars((string) $start_jahr) ?>">
            </div>
            <div class="form-group">
                <label>
                    <input type="checkbox" name="ist_aktuell" value="1" <?= $ist_aktuell ? 'checked' : '' ?>>
                    Als <strong>aktuelle</strong> Saison markieren
                </label>
            </div>
            <button type="submit" class="btn btn-primary">Änderungen speichern</button>
        </form>
    </div>
</main>

<?php require_once __DIR__ . '/../../../templates/footer.php'; ?>
