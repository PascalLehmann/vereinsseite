<?php
session_start();
// Fehlerberichterstattung für die Entwicklung
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli-server' ? '1' : '0');

// 1. DATENBANK EINBINDEN
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../saison_helper.php';
require_once __DIR__ . '/../../saison_bestenliste_helper.php';
require_once __DIR__ . '/../../mannschaftsrekord_helper.php';

// 2. LAYOUT EINBINDEN
$pageTitle = "Vereinsbestenliste";
require_once __DIR__ . '/../../templates/header.php';
require_once __DIR__ . '/../../templates/navigation.php';

// 3. DATEN FÜR DIE LISTEN LADEN
// Bestenliste 120 Wurf
$stmt120 = $pdo->query("
    SELECT vorname, nachname, best_120_wert, best_120_datum, best_120_ort
    FROM mitglieder
    WHERE best_120_wert IS NOT NULL AND best_120_wert > 0
      AND status IN ('aktiv', 'passiv')
    ORDER BY best_120_wert DESC
");
$bestenliste_120 = $stmt120->fetchAll(PDO::FETCH_ASSOC);

// Bestenliste 100 Wurf
$stmt100 = $pdo->query("
    SELECT vorname, nachname, best_100_wert, best_100_datum, best_100_ort
    FROM mitglieder
    WHERE best_100_wert IS NOT NULL AND best_100_wert > 0
      AND status IN ('aktiv', 'passiv')
    ORDER BY best_100_wert DESC
");
$bestenliste_100 = $stmt100->fetchAll(PDO::FETCH_ASSOC);

// Bestenliste 200 Wurf
$stmt200 = $pdo->query("
    SELECT vorname, nachname, best_200_wert, best_200_datum, best_200_ort
    FROM mitglieder
    WHERE best_200_wert IS NOT NULL AND best_200_wert > 0
      AND status IN ('aktiv', 'passiv')
    ORDER BY best_200_wert DESC
");
$bestenliste_200 = $stmt200->fetchAll(PDO::FETCH_ASSOC);

// --- Mannschaftsrekorde: höchstes Team-Gesamt-Holz in einem 120-Wurf-Spiel, getrennt nach
// Heim und Auswärts, über alle Saisons. Wird beim Bestenlisten-Import ausgewertet
// (mannschaftsrekord_helper.php).
$rekorde = mr_rekorde($pdo);

// --- Saisonbestenliste (120 Wurf, eigene Mannschaft) -------------------------
// Aktuelle Saison: automatisch aus Sportwinner (command=GetSchnitt), montags im
// Zeitraum 01.09.-01.05. aktualisiert. Zurueckliegende Saisons: fest hinterlegt
// (data/bestenliste_historie.php). Siehe saison_bestenliste_helper.php.
$blLabels = getSaisonBestenlisteLabels($pdo);
$blDefault = '';
foreach ($blLabels as $l) {
    if ($l['ist_aktuell']) {
        $blDefault = $l['label'];
        break;
    }
}
if ($blDefault === '' && $blLabels) {
    $blDefault = $blLabels[0]['label'];
}
$blAktivLabel = isset($_GET['saison']) ? trim((string) $_GET['saison']) : $blDefault;
if (!in_array($blAktivLabel, array_column($blLabels, 'label'), true)) {
    $blAktivLabel = $blDefault;
}

$blData = $blAktivLabel !== ''
    ? getSaisonBestenliste($pdo, $blAktivLabel)
    : ['quelle' => 'leer', 'liga' => '', 'klub' => '', 'stand' => null, 'ligen' => [], 'ausgeblendet' => 0, 'rows' => []];

$saisonBest = array_values(array_filter($blData['rows'], fn($r) => (int) $r['best'] > 0));
usort($saisonBest, fn($a, $b) => ($b['best'] <=> $a['best']) ?: strcmp($a['name'], $b['name']));

$saisonSchnitt = array_values(array_filter($blData['rows'], fn($r) => (float) $r['schnitt'] > 0));
usort($saisonSchnitt, fn($a, $b) => ($b['schnitt'] <=> $a['schnitt']) ?: strcmp($a['name'], $b['name']));
?>

<main class="content">
    <h1>Vereinsbestenliste</h1>

    <?php
    $rekordKacheln = [
        'Heim-Rekord'      => $rekorde['heim'],
        'Auswärts-Rekord'  => $rekorde['auswaerts'],
    ];
    $rekordKacheln = array_filter($rekordKacheln);
    ?>
    <?php if ($rekordKacheln): ?>
        <div style="display: flex; flex-wrap: wrap; gap: 20px; justify-content: center; margin: 0 auto 30px; max-width: 900px;">
            <?php foreach ($rekordKacheln as $titel => $rk): ?>
                <div class="content-tile"
                    style="flex: 1 1 280px; max-width: 440px; text-align: center; border-top: 4px solid var(--sidebar-color);">
                    <h3 class="bestenliste-header" style="justify-content: center;"><?= htmlspecialchars($titel) ?></h3>
                    <div style="font-size: 2rem; font-weight: bold; color: var(--sidebar-color); line-height: 1.1;">
                        <?= (int) $rk['holz'] ?> Holz
                    </div>
                    <div style="color: #666; margin-top: 6px;">
                        gegen <?= swH($rk['gegner']) ?>
                        <?= $rk['datum'] ? ' &middot; ' . date('d.m.Y', strtotime($rk['datum'])) : '' ?>
                    </div>
                    <?php if ($rk['mannschaft'] !== '' || $rk['saison']): ?>
                        <div style="color: #888; font-size: 0.85rem; margin-top: 4px;">
                            <?= swH(trim($rk['mannschaft'])) ?>
                            <?= $rk['liga'] !== '' ? ' &middot; ' . swH($rk['liga']) : '' ?>
                            <?= $rk['saison'] ? ' &middot; Saison ' . htmlspecialchars($rk['saison']) : '' ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <p style="text-align: center; color: #888; font-size: 0.85rem; margin: -15px 0 30px;">
            Höchstes Mannschaftsergebnis im 120-Wurf-Spiel &ndash; alle Saisons (ohne die höherklassigen Mannschaften)
        </p>
    <?php endif; ?>

    <div class="bestenlisten-grid">
        <?php
        function render_bestenliste($titel, $liste, $wert_key, $datum_key, $ort_key)
        {
            ob_start(); ?>
            <div class="content-tile">
                <h3 class="bestenliste-header">
                    <?= $titel ?>
                </h3>
                <ol class="bestenliste">
                    <?php if (count($liste) > 0): ?>
                        <?php foreach ($liste as $index => $e): ?>
                            <li class="<?= $index >= 3 ? 'hidden-item' : '' ?>" style="<?= $index >= 3 ? 'display: none;' : '' ?>">
                                <div class="bestenliste-platz">
                                    <?= $index + 1 ?>.
                                </div>
                                <div class="bestenliste-details">
                                    <div class="bestenliste-name-wert">
                                        <strong>
                                            <?= htmlspecialchars($e['vorname'] . ' ' . $e['nachname']) ?>
                                        </strong>
                                        <span class="bestenliste-wert">
                                            <?= htmlspecialchars($e[$wert_key]) ?> Holz
                                        </span>
                                    </div>
                                    <div class="bestenliste-meta">
                                        <?= !empty($e[$ort_key]) ? htmlspecialchars($e[$ort_key]) : '' ?>
                                        <?= !empty($e[$datum_key]) ? ' am ' . date("d.m.Y", strtotime($e[$datum_key])) : '' ?>
                                    </div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="bestenliste-leer">Noch keine Einträge vorhanden.</p>
                    <?php endif; ?>
                </ol>
                <?php if (count($liste) > 3): ?>
                    <div style="text-align: center; margin-top: 15px;">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="toggleList(this)">Mehr anzeigen</button>
                    </div>
                <?php endif; ?>
            </div>
            <?php return ob_get_clean();
        }

        echo render_bestenliste('120 Wurf', $bestenliste_120, 'best_120_wert', 'best_120_datum', 'best_120_ort');
        echo render_bestenliste('100 Wurf', $bestenliste_100, 'best_100_wert', 'best_100_datum', 'best_100_ort');
        echo render_bestenliste('200 Wurf', $bestenliste_200, 'best_200_wert', 'best_200_datum', 'best_200_ort');
        ?>
    </div>

    <!-- ============ SAISONBESTENLISTE (120 Wurf, eigene Mannschaft) ============ -->
    <div style="display: flex; align-items: baseline; gap: 15px; flex-wrap: wrap; margin: 45px 0 15px;">
        <h2 style="margin: 0;">Saisonbestenliste</h2>
        <?php if (count($blLabels) > 1): ?>
            <form method="get" style="margin: 0;">
                <select name="saison" class="form-control" style="width: auto; display: inline-block;"
                        onchange="this.form.submit()">
                    <?php foreach ($blLabels as $l): ?>
                        <option value="<?= htmlspecialchars($l['label']) ?>" <?= $l['label'] === $blAktivLabel ? 'selected' : '' ?>>
                            Saison <?= htmlspecialchars($l['label']) ?><?= $l['ist_aktuell'] ? ' (aktuell)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit" class="btn btn-sm btn-secondary">anzeigen</button></noscript>
            </form>
        <?php elseif ($blAktivLabel !== ''): ?>
            <span style="color: #666;">Saison <?= htmlspecialchars($blAktivLabel) ?></span>
        <?php endif; ?>
    </div>
    <p style="color: #666; margin-bottom: 20px;">
        <?php if ($blData['quelle'] === 'historie'): ?>
            Abschlusstabelle<?= $blData['liga'] !== '' ? ' &middot; ' . htmlspecialchars($blData['liga']) : '' ?>
            <?= $blData['klub'] !== '' ? ' &middot; als &bdquo;' . htmlspecialchars($blData['klub']) . '&ldquo;' : '' ?>
        <?php elseif ($blData['quelle'] === 'live' && !empty($blData['stand'])): ?>
            120-Wurf-Ligaspiele aller Mannschaften des Vereins &ndash; automatisch aus Sportwinner &middot;
            Stand: <?= date('d.m.Y', strtotime($blData['stand'])) ?>
            <?= $blData['ligen'] ? '<br>Berücksichtigte Ligen: ' . swH(implode(', ', $blData['ligen'])) : '' ?>
        <?php else: ?>
            120-Wurf-Ligaspiele aller Mannschaften des Vereins &ndash; automatisch aus Sportwinner übernommen.
        <?php endif; ?>
        <br><span style="font-size: 0.85rem;">Nur aktive und passive Mitglieder.</span>
    </p>

    <?php
    /** Rendert eine Saison-Teilliste (Bestes Einzel / Schnitt) als content-tile. */
    $render_saison_liste = function (string $titel, array $liste, string $wertKey, bool $istSchnitt): void {
        ?>
        <div class="content-tile">
            <h3 class="bestenliste-header"><?= $titel ?></h3>
            <ol class="bestenliste">
                <?php if ($liste): ?>
                    <?php foreach ($liste as $index => $e): ?>
                        <li class="<?= $index >= 3 ? 'hidden-item' : '' ?>" style="<?= $index >= 3 ? 'display: none;' : '' ?>">
                            <div class="bestenliste-platz"><?= $index + 1 ?>.</div>
                            <div class="bestenliste-details">
                                <div class="bestenliste-name-wert">
                                    <strong><?= swH($e['name']) ?></strong>
                                    <span class="bestenliste-wert">
                                        <?= $istSchnitt ? htmlspecialchars(number_format((float) $e[$wertKey], 2, ',', '.')) : (int) $e[$wertKey] ?> Holz
                                    </span>
                                </div>
                                <div class="bestenliste-meta">
                                    <?= (int) $e['spiele'] ?> <?= (int) $e['spiele'] === 1 ? 'Spiel' : 'Spiele' ?>
                                    <?php if (!$istSchnitt && !empty($e['best_liga']) && count($e['ligen'] ?? []) > 1): ?>
                                        &middot; Bestwert in <?= swH($e['best_liga']) ?>
                                    <?php elseif ($istSchnitt && count($e['ligen'] ?? []) > 1): ?>
                                        &middot; <?= count($e['ligen']) ?> Ligen
                                    <?php endif; ?>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="bestenliste-leer">Noch keine Einträge vorhanden.</p>
                <?php endif; ?>
            </ol>
            <?php if (count($liste) > 3): ?>
                <div style="text-align: center; margin-top: 15px;">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="toggleList(this)">Mehr anzeigen</button>
                </div>
            <?php endif; ?>
        </div>
        <?php
    };
    ?>

    <?php if (empty($saisonBest) && empty($saisonSchnitt)): ?>
        <div class="content-tile">
            <p class="bestenliste-leer" style="text-align: center;">
                Für die Saison <?= htmlspecialchars($blAktivLabel) ?> sind noch keine Ergebnisse erfasst.
            </p>
        </div>
    <?php else: ?>
        <div class="bestenlisten-grid">
            <?php
            $render_saison_liste('Bestes Einzelergebnis', $saisonBest, 'best', false);
            $render_saison_liste('Saisonschnitt (&#216; Holz)', $saisonSchnitt, 'schnitt', true);
            ?>
        </div>
    <?php endif; ?>
</main>

<script>
    function toggleList(btn) {
        const ol = btn.parentElement.previousElementSibling;
        const hiddenItems = ol.querySelectorAll('.hidden-item');

        let isShowing = btn.getAttribute('data-showing') === 'true';

        if (isShowing) {
            hiddenItems.forEach(item => item.style.display = 'none');
            btn.innerText = 'Mehr anzeigen';
            btn.setAttribute('data-showing', 'false');
        } else {
            hiddenItems.forEach(item => item.style.display = 'flex');
            btn.innerText = 'Weniger anzeigen';
            btn.setAttribute('data-showing', 'true');
        }
    }
</script>

<?php
require_once __DIR__ . '/../../templates/footer.php';
?>
