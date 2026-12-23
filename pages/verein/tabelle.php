<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli-server' ? '1' : '0');

require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../sportwinner_helper.php'; // fetchSportwinnerAPI / fetchSportwinnerCached / cleanSportwinnerHtml

// Lade die Einstellungen aus der Datenbank
$saison_id = '';
$liga_id = '';
try {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('sportwinner_saison_id', 'sportwinner_liga_id')");
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $saison_id = $settings['sportwinner_saison_id'] ?? '';
    $liga_id = $settings['sportwinner_liga_id'] ?? '';
} catch (PDOException $e) {
    // Falls die Tabelle noch nicht durch den Admin angelegt wurde, überspringen wir den Fehler
}

$tabelleData = [];
if ($saison_id && $liga_id) {
    $tabelleData = fetchSportwinnerCached([
        'command' => 'GetTabelle',
        'id_saison' => $saison_id,
        'id_liga' => $liga_id,
        'sort' => 0,
        'nr_spieltag' => 100 // Nimmt immer den aktuellsten verfügbaren Spieltag
    ]);
}

$pageTitle = "Aktuelle Tabelle";
require_once __DIR__ . '/../../templates/header.php';
require_once __DIR__ . '/../../templates/navigation.php';
?>

<main class="content">
    <h1>Aktuelle Liga-Tabelle</h1>

    <div class="content-tile">
        <?php if (empty($saison_id) || empty($liga_id)): ?>
            <p style="text-align: center; color: #666; padding: 20px;">Die Tabelle wurde noch nicht im Admin-Bereich
                konfiguriert.</p>
        <?php elseif (empty($tabelleData) || !is_array($tabelleData)): ?>
            <p style="text-align: center; color: #e74c3c; padding: 20px;">Die Tabellendaten konnten nicht von Sportwinner
                geladen werden.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table class="admin-table" style="font-size: 0.95rem; width: 100%; border-radius: 8px; overflow: hidden;">
                    <thead>
                        <tr>
                            <th style="text-align: center; width: 50px;">Platz</th>
                            <th style="text-align: left;">Mannschaft</th>
                            <th style="text-align: center; width: 80px;">Spiele</th>
                            <th style="text-align: center; width: 100px;" title="Teampunkte">TP</th>
                            <th style="text-align: center; width: 100px;" title="Mannschaftspunkte">MP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $platzCounter = 1;
                        foreach ($tabelleData as $row):
                            $platz = $platzCounter++;
                            $mannschaft = cleanSportwinnerHtml($row[2] ?? '');

                            // "NBKV" aus dem Namen entfernen (inklusive möglicher Klammern)
                            $mannschaft = trim(str_ireplace(['(NBKV)', 'NBKV'], '', $mannschaft));

                            $spiele = cleanSportwinnerHtml($row[4] ?? '');

                            // TP (Teampunkte) mit Bindestrich statt Doppelpunkt
                            $tp = cleanSportwinnerHtml($row[7] ?? '0') . ' - ' . cleanSportwinnerHtml($row[10] ?? '0');

                            // MP (Mannschaftspunkte), wir entfernen ein mögliches ".0" für eine saubere Optik (z.B. 105 statt 105.0)
                            $mp_plus = str_replace('.0', '', cleanSportwinnerHtml($row[13] ?? '0'));
                            $mp_minus = str_replace('.0', '', cleanSportwinnerHtml($row[16] ?? '0'));
                            $mp = $mp_plus . ' - ' . $mp_minus;

                            // Highlight für den eigenen Verein
                            $isEigene = swIstEigeneMannschaft($mannschaft);
                            ?>
                            <tr
                                style="<?= $isEigene ? 'background-color: rgba(230, 126, 34, 0.15); font-weight: bold; color: var(--sidebar-color);' : '' ?>">
                                <td style="text-align: center;"><?= htmlspecialchars($platz) ?>.</td>
                                <td><?= htmlspecialchars($mannschaft) ?></td>
                                <td style="text-align: center;"><?= htmlspecialchars($spiele) ?></td>
                                <td style="text-align: center;"><?= htmlspecialchars($tp) ?></td>
                                <td style="text-align: center;"><?= htmlspecialchars($mp) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <p style="margin-top: 15px; font-size: 0.8rem; color: #888; text-align: right;">
                    Daten bereitgestellt von <a href="https://blbk.sportwinner.de/" target="_blank"
                        rel="noopener noreferrer" style="color: #888; text-decoration: underline;">Sportwinner <i class="fas fa-external-link-alt" style="font-size: 0.7rem; margin-left: 3px;"></i></a>
                </p>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php require_once __DIR__ . '/../../templates/footer.php'; ?>