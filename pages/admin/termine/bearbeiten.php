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
$canTermineEdit = !empty($perms['admin']) || !empty($perms['termine_edit']);
if (!$canTermineEdit) {
    die("Zugriff verweigert.");
}

// 2. DATENBANK EINBINDEN
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../saison_helper.php';

$id = (int) ($_GET['id'] ?? 0);
if (!$id) {
    header("Location: uebersicht.php");
    exit;
}

// Termin laden
$stmt = $pdo->prepare("SELECT * FROM termine WHERE id = ?");
$stmt->execute([$id]);
$t = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$t) {
    die("Termin nicht gefunden.");
}

// Daten für Dropdowns: ausgeschiedene Mitglieder ausblenden – aber die im aktuellen
// Kader bereits eingetragenen weiterhin zeigen, damit die Aufstellung nicht verloren geht.
$kader_ids = array_filter(array_map('intval', [
    $t['s1'], $t['s2'], $t['s3'], $t['s4'], $t['s5'], $t['s6'],
    $t['a1'], $t['a2'], $t['a3'], $t['spielfuehrer_id']
]));
$kader_filter = $kader_ids ? ' OR id IN (' . implode(',', $kader_ids) . ')' : '';
$spieler_liste = $pdo->query("SELECT id, vorname, nachname, vorstands_rolle FROM mitglieder WHERE status <> 'ausgeschieden'$kader_filter ORDER BY vorname, nachname")->fetchAll(PDO::FETCH_ASSOC);
$gegner_liste = getGegnerMitSaisons($pdo);
$saisons = getSaisons($pdo);
$aktuelle_saison_id = getAktuelleSaisonId($pdo);
$termin_saison_id = $t['saison_id'] ?: (($t['typ'] === 'spiel') ? $aktuelle_saison_id : null);

// Default Spielführer ermitteln (Sportwart oder Vorsitzender)
$default_spielfuehrer_id = '';
foreach ($spieler_liste as $s) {
    if ($s['vorstands_rolle'] === 'Sportwart') {
        $default_spielfuehrer_id = $s['id'];
        break;
    }
}
if (!$default_spielfuehrer_id) {
    foreach ($spieler_liste as $s) {
        if (in_array($s['vorstands_rolle'], ['1. Vorsitzender', '2. Vorsitzender'])) {
            $default_spielfuehrer_id = $s['id'];
            break;
        }
    }
}

$pageTitle = "Termin bearbeiten";

// 3. LAYOUT EINBINDEN
$useSelect2 = true;
require_once __DIR__ . '/../../../templates/header.php';
require_once __DIR__ . '/../../../templates/navigation.php';
?>

<main>
    <h2>Termin bearbeiten</h2>

    <div class="action-bar">
        <a href="uebersicht.php" class="btn btn-secondary">&larr; Zurück zur Übersicht</a>
    </div>

    <form action="aktualisieren.php" method="POST" class="content-tile" style="max-width: 800px;">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $t['id'] ?>">

        <div class="form-group">
            <label for="typ">Art des Termins:</label>
            <select id="typ" name="typ" class="form-control" style="font-weight: bold; font-size: 1.1rem;">
                <option value="spiel" <?= $t['typ'] === 'spiel' ? 'selected' : '' ?>>Ligaspiel / Pokalspiel</option>
                <option value="veranstaltung" <?= in_array($t['typ'], ['veranstaltung', 'allgemein']) ? 'selected' : '' ?>>Training / Event / Sonstiges</option>
            </select>
        </div>

        <div style="display: flex; gap: 15px;">
            <div class="form-group" style="flex: 1;">
                <label for="termin_datum">Datum *</label>
                <input type="date" id="termin_datum" name="termin_datum" class="form-control"
                    value="<?= htmlspecialchars($t['termin_datum'] ?? '') ?>" required>
            </div>
            <div class="form-group" style="flex: 1;">
                <label for="uhrzeit">Uhrzeit</label>
                <input type="time" id="uhrzeit" name="uhrzeit" class="form-control"
                    value="<?= htmlspecialchars($t['uhrzeit'] ?? '') ?>">
            </div>
        </div>

        <div class="form-group">
            <label for="titel">Titel (z.B. "1. Spieltag" oder "Weihnachtsfeier")</label>
            <input type="text" id="titel" name="titel" class="form-control"
                value="<?= htmlspecialchars($t['titel'] ?? '') ?>">
        </div>

        <div id="bereich-spiel" class="termin-spiel-box">
            <h3 style="margin-top: 0; color: #e67e22;"><i class="fa-solid fa-trophy"></i> Spiel-Details</h3>

            <fieldset style="border: 1px solid #ddd; border-radius: 8px; padding: 12px 15px; margin-bottom: 20px;">
                <legend style="padding: 0 8px; font-weight: bold; color: #27ae60;"><i class="fa-solid fa-flag-checkered"></i> Ergebnis (nach dem Spiel)</legend>
                <p style="font-size: 0.85rem; color: #666; margin: 0 0 10px;">Leer lassen, solange das Spiel noch nicht gespielt wurde.</p>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Mannschaftspunkte – Wir</label>
                        <input type="number" step="0.5" min="0" max="8" name="mp_wir" class="form-control"
                            value="<?= htmlspecialchars($t['mp_wir'] ?? '') ?>">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Mannschaftspunkte – Gegner</label>
                        <input type="number" step="0.5" min="0" max="8" name="mp_gegner" class="form-control"
                            value="<?= htmlspecialchars($t['mp_gegner'] ?? '') ?>">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Gesamtholz – Wir</label>
                        <input type="number" min="0" name="holz_wir" class="form-control"
                            value="<?= htmlspecialchars($t['holz_wir'] ?? '') ?>">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Gesamtholz – Gegner</label>
                        <input type="number" min="0" name="holz_gegner" class="form-control"
                            value="<?= htmlspecialchars($t['holz_gegner'] ?? '') ?>">
                    </div>
                </div>
            </fieldset>

            <div class="form-group" style="margin-bottom: 15px;">
                <label for="sw_spieltag">Spieltag (Nummer) für Liveview & News</label>
                <input type="number" id="sw_spieltag" name="sw_spieltag" class="form-control" min="0" max="50" placeholder="z.B. 17" value="<?= htmlspecialchars($t['sw_spieltag'] ?? '') ?>">
                <small style="color: #666;">Trage hier die Spieltags-Nummer (z.B. 17) ein, um den Liveview an diesem Tag zu aktivieren.</small>
            </div>

            <div class="form-group">
                <label for="saison_id">Saison</label>
                <select id="saison_id" name="saison_id" class="form-control" style="width: 100%;">
                    <option value="">-- Bitte wählen --</option>
                    <?php foreach ($saisons as $s): ?>
                        <option value="<?= (int) $s['id'] ?>" <?= ((int) $s['id'] === (int) $termin_saison_id) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($s['label']) ?><?= $s['ist_aktuell'] ? ' (aktuell)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="gegner_id">Gegner Mannschaft</label>
                <select id="gegner_id" name="gegner_id" class="form-control select2-box" style="width: 100%;">
                    <option value="">-- Bitte wählen --</option>
                    <?php foreach ($gegner_liste as $g): ?>
                        <option value="<?= $g['id'] ?>" data-spielzeit="<?= htmlspecialchars($g['spielzeit'] ?? '') ?>"
                            data-saisons="<?= htmlspecialchars($g['saison_ids']) ?>" <?= $t['gegner_id'] == $g['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($g['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <small id="gegner_saison_hinweis" style="color: #999;"></small>
            </div>

            <div style="display: flex; gap: 15px; align-items: center; margin-bottom: 15px;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label>
                        <input type="checkbox" id="heimspiel_checkbox" name="heimspiel" value="1" <?= $t['heimspiel'] ? 'checked' : '' ?>
                            style="transform: scale(1.5); margin-right: 10px;">
                        <strong>Heimspiel</strong>
                    </label>
                </div>
                <div class="form-group" style="flex: 1; margin-bottom: 0;">
                    <label for="treffpunkt_zeit">Treffpunkt (Uhrzeit)</label>
                    <input type="time" id="treffpunkt_zeit" name="treffpunkt_zeit" class="form-control"
                        value="<?= htmlspecialchars($t['treffpunkt_zeit'] ?? '') ?>">
                </div>
                <div class="form-group" id="treffpunkt_ort_container" style="flex: 1; margin-bottom: 0; display: <?= $t['heimspiel'] ? 'none' : 'block' ?>;">
                    <label for="treffpunkt_ort">Treffpunkt (Ort)</label>
                    <input type="text" id="treffpunkt_ort" name="treffpunkt_ort" class="form-control" placeholder="z.B. Vereinsheim"
                        value="<?= htmlspecialchars($t['treffpunkt_ort'] ?? '') ?>">
                </div>
            </div>

            <hr style="border: 0; border-top: 1px dashed #ccc; margin: 20px 0;">
            <h4 style="margin-bottom: 10px;">Kader (Stammspieler)</h4>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                <?php for ($i = 1; $i <= 6; $i++): ?>
                    <div class="form-group">
                        <label for="s<?= $i ?>">Spieler <?= $i ?></label>
                        <select id="s<?= $i ?>" name="s<?= $i ?>" class="form-control select2-box player-select" style="width: 100%;">
                            <option value="">- Leer -</option>
                            <?php foreach ($spieler_liste as $s): ?>
                                <option value="<?= $s['id'] ?>" <?= $t['s' . $i] == $s['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($s['vorname'] . ' ' . $s['nachname']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endfor; ?>
            </div>

            <h4 style="margin-top: 20px; margin-bottom: 10px;">Ersatzspieler & Spielführer</h4>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                <?php for ($i = 1; $i <= 3; $i++): ?>
                    <div class="form-group">
                        <label for="a<?= $i ?>">Auswechselspieler <?= $i ?></label>
                        <select id="a<?= $i ?>" name="a<?= $i ?>" class="form-control select2-box player-select" style="width: 100%;">
                            <option value="">- Leer -</option>
                            <?php foreach ($spieler_liste as $s): ?>
                                <option value="<?= $s['id'] ?>" <?= $t['a' . $i] == $s['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($s['vorname'] . ' ' . $s['nachname']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endfor; ?>
                <div class="form-group">
                    <label for="spielfuehrer_id" style="color: #e67e22;"><i class="fa-solid fa-star"></i>
                        Spielführer</label>
                    <select id="spielfuehrer_id" name="spielfuehrer_id" class="form-control select2-box"
                        style="width: 100%;">
                        <option value="">- Auswählen -</option>
                        <?php foreach ($spieler_liste as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= ($t['spielfuehrer_id'] ?: $default_spielfuehrer_id) == $s['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($s['vorname'] . ' ' . $s['nachname']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <div id="bereich-veranstaltung" class="termin-event-box" style="display: none;">
            <h3 style="margin-top: 0; color: #3498db;"><i class="fa-solid fa-calendar-alt"></i> Event-Details</h3>

            <div class="form-group">
                <label for="veranstaltungsart">Art (Training, Sitzung, Feier...)</label>
                <input type="text" id="veranstaltungsart" name="veranstaltungsart" class="form-control"
                    value="<?= htmlspecialchars($t['veranstaltungsart'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label for="ort">Ort / Anschrift</label>
                <input type="text" id="ort" name="ort" class="form-control"
                    value="<?= htmlspecialchars($t['ort'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label for="beschreibung">Zusätzliche Infos (optional)</label>
                <textarea id="beschreibung" name="beschreibung" rows="4"
                    class="form-control"><?= htmlspecialchars($t['beschreibung'] ?? '') ?></textarea>
            </div>
        </div>

        <button type="submit" class="btn btn-primary"
            style="margin-top: 25px; width: 100%; font-size: 1.1rem; padding: 12px;">
            Änderungen Speichern
        </button>
    </form>
</main>

<script>
    $(document).ready(function () {
        $('.select2-box').select2({
            placeholder: "Bitte wählen...",
            allowClear: true
        });

        const $typSelect = $('#typ');
        const $bereichSpiel = $('#bereich-spiel');
        const $bereichVeranstaltung = $('#bereich-veranstaltung');
        const $heimspielCheckbox = $('#heimspiel_checkbox');
        const $treffpunktOrtContainer = $('#treffpunkt_ort_container');
        const $gegnerSelect = $('#gegner_id');
        const $saisonSelect = $('#saison_id');
        const $uhrzeitInput = $('#uhrzeit');

        const alleGegnerOptions = $gegnerSelect.find('option').filter(function () {
            return this.value !== '';
        }).toArray();

        function filterGegnerNachSaison() {
            const saison = String($saisonSelect.val() || '');
            const aktuelleWahl = String($gegnerSelect.val() || '');
            $gegnerSelect.find('option').filter(function () { return this.value !== ''; }).remove();

            let wahlNochSichtbar = false;
            alleGegnerOptions.forEach(function (opt) {
                const list = (opt.getAttribute('data-saisons') || '').split(',').filter(Boolean);
                if (!saison || list.indexOf(saison) !== -1) {
                    $gegnerSelect.append(opt);
                    if (opt.value === aktuelleWahl) wahlNochSichtbar = true;
                }
            });
            if (!wahlNochSichtbar) $gegnerSelect.val('');
            $gegnerSelect.trigger('change');

            const anzahl = $gegnerSelect.find('option').filter(function () { return this.value !== ''; }).length;
            $('#gegner_saison_hinweis').text(
                (saison && anzahl === 0) ? 'Für diese Saison ist noch kein Gegner hinterlegt.' : ''
            );
        }

        function toggleBereiche() {
            if ($typSelect.val() === 'spiel') {
                $bereichSpiel.slideDown();
                $bereichVeranstaltung.slideUp();
            } else {
                $bereichSpiel.slideUp();
                $bereichVeranstaltung.slideDown();
            }
        }

        function toggleTreffpunkt() {
            if ($heimspielCheckbox.is(':checked')) {
                $treffpunktOrtContainer.slideUp();
            } else {
                $treffpunktOrtContainer.slideDown();
            }
        }

        function checkAutoUhrzeit() {
            if (!$heimspielCheckbox.is(':checked')) {
                const selectedOption = $gegnerSelect.find('option:selected');
                const spielzeit = selectedOption.attr('data-spielzeit');
                
                if (spielzeit && spielzeit !== '') {
                    $uhrzeitInput.val(spielzeit.substring(0, 5));
                }
            }
        }

        function updatePlayerDropdowns() {
            let selectedPlayers = [];
            $('.player-select').each(function() {
                let val = $(this).val();
                if (val) selectedPlayers.push(val);
            });

            $('.player-select').each(function() {
                let $select = $(this);
                let currentVal = $select.val();
                
                $select.find('option').each(function() {
                    let val = $(this).val();
                    if (val && val !== currentVal && selectedPlayers.includes(val)) {
                        $(this).prop('disabled', true);
                    } else {
                        $(this).prop('disabled', false);
                    }
                });
            });
            // Kein select2()-Neuaufbau hier: Select2 liest den disabled-Status der
            // Optionen ohnehin bei jedem Öffnen des Dropdowns neu. Ein erneutes
            // select2()-Init aus dem change-Handler heraus (also während das
            // Dropdown gerade schließt) hinterließ verwaiste Scroll-/Overlay-
            // Handler und blockierte danach das Scrollen der Seite.
        }

        toggleBereiche();
        toggleTreffpunkt();
        updatePlayerDropdowns();
        filterGegnerNachSaison();
        $typSelect.on('change', toggleBereiche);
        $heimspielCheckbox.on('change', toggleTreffpunkt);
        $gegnerSelect.on('change', checkAutoUhrzeit);
        $heimspielCheckbox.on('change', checkAutoUhrzeit);
        $('.player-select').on('change', updatePlayerDropdowns);
        $saisonSelect.on('change', filterGegnerNachSaison);
    });
</script>

<?php require_once __DIR__ . '/../../../templates/footer.php'; ?>