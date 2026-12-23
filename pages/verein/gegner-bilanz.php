<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli-server' ? '1' : '0');

// Interne Auswertung: nur fuer eingeloggte Nutzer. Der Navigationspunkt wird
// fuer Gaeste ausgeblendet – diese Pruefung sperrt zusaetzlich den direkten
// Aufruf ueber die URL.
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Location: /pages/admin/login.php');
    exit;
}

require_once __DIR__ . '/../../db.php';

$pageTitle = "Bilanz gegen jeden Gegner";

// Alle gespielten Partien mit Ergebnis, je Gegner zusammengefasst.
// Basis sind die Ergebnisfelder der Termine – die füllt seit der Umstellung
// der Spielbericht-Import automatisch (siehe swErgebnisInTermin()).
$bilanz = [];
$gesamt = ['spiele' => 0, 'siege' => 0, 'unent' => 0, 'nied' => 0, 'holz_wir' => 0, 'holz_geg' => 0];

try {
    $stmt = $pdo->query("
        SELECT g.id, g.name, t.heimspiel, t.mp_wir, t.mp_gegner, t.holz_wir, t.holz_gegner, t.termin_datum
        FROM termine t
        JOIN gegner g ON t.gegner_id = g.id
        WHERE t.is_deleted = 0
          AND t.typ = 'spiel'
          AND t.mp_wir IS NOT NULL
          AND t.mp_gegner IS NOT NULL
        ORDER BY g.name ASC, t.termin_datum ASC
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $id = (int) $r['id'];
        if (!isset($bilanz[$id])) {
            $bilanz[$id] = [
                'name' => $r['name'],
                'spiele' => 0,
                'siege' => 0,
                'unent' => 0,
                'nied' => 0,
                'heim_spiele' => 0,
                'heim_siege' => 0,
                'ausw_spiele' => 0,
                'ausw_siege' => 0,
                'holz_wir' => 0,
                'holz_geg' => 0,
                'letztes' => null,
            ];
        }

        $wir = (float) $r['mp_wir'];
        $geg = (float) $r['mp_gegner'];
        $sieg = $wir > $geg;
        $unent = abs($wir - $geg) < 0.0001;
        $heim = !empty($r['heimspiel']);

        $b = &$bilanz[$id];
        $b['spiele']++;
        $b['siege'] += $sieg ? 1 : 0;
        $b['unent'] += $unent ? 1 : 0;
        $b['nied'] += (!$sieg && !$unent) ? 1 : 0;
        $b['holz_wir'] += (int) $r['holz_wir'];
        $b['holz_geg'] += (int) $r['holz_gegner'];
        $b[$heim ? 'heim_spiele' : 'ausw_spiele']++;
        if ($sieg) {
            $b[$heim ? 'heim_siege' : 'ausw_siege']++;
        }
        $b['letztes'] = [
            'datum' => $r['termin_datum'],
            'wir' => $wir,
            'geg' => $geg,
            'heim' => $heim,
        ];
        unset($b);

        $gesamt['spiele']++;
        $gesamt['siege'] += $sieg ? 1 : 0;
        $gesamt['unent'] += $unent ? 1 : 0;
        $gesamt['nied'] += (!$sieg && !$unent) ? 1 : 0;
        $gesamt['holz_wir'] += (int) $r['holz_wir'];
        $gesamt['holz_geg'] += (int) $r['holz_gegner'];
    }
} catch (PDOException $e) {
    error_log('Gegner-Bilanz: ' . $e->getMessage());
}

// Häufigste Gegner zuerst, bei Gleichstand alphabetisch
uasort($bilanz, function ($a, $b) {
    return [$b['spiele'], $a['name']] <=> [$a['spiele'], $b['name']];
});

/** Formatiert eine Siegquote als Prozentwert. */
function quote(int $siege, int $spiele): string
{
    return $spiele > 0 ? round($siege / $spiele * 100) . ' %' : '–';
}

require_once __DIR__ . '/../../templates/header.php';
require_once __DIR__ . '/../../templates/navigation.php';
?>

<main class="content">
    <h1>Bilanz gegen jeden Gegner</h1>

    <?php if ($gesamt['spiele'] === 0): ?>
        <div class="content-tile">
            <p style="color: #666; padding: 10px 0;">
                <i class="fa-solid fa-circle-info" style="color: var(--sidebar-color);"></i>
                Es sind noch keine Spiele mit Ergebnis erfasst. Sobald die ersten Spieltage gespielt
                und die Spielberichte eingelesen sind, entsteht hier automatisch die Bilanz gegen
                jeden Gegner.
            </p>
        </div>
    <?php else: ?>

        <?php // --- Gesamtbilanz --- ?>
        <div class="content-tile">
            <h2 style="margin-top: 0; font-size: 1.3rem;">Gesamtbilanz</h2>
            <div
                style="display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 12px; text-align: center;">
                <div>
                    <div style="font-size: 1.8rem; font-weight: bold;"><?= $gesamt['spiele'] ?></div>
                    <div style="font-size: 0.85rem; color: #888;">Spiele</div>
                </div>
                <div>
                    <div style="font-size: 1.8rem; font-weight: bold; color: #27ae60;"><?= $gesamt['siege'] ?></div>
                    <div style="font-size: 0.85rem; color: #888;">Siege</div>
                </div>
                <div>
                    <div style="font-size: 1.8rem; font-weight: bold; color: #7f8c8d;"><?= $gesamt['unent'] ?></div>
                    <div style="font-size: 0.85rem; color: #888;">Unentschieden</div>
                </div>
                <div>
                    <div style="font-size: 1.8rem; font-weight: bold; color: #c0392b;"><?= $gesamt['nied'] ?></div>
                    <div style="font-size: 0.85rem; color: #888;">Niederlagen</div>
                </div>
                <div>
                    <div style="font-size: 1.8rem; font-weight: bold; color: var(--sidebar-color);">
                        <?= quote($gesamt['siege'], $gesamt['spiele']) ?>
                    </div>
                    <div style="font-size: 0.85rem; color: #888;">Siegquote</div>
                </div>
            </div>
            <p style="text-align: center; margin: 15px 0 0; color: #666; font-size: 0.9rem;">
                Gesamtholz: <strong><?= number_format($gesamt['holz_wir'], 0, ',', '.') ?></strong>
                zu <?= number_format($gesamt['holz_geg'], 0, ',', '.') ?>
            </p>
        </div>

        <?php // --- Bilanz je Gegner --- ?>
        <div class="content-tile">
            <h2 style="margin-top: 0; font-size: 1.3rem;">Nach Gegner</h2>
            <div style="overflow-x: auto;">
                <table class="admin-table" style="width: 100%; font-size: 0.95rem;">
                    <thead>
                        <tr>
                            <th style="text-align: left;">Gegner</th>
                            <th style="text-align: center;" title="Spiele">Sp.</th>
                            <th style="text-align: center;" title="Siege / Unentschieden / Niederlagen">S / U / N</th>
                            <th style="text-align: center;">Quote</th>
                            <th style="text-align: center;" title="Siege bei Heimspielen">Heim</th>
                            <th style="text-align: center;" title="Siege bei Auswärtsspielen">Auswärts</th>
                            <th style="text-align: center;">Holz</th>
                            <th style="text-align: center;">Letztes Spiel</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bilanz as $b): ?>
                            <?php
                            $positiv = $b['siege'] > $b['nied'];
                            $negativ = $b['nied'] > $b['siege'];
                            $farbe = $positiv ? '#27ae60' : ($negativ ? '#c0392b' : '#7f8c8d');
                            ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($b['name']) ?></strong></td>
                                <td style="text-align: center;"><?= $b['spiele'] ?></td>
                                <td style="text-align: center; color: <?= $farbe ?>; font-weight: bold;">
                                    <?= $b['siege'] ?> / <?= $b['unent'] ?> / <?= $b['nied'] ?>
                                </td>
                                <td style="text-align: center;"><?= quote($b['siege'], $b['spiele']) ?></td>
                                <td style="text-align: center;">
                                    <?= $b['heim_spiele'] ? $b['heim_siege'] . ' / ' . $b['heim_spiele'] : '–' ?>
                                </td>
                                <td style="text-align: center;">
                                    <?= $b['ausw_spiele'] ? $b['ausw_siege'] . ' / ' . $b['ausw_spiele'] : '–' ?>
                                </td>
                                <td style="text-align: center; white-space: nowrap;">
                                    <?= number_format($b['holz_wir'], 0, ',', '.') ?>:<?= number_format($b['holz_geg'], 0, ',', '.') ?>
                                </td>
                                <td style="text-align: center; white-space: nowrap;">
                                    <?php if ($b['letztes']): ?>
                                        <?= date('d.m.y', strtotime($b['letztes']['datum'])) ?>
                                        <span style="color: #888;">
                                            (<?= $b['letztes']['heim'] ? 'H' : 'A' ?>)
                                        </span>
                                        <?= rtrim(rtrim(number_format($b['letztes']['wir'], 1, ',', ''), '0'), ',') ?>:<?= rtrim(rtrim(number_format($b['letztes']['geg'], 1, ',', ''), '0'), ',') ?>
                                    <?php else: ?>
                                        –
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p style="margin-top: 15px; font-size: 0.8rem; color: #888;">
                „Heim" und „Auswärts" zeigen gewonnene Spiele von insgesamt gespielten.
            </p>
        </div>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../../templates/footer.php'; ?>
