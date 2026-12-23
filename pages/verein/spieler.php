<?php
session_start();
// Fehlerberichterstattung für die Entwicklung
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli-server' ? '1' : '0');

// 1. DATENBANK EINBINDEN (2 Ebenen nach oben ins Hauptverzeichnis)
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../saison_helper.php';
require_once __DIR__ . '/../../saison_bestenliste_helper.php';

// 2. LAYOUT EINBINDEN
require_once __DIR__ . '/../../templates/header.php';
require_once __DIR__ . '/../../templates/navigation.php';

$mitglieder = $pdo->query("SELECT * FROM mitglieder WHERE status <> 'ausgeschieden' ORDER BY nachname ASC")->fetchAll();

// Saison-Statistik der aktuellen Saison (120-Wurf-Ligaspiele) aus der
// automatischen Sportwinner-Bestenliste – einmalig geladen, kein N+1.
$aktSaisonId = getAktuelleSaisonId($pdo);
$aktSaisonLabel = getSaisonLabel($pdo, $aktSaisonId);
$saisonStats = [];
if ($aktSaisonLabel) {
    foreach (getSaisonBestenliste($pdo, $aktSaisonLabel)['rows'] as $r) {
        if (!empty($r['mitglied_id'])) {
            $saisonStats[(int) $r['mitglied_id']] = [
                'schnitt' => number_format((float) $r['schnitt'], 2, ',', '.'),
                'best'    => (int) $r['best'],
                'spiele'  => (int) $r['spiele'],
            ];
        }
    }
}
?>



<main class="content">
    <h1>Unsere Spieler & Mitglieder</h1>

    <div class="vorstand-grid">
        <?php foreach ($mitglieder as $m): ?>
            <div class="flip-card-outer">
                <div class="flip-card-inner">
                    <div class="flip-card-front <?= $m['im_vorstand'] ? 'vorstand-highlight' : '' ?>">
                        <?php if ($m['ist_gruendungsmitglied']): ?>
                            <div
                                style="position: absolute; top: 10px; right: 10px; background: var(--sidebar-color); color: white; padding: 5px 10px; border-radius: 10px; font-size: 0.7rem; font-weight: bold; z-index: 10;">
                                GRÜNDER
                            </div>
                        <?php endif; ?>

                        <?php $mStatus = $m['status'] ?? (($m['ist_aktiv'] ?? 1) ? 'aktiv' : 'passiv'); ?>
                        <?php if ($mStatus === 'passiv'): ?>
                            <div
                                style="position: absolute; top: 10px; left: 10px; background: #e74c3c; color: white; padding: 5px 10px; border-radius: 10px; font-size: 0.7rem; font-weight: bold; z-index: 10;">
                                PASSIV
                            </div>
                        <?php endif; ?>

                        <!-- Lokal gehostetes Hintergrundbild (kein Drittanbieter/DSGVO) -->
                        <div class="flip-card-bkg-photo"
                            style="background-image: url('/assets/img/verein/player-card-bg.webp');">
                        </div>
                        <div class="flip-card-face-photo"
                            style="background-image: url('<?= !empty($m['profilbild']) ? '/assets/img/mitglieder/' . htmlspecialchars($m['profilbild']) : '/assets/img/mitglieder/default-user.png' ?>');">
                        </div>

                        <div class="flip-card-text">
                            <h3><?= htmlspecialchars($m['vorname']) ?><br><?= htmlspecialchars($m['nachname']) ?></h3>
                            <p><?= $m['im_vorstand']
                                ? htmlspecialchars($m['vorstands_rolle'])
                                : ($mStatus === 'passiv' ? 'Passives Mitglied' : 'Aktives Mitglied') ?></p>
                            <span class="flip-card-hover-badge">Stats drehen</span>
                        </div>
                    </div>

                    <div class="flip-card-back">
                        <div class="flip-card-back-content" style="width: 100%;">
                            <div class="flip-card-back-stats">
                                <?php
                                // Prüfen, ob überhaupt mindestens ein Bestwert hinterlegt ist
                                $hasBestwerte = !empty($m['best_100_wert']) || !empty($m['best_120_wert']) || !empty($m['best_200_wert']);
                                if ($hasBestwerte):
                                    ?>
                                    <p style="text-align: center; font-weight: bold; margin-bottom: 15px; color: #fff;">
                                        Bestwerte</p>

                                    <?php if (!empty($m['best_120_wert'])): ?>
                                        <div style="margin-bottom: 12px;">
                                            <div style="display: flex; justify-content: space-between;">
                                                <span>120 Würfe:</span>
                                                <strong><?= htmlspecialchars($m['best_120_wert']) ?> Holz</strong>
                                            </div>
                                            <div style="font-size: 0.75rem; color: #aaa; text-align: right; margin-top: 2px;">
                                                <?= !empty($m['best_120_ort']) ? htmlspecialchars($m['best_120_ort']) : '' ?>
                                                <?= !empty($m['best_120_datum']) ? 'am ' . date("d.m.Y", strtotime($m['best_120_datum'])) : '' ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($m['best_100_wert'])): ?>
                                        <div style="margin-bottom: 12px;">
                                            <div style="display: flex; justify-content: space-between;">
                                                <span>100 Würfe:</span>
                                                <strong><?= htmlspecialchars($m['best_100_wert']) ?> Holz</strong>
                                            </div>
                                            <div style="font-size: 0.75rem; color: #aaa; text-align: right; margin-top: 2px;">
                                                <?= !empty($m['best_100_ort']) ? htmlspecialchars($m['best_100_ort']) : '' ?>
                                                <?= !empty($m['best_100_datum']) ? 'am ' . date("d.m.Y", strtotime($m['best_100_datum'])) : '' ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($m['best_200_wert'])): ?>
                                        <div style="margin-bottom: 12px;">
                                            <div style="display: flex; justify-content: space-between;">
                                                <span>200 Würfe:</span>
                                                <strong><?= htmlspecialchars($m['best_200_wert']) ?> Holz</strong>
                                            </div>
                                            <div style="font-size: 0.75rem; color: #aaa; text-align: right; margin-top: 2px;">
                                                <?= !empty($m['best_200_ort']) ? htmlspecialchars($m['best_200_ort']) : '' ?>
                                                <?= !empty($m['best_200_datum']) ? 'am ' . date("d.m.Y", strtotime($m['best_200_datum'])) : '' ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                    <hr>
                                <?php endif; ?>

                                <?php $ss = $saisonStats[$m['id']] ?? null; ?>
                                <?php if ($ss): ?>
                                    <p style="text-align: center; font-weight: bold; margin-bottom: 10px; color: #fff;">
                                        Saison <?= htmlspecialchars($aktSaisonLabel ?? '') ?>
                                    </p>
                                    <div style="margin-bottom: 12px;">
                                        <div style="display: flex; justify-content: space-between;">
                                            <span>Schnitt (120):</span>
                                            <strong><?= htmlspecialchars($ss['schnitt']) ?> Holz</strong>
                                        </div>
                                        <div style="display: flex; justify-content: space-between; margin-top: 4px;">
                                            <span>Bestes Spiel:</span>
                                            <strong><?= (int) $ss['best'] ?> Holz</strong>
                                        </div>
                                        <div style="font-size: 0.75rem; color: #aaa; text-align: right; margin-top: 2px;">
                                            <?= (int) $ss['spiele'] ?> <?= (int) $ss['spiele'] === 1 ? 'Ligaspiel' : 'Ligaspiele' ?>
                                        </div>
                                    </div>
                                    <hr>
                                <?php endif; ?>

                                <p style="font-size: 0.75rem; text-align: center; color: #aaa;">
                                    Dabei seit:
                                    <?= $m['eintrittsdatum'] ? date("d.m.Y", strtotime($m['eintrittsdatum'])) : 'Unbekannt' ?>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</main>
<?php
// 3. FOOTER EINBINDEN
require_once __DIR__ . '/../../templates/footer.php';
?>