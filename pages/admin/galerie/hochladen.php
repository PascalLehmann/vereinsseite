<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli-server' ? '1' : '0');

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: ../login.php");
    exit;
}

$perms = $_SESSION['permissions'] ?? [];
$canGalerieUpload = !empty($perms['galerie_upload']);
if (!$canGalerieUpload) {
    die("Zugriff verweigert. Du benötigst das Recht, Bilder hochzuladen.");
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../image_helper.php';
require_once __DIR__ . '/../../../bild_helper.php';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (isset($_FILES['bilder']) && $_FILES['bilder']['error'][0] !== UPLOAD_ERR_NO_FILE) {
        $upload_dir = __DIR__ . '/../../../uploads/galerie/';
        if (!is_dir($upload_dir))
            mkdir($upload_dir, 0755, true);
        $kategorie_id = !empty($_POST['kategorie_id']) ? (int) $_POST['kategorie_id'] : null;

        $erlaubte_formate = ['image/jpeg', 'image/png', 'image/webp'];
        $max_size = 5 * 1024 * 1024;
        $stmtBild = $pdo->prepare("INSERT INTO galerie_bilder (bild_pfad, kategorie_id) VALUES (?, ?)");

        $count = count($_FILES['bilder']['name']);
        for ($i = 0; $i < $count; $i++) {
            $tmp_name = $_FILES['bilder']['tmp_name'][$i];
            $error_code = $_FILES['bilder']['error'][$i];
            $size = $_FILES['bilder']['size'][$i];

            if ($error_code === UPLOAD_ERR_OK) {
                if ($size <= $max_size) {
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime_type = $finfo->file($tmp_name);

                    if (in_array($mime_type, $erlaubte_formate)) {
                        $basisname = uniqid() . '_' . bin2hex(random_bytes(4));

                        // Bevorzugt als WebP speichern (verkleinert + komprimiert),
                        // bei Fehler das Originalformat behalten.
                        $webpName = resizeCompressToWebp($tmp_name, $upload_dir . $basisname, 1920, 82);
                        if ($webpName !== null) {
                            $gespeichert = $webpName;
                        } else {
                            // Endung ausschliesslich aus dem per finfo geprueften MIME-Typ ableiten –
                            // ein vom Client gelieferter Name ("x.php") darf nie im Dateinamen landen.
                            $dateiendung = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime_type];
                            $neuer_dateiname = $basisname . '.' . $dateiendung;
                            $gespeichert = move_uploaded_file($tmp_name, $upload_dir . $neuer_dateiname)
                                ? $neuer_dateiname
                                : null;
                        }

                        if ($gespeichert !== null) {
                            // Thumbnail fuer die Kachelansichten (Galerie laedt sonst das
                            // volle Bild nur um es auf 150px zu skalieren).
                            createThumbWebp(
                                $upload_dir . $gespeichert,
                                $upload_dir . $basisname . '_thumb.webp',
                                GALERIE_THUMB_WIDTH
                            );
                            $stmtBild->execute(['/uploads/galerie/' . $gespeichert, $kategorie_id]);
                        }
                    }
                }
            }
        }
        header("Location: uebersicht.php");
        exit;
    } else {
        $error = "Bitte wähle mindestens ein Bild aus.";
    }
}

$kategorien = $pdo->query("SELECT id, name FROM galerie_kategorien WHERE is_deleted = 0 ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../../../templates/header.php';
require_once __DIR__ . '/../../../templates/navigation.php';
?>
<main>
    <div class="action-bar"><a href="uebersicht.php" class="btn btn-secondary">&larr; Zurück zur Übersicht</a></div>
    <h2>Bilder zur Galerie hinzufügen</h2>

    <div class="content-tile" style="max-width: 600px;">
        <?php if ($error): ?>
            <p class="alert-error">
                <?= htmlspecialchars($error) ?>
            </p>
        <?php endif; ?>
        <form action="hochladen.php" method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
            <div class="form-group">
                <label>Kategorie auswählen:</label>
                <select name="kategorie_id" class="form-control" required>
                    <option value="">-- Bitte wählen --</option>
                    <?php foreach ($kategorien as $k): ?>
                        <option value="<?= $k['id'] ?>"><?= htmlspecialchars($k['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="file-upload-box">
                <label>Bilder auswählen (Mehrfachauswahl möglich):</label>
                <input type="file" id="bilder" name="bilder[]" multiple accept=".jpg, .jpeg, .png, .webp"
                    class="form-control" style="border: none; padding: 0;" required>
                <small style="color: #666; display: block; margin-top: 5px;">Erlaubt: JPG, PNG, WEBP. Max. 5MB pro
                    Bild.</small>
                <div id="image_preview_container" style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 15px;">
                </div>
            </div>
            <button type="submit" class="btn btn-primary" style="width: 100%; font-size: 1.1rem; padding: 10px;">Jetzt
                hochladen</button>
        </form>
    </div>

    <script>
        let selectedFiles = [];

        document.getElementById('bilder').addEventListener('change', function (event) {
            selectedFiles = Array.from(event.target.files);
            updatePreviewAndInput();
        });

        function updatePreviewAndInput() {
            const previewContainer = document.getElementById('image_preview_container');
            previewContainer.innerHTML = '';

            const dt = new DataTransfer();

            selectedFiles.forEach((file, index) => {
                dt.items.add(file);

                if (file.type.startsWith('image/')) {
                    const reader = new FileReader();
                    reader.onload = function (e) {
                        const wrapper = document.createElement('div');
                        wrapper.style.position = 'relative';
                        wrapper.style.display = 'inline-block';

                        const img = document.createElement('img');
                        img.src = e.target.result;
                        img.style.maxWidth = '100px';
                        img.style.maxHeight = '100px';
                        img.style.objectFit = 'cover';
                        img.style.borderRadius = '5px';
                        img.style.border = '1px solid #ccc';
                        img.style.boxShadow = '0 2px 4px rgba(0,0,0,0.1)';

                        const removeBtn = document.createElement('button');
                        removeBtn.innerHTML = '&times;';
                        removeBtn.style.position = 'absolute';
                        removeBtn.style.top = '-8px';
                        removeBtn.style.right = '-8px';
                        removeBtn.style.background = '#e74c3c';
                        removeBtn.style.color = 'white';
                        removeBtn.style.border = 'none';
                        removeBtn.style.borderRadius = '50%';
                        removeBtn.style.width = '24px';
                        removeBtn.style.height = '24px';
                        removeBtn.style.cursor = 'pointer';
                        removeBtn.style.fontWeight = 'bold';
                        removeBtn.style.display = 'flex';
                        removeBtn.style.alignItems = 'center';
                        removeBtn.style.justifyContent = 'center';
                        removeBtn.style.boxShadow = '0 2px 4px rgba(0,0,0,0.2)';

                        removeBtn.onclick = function (ev) {
                            ev.preventDefault();
                            selectedFiles.splice(index, 1);
                            updatePreviewAndInput();
                        };

                        wrapper.appendChild(img);
                        wrapper.appendChild(removeBtn);
                        previewContainer.appendChild(wrapper);
                    }
                    reader.readAsDataURL(file);
                }
            });

            document.getElementById('bilder').files = dt.files;
        }
    </script>
</main>
<?php require_once __DIR__ . '/../../../templates/footer.php'; ?>