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
$canNewsCreate = !empty($perms['news_create']);
if (!$canNewsCreate) {
    die("Zugriff verweigert. Du benötigst das Recht, News zu erstellen.");
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../sportwinner_helper.php'; // fetchSportwinnerAPI

// --- PROXY FÜR AJAX LIGEN-ABRUF (nur für berechtigte, eingeloggte Nutzer; muss vor jeder HTML-Ausgabe stehen) ---
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_ligen') {
    $saison_id = (string) ($_GET['saison_id'] ?? '');
    header('Content-Type: application/json');
    echo json_encode(fetchSportwinnerAPI(['command' => 'GetLigaArray', 'id_saison' => $saison_id, 'id_bezirk' => 0, 'art' => 1, 'favorit' => '']));
    exit;
}

// 2. BILD-HELFER EINBINDEN (db.php ist oben bereits geladen)
require_once __DIR__ . '/../image_helper.php';

$error = '';
$success = '';

// 3. FORMULAR WURDE ABGESCHICKT (POST-Request)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $titel = trim($_POST['titel'] ?? '');
    $inhalt = trim($_POST['inhalt'] ?? '');
    $autor_id = $_SESSION['user_id']; // Wer ist gerade eingeloggt?

    $is_spielbericht = isset($_POST['is_spielbericht']) ? 1 : 0;
    $sw_saison_id = $_POST['sw_saison_id'] ?? null;
    $sw_liga_id = $_POST['sw_liga_id'] ?? null;
    $sw_spieltag = !empty($_POST['sw_spieltag']) ? (int) $_POST['sw_spieltag'] : null;

    if (empty($titel) || empty($inhalt)) {
        $error = "Titel und Inhalt dürfen nicht leer sein.";
    } else {
        try {
            // ATOMARE TRANSAKTION STARTEN (Alles oder nichts!)
            $pdo->beginTransaction();

            // A) Die News in die Haupttabelle einfügen
            $sqlNews = "INSERT INTO news (titel, inhalt, autor_id, is_spielbericht, sw_saison_id, sw_liga_id, sw_spieltag) 
                        VALUES (:titel, :inhalt, :autor_id, :is_spielbericht, :sw_saison_id, :sw_liga_id, :sw_spieltag)";
            $stmtNews = $pdo->prepare($sqlNews);
            $stmtNews->execute([
                ':titel' => $titel,
                ':inhalt' => $inhalt,
                ':autor_id' => $autor_id,
                ':is_spielbericht' => $is_spielbericht,
                ':sw_saison_id' => $sw_saison_id,
                ':sw_liga_id' => $sw_liga_id,
                ':sw_spieltag' => $sw_spieltag
            ]);

            // Den "Pointer" (die ID) des neu erstellten Eintrags holen
            $news_id = $pdo->lastInsertId();

            // B) Die Bilder verarbeiten, falls welche ausgewählt wurden
            if (isset($_FILES['bilder']) && $_FILES['bilder']['error'][0] !== UPLOAD_ERR_NO_FILE) {

                // Wir definieren den absoluten Pfad zum Upload-Ordner (vom aktuellen Skript aus)
                $upload_dir = __DIR__ . '/../../../uploads/news/';

                // Falls der Ordner nicht existiert -> erstellen (mit sicheren 755 Rechten)
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }

                $erlaubte_formate = ['image/jpeg', 'image/png', 'image/webp'];
                $max_size = 5 * 1024 * 1024; // 5 MB Limit pro Bild

                $sqlBild = "INSERT INTO news_bilder (news_id, bild_pfad) VALUES (:news_id, :bild_pfad)";
                $stmtBild = $pdo->prepare($sqlBild);

                // Schleife durch alle hochgeladenen Dateien
                $count = count($_FILES['bilder']['name']);
                for ($i = 0; $i < $count; $i++) {
                    $tmp_name = $_FILES['bilder']['tmp_name'][$i];
                    $error_code = $_FILES['bilder']['error'][$i];
                    $size = $_FILES['bilder']['size'][$i];

                    if ($error_code === UPLOAD_ERR_OK) {
                        // 1. Check: Dateigröße
                        if ($size > $max_size) {
                            throw new Exception("Eine Datei ist größer als 5MB.");
                        }

                        // 2. Check: Echter Datei-Typ (nicht nur die Endung raten!)
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mime_type = $finfo->file($tmp_name);

                        if (!in_array($mime_type, $erlaubte_formate)) {
                            throw new Exception("Falsches Dateiformat. Nur JPG, PNG und WEBP sind erlaubt.");
                        }

                        // 3. Dateiendung prüfen & sicheren Namen generieren
                        $dateiendung = strtolower(pathinfo($_FILES['bilder']['name'][$i], PATHINFO_EXTENSION));
                        $erlaubte_endungen = ['jpg', 'jpeg', 'png', 'webp'];
                        if (!in_array($dateiendung, $erlaubte_endungen)) {
                            throw new Exception("Die Dateiendung ist nicht erlaubt.");
                        }

                        $basisname = uniqid() . '_' . bin2hex(random_bytes(4));

                        // 4. Bevorzugt als WebP speichern, sonst Originalformat
                        $webpName = resizeCompressToWebp($tmp_name, $upload_dir . $basisname, 1920, 82);
                        if ($webpName !== null) {
                            $ziel_pfad_db = '/uploads/news/' . $webpName;
                        } else {
                            $neuer_dateiname = $basisname . '.' . $dateiendung;
                            $ziel_pfad_absolut = $upload_dir . $neuer_dateiname;
                            $ziel_pfad_db = '/uploads/news/' . $neuer_dateiname;
                            if (!resizeAndCompressImage($tmp_name, $ziel_pfad_absolut, 1920, 80) && !move_uploaded_file($tmp_name, $ziel_pfad_absolut)) {
                                throw new Exception("Fehler beim Speichern der Datei auf dem Server.");
                            }
                        }
                        $stmtBild->execute([
                            ':news_id' => $news_id,
                            ':bild_pfad' => $ziel_pfad_db
                        ]);
                    }
                }
            }

            // WENN ALLES GUT GING: Transaktion bestätigen!
            $pdo->commit();
            header("Location: uebersicht.php?success=1");
            exit;

        } catch (Exception $e) {
            // FEHLER! Wir brechen alles ab und löschen die angelegte News wieder!
            $pdo->rollBack();
            $error = $e->getMessage();
        }
    }
}

// 4. LAYOUT EINBINDEN
$useEditor = true;
require_once __DIR__ . '/../../../templates/header.php';
require_once __DIR__ . '/../../../templates/navigation.php';
?>

<main>
    <h2>Neue News erstellen</h2>

    <div style="margin-bottom: 20px;">
        <a href="uebersicht.php" class="btn btn-secondary">&larr; Zurück zur Übersicht</a>
    </div>

    <?php if ($error): ?>
        <p class="alert-error"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>

    <form action="erstellen.php" method="POST" enctype="multipart/form-data" style="max-width: 600px;">
        <?= csrf_field() ?>

        <div class="form-group">
            <label for="titel">Titel:</label>
            <input type="text" id="titel" name="titel" class="form-control" required>
        </div>

        <div class="form-group">
            <label for="inhalt">Text:</label>
            <textarea id="inhalt" name="inhalt" rows="8" class="form-control"></textarea>
        </div>

        <!-- NEU: SPORTWINNER SPIELTAG KOPPLUNG -->
        <div class="form-group">
            <label class="spielbericht-toggle-label">
                <input type="checkbox" id="is_spielbericht" name="is_spielbericht" value="1"
                    onchange="toggleSpielberichtFields()" style="width: 20px; height: 20px;">
                News ist ein Spielbericht (Ergebnisse von Sportwinner laden)
            </label>
        </div>

        <div id="spielbericht_fields" class="spielbericht-fields-box" style="display: none;">
            <div class="form-group">
                <label for="sw_saison_id">Saison:</label>
                <select id="sw_saison_id" name="sw_saison_id" class="form-control" onchange="loadLigen()">
                    <?php
                    $saisons = fetchSportwinnerAPI(['command' => 'GetSaisonArray']);
                    if (is_array($saisons)) {
                        $first = true;
                        foreach ($saisons as $s) {
                            echo '<option value="' . htmlspecialchars($s[0]) . '" ' . ($first ? 'selected' : '') . '>Saison ' . htmlspecialchars($s[1]) . '</option>';
                            $first = false;
                        }
                    }
                    ?>
                </select>
            </div>
            <div class="form-group">
                <label for="sw_liga_id">Liga:</label>
                <select id="sw_liga_id" name="sw_liga_id" class="form-control">
                    <option value="">-- Zuerst Saison wählen --</option>
                </select>
            </div>
            <div class="form-group">
                <label for="sw_spieltag">Spieltag (Nummer):</label>
                <input type="number" id="sw_spieltag" name="sw_spieltag" class="form-control" min="1" max="50"
                    placeholder="z.B. 4">
            </div>
        </div>

        <div class="file-upload-box">
            <label for="bilder">Bilder hinzufügen (Optional):</label>
            <input type="file" id="bilder" name="bilder[]" multiple accept=".jpg, .jpeg, .png, .webp"
                class="form-control" style="border: none; padding: 0;">
            <small style="color: #666; display: block; margin-top: 5px;">Erlaubt: JPG, PNG, WEBP. Max. 5MB pro
                Bild.</small>
            <div id="image_preview_container" style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 15px;">
            </div>
        </div>

        <button type="submit" class="btn btn-primary">News Speichern</button>
    </form>

    <script>
        CKEDITOR.replace('inhalt', {
            height: 300,
            language: 'de',
            versionCheck: false,
            on: {
                instanceReady: function (evt) {
                    if (document.body.classList.contains('dark-mode')) {
                        evt.editor.document.getBody().setStyle('background-color', '#252525');
                        evt.editor.document.getBody().setStyle('color', '#e0e0e0');
                    }
                }
            }
        });

        // NEU: JavaScript für die Sportwinner-Felder
        function toggleSpielberichtFields() {
            var cb = document.getElementById('is_spielbericht');
            var fields = document.getElementById('spielbericht_fields');
            fields.style.display = cb.checked ? 'block' : 'none';
        }

        function loadLigen() {
            var saisonId = document.getElementById('sw_saison_id').value;
            var ligaSelect = document.getElementById('sw_liga_id');
            ligaSelect.innerHTML = '<option value="">Lade Ligen...</option>';

            if (!saisonId) {
                ligaSelect.innerHTML = '<option value="">-- Zuerst Saison wählen --</option>';
                return;
            }

            fetch('erstellen.php?ajax=get_ligen&saison_id=' + saisonId)
                .then(response => response.json())
                .then(data => {
                    ligaSelect.innerHTML = '<option value="">-- Liga wählen --</option>';
                    if (Array.isArray(data)) {
                        data.forEach(function (liga) {
                            var opt = document.createElement('option');
                            opt.value = liga[0];
                            opt.textContent = liga[2]; // Index 2 ist der Liga-Name
                            ligaSelect.appendChild(opt);
                        });
                    }
                })
                .catch(err => {
                    ligaSelect.innerHTML = '<option value="">Fehler beim Laden</option>';
                });
        }

        // Beim Laden der Seite direkt die Ligen der vorausgewählten Saison abrufen
        document.addEventListener('DOMContentLoaded', function () {
            if (document.getElementById('sw_saison_id').value !== "") {
                loadLigen();
            }
        });

        // Bildvorschau für Uploads
        let selectedFiles = [];

        document.getElementById('bilder').addEventListener('change', function (event) {
            // Bei neuer Auswahl die Dateien in unser Array übernehmen
            selectedFiles = Array.from(event.target.files);
            updatePreviewAndInput();
        });

        function updatePreviewAndInput() {
            const previewContainer = document.getElementById('image_preview_container');
            previewContainer.innerHTML = ''; // Leeren, falls schon Bilder ausgewählt wurden

            // DataTransfer Objekt um die Input-Files zu manipulieren
            const dt = new DataTransfer();

            selectedFiles.forEach((file, index) => {
                dt.items.add(file); // Datei zum echten Formular-Upload hinzufügen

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
                        removeBtn.innerHTML = '&times;'; // X-Symbol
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
                            ev.preventDefault(); // Verhindert Formular-Submit
                            selectedFiles.splice(index, 1); // Bild aus Array entfernen
                            updatePreviewAndInput(); // Vorschau und Input neu laden
                        };

                        wrapper.appendChild(img);
                        wrapper.appendChild(removeBtn);
                        previewContainer.appendChild(wrapper);
                    }
                    reader.readAsDataURL(file);
                }
            });

            // Das Input-Feld mit der bereinigten Liste aktualisieren
            document.getElementById('bilder').files = dt.files;
        }
    </script>
</main>

<?php require_once __DIR__ . '/../../../templates/footer.php'; ?>