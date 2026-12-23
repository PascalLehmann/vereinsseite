<?php
session_start();
// Fehlerberichterstattung für die Entwicklung
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli-server' ? '1' : '0');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/sportwinner_helper.php';

$verein = require __DIR__ . '/verein_info.php';
$heute = date('Y-m-d');

// --- Nächster Termin (Spiel oder Veranstaltung) ---
$naechster = null;
try {
    $stmt = $pdo->prepare("
        SELECT t.*, g.name AS gegner_name
        FROM termine t
        LEFT JOIN gegner g ON t.gegner_id = g.id
        WHERE t.is_deleted = 0 AND t.termin_datum >= :heute
        ORDER BY t.termin_datum ASC, t.uhrzeit ASC
        LIMIT 1
    ");
    $stmt->execute([':heute' => $heute]);
    $naechster = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (PDOException $e) {
    error_log('Startseite/Termin: ' . $e->getMessage());
}

// --- Neueste News ---
$news = [];
try {
    $news = $pdo->query("
        SELECT id, titel, inhalt, erstellt_am
        FROM news
        WHERE is_deleted = 0
        ORDER BY erstellt_am DESC
        LIMIT 2
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Startseite/News: ' . $e->getMessage());
}

// --- Eigener Tabellenstand (gecacht; ein API-Ausfall ist unkritisch -> null) ---
$stand = swEigenerTabellenstand($pdo);

/** Treffpunkt für die Kachel: bei Heimspielen 30 Min. vor Anpfiff (analog termine.php). */
function startseiteTreffpunkt(array $t): string
{
    if (!empty($t['treffpunkt_zeit'])) {
        return date('H:i', strtotime($t['treffpunkt_zeit']));
    }
    if (!empty($t['heimspiel']) && !empty($t['uhrzeit'])) {
        return date('H:i', strtotime($t['uhrzeit']) - 30 * 60);
    }
    return '';
}

require_once __DIR__ . '/templates/header.php';
require_once __DIR__ . '/templates/navigation.php';
?>

<main class="content">
    <div class="content-tile">
        <div class="home-header"
            style="display: flex; align-items: center; gap: 25px; margin-bottom: 25px; border-bottom: 2px solid #eee; padding-bottom: 20px;">
            <div class="logo-mask-wrapper">
                <img src="/assets/img/verein/Vereinslogo.gif" alt="Vereinslogo" width="100" height="100">
            </div>
            <div>
                <h1 style="margin: 0; color: var(--sidebar-color); font-size: 1.8rem;">Willkommen beim</h1>
                <h2 style="margin: 5px 0 0 0; font-size: 2.2rem; color: #333;"><?= htmlspecialchars($verein['name']) ?>
                </h2>
            </div>
        </div>

        <?php // --- Kacheln: nächster Termin + eigener Tabellenstand --- ?>
        <?php if ($naechster || $stand): ?>
            <div
                style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 15px; margin-bottom: 25px;">

                <?php if ($naechster): ?>
                    <?php
                    $istSpiel = $naechster['typ'] === 'spiel';
                    $datumTs = strtotime($naechster['termin_datum']);
                    $wochentage = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
                    $tageHin = (int) round(($datumTs - strtotime($heute)) / 86400);
                    $wannText = $tageHin === 0 ? 'Heute' : ($tageHin === 1 ? 'Morgen' : 'in ' . $tageHin . ' Tagen');
                    $treff = startseiteTreffpunkt($naechster);
                    $akzent = $istSpiel ? '#e67e22' : '#3498db';
                    ?>
                    <a href="/pages/termine/termine.php" style="text-decoration: none; color: inherit;">
                        <div class="home-widget"
                            style="border-left: 6px solid <?= $akzent ?>; border-radius: 10px; padding: 16px 18px; height: 100%;">
                            <div
                                style="font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.5px; color: <?= $akzent ?>; font-weight: bold; margin-bottom: 6px;">
                                <i class="fa-solid <?= $istSpiel ? 'fa-trophy' : 'fa-calendar-alt' ?>"></i>
                                Nächster Termin &middot; <?= htmlspecialchars($wannText) ?>
                            </div>
                            <div style="font-size: 1.25rem; font-weight: bold; margin-bottom: 8px;">
                                <?php if ($istSpiel): ?>
                                    <?= $naechster['heimspiel'] ? 'Heimspiel' : 'Auswärtsspiel' ?>
                                    gegen <?= htmlspecialchars($naechster['gegner_name'] ?? 'unbekannt') ?>
                                <?php else: ?>
                                    <?= htmlspecialchars($naechster['titel'] ?: ($naechster['veranstaltungsart'] ?: 'Vereinstermin')) ?>
                                <?php endif; ?>
                            </div>
                            <div style="font-size: 0.95rem;">
                                <i class="fa-solid fa-calendar-day" style="width: 18px;"></i>
                                <?= $wochentage[(int) date('w', $datumTs)] ?>, <?= date('d.m.Y', $datumTs) ?><?= $naechster['uhrzeit'] ? ' &middot; ' . date('H:i', strtotime($naechster['uhrzeit'])) . ' Uhr' : '' ?>
                            </div>
                            <?php if ($treff): ?>
                                <div style="font-size: 0.95rem; margin-top: 4px;">
                                    <i class="fa-solid fa-handshake" style="width: 18px;"></i>
                                    Treffpunkt <?= htmlspecialchars($treff) ?> Uhr<?= $naechster['heimspiel'] ? ' (Vereinsheim)' : '' ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </a>
                <?php endif; ?>

                <?php if ($stand): ?>
                    <a href="/pages/verein/tabelle.php" style="text-decoration: none; color: inherit;">
                        <div class="home-widget"
                            style="border-left: 6px solid #27ae60; border-radius: 10px; padding: 16px 18px; height: 100%;">
                            <div
                                style="font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.5px; color: #27ae60; font-weight: bold; margin-bottom: 6px;">
                                <i class="fa-solid fa-ranking-star"></i> Tabellenstand
                            </div>
                            <div style="display: flex; align-items: baseline; gap: 10px; margin-bottom: 8px;">
                                <span style="font-size: 2.2rem; font-weight: bold; color: #27ae60; line-height: 1;">
                                    <?= (int) $stand['platz'] ?>.
                                </span>
                                <span style="font-size: 0.9rem;">von <?= (int) $stand['gesamt'] ?> Mannschaften</span>
                            </div>
                            <div style="font-size: 0.95rem;">
                                <?= htmlspecialchars($stand['spiele']) ?> Spiele &middot;
                                <?= htmlspecialchars($stand['mp']) ?> Mannschaftspunkte
                            </div>
                        </div>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <p style="line-height: 1.8; font-size: 1.1rem; margin-bottom: 15px;">
            Wir sind ein <strong>2016 neu gegründeter Kegelverein</strong> aus Eisingen im Enzkreis. Aktuell sind wir
            noch auf der Suche
            nach neuen Spielern, die Lust auf Sportkegeln haben und ein gewisses Maß an Kampfgeist mitbringen.
        </p>
        <p style="line-height: 1.8; font-size: 1.1rem; margin-bottom: 25px;">
            Wir freuen uns über jeden Interessenten! Egal, in welchem Alter du bist oder ob Erfahrungen im Kegeln
            vorhanden sind – es ist jeder
            willkommen und herzlich zu einem Probetraining eingeladen. Wenn du jetzt Interesse hast mal vorbeizuschauen:
            Melde dich
            bei uns, komm zu einem Training vorbei und überzeug dich selbst, dass es viel Spaß macht zu kegeln.
        </p>

        <div style="display: flex; gap: 15px; flex-wrap: wrap;">
            <a href="/pages/verein/ueber-uns.php" class="btn btn-primary"><i class="fa-solid fa-circle-info"></i>
                Trainingszeiten & Kontakt</a>
            <a href="/pages/news/news.php" class="btn btn-secondary"><i class="fa-solid fa-newspaper"></i> Aktuelle
                News</a>
        </div>
    </div>

    <?php if ($news): ?>
        <div class="content-tile">
            <div
                style="display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; gap: 10px; margin-bottom: 10px;">
                <h2 style="margin: 0; font-size: 1.4rem;">
                    <i class="fa-solid fa-newspaper" style="color: var(--sidebar-color);"></i> Neues aus dem Verein
                </h2>
                <a href="/pages/news/news.php" class="read-more">Alle News <i class="fa-solid fa-arrow-right"></i></a>
            </div>

            <?php foreach ($news as $n): ?>
                <?php
                // HTML aus dem Editor entfernen und auf Teaser-Länge kürzen
                $text = trim(html_entity_decode(strip_tags($n['inhalt']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $teaser = mb_strimwidth($text, 0, 180, '…');
                ?>
                <article style="padding: 14px 0; border-top: 1px solid #eee;">
                    <div style="font-size: 0.8rem; color: #888; margin-bottom: 4px;">
                        <?= $n['erstellt_am'] ? date('d.m.Y', strtotime($n['erstellt_am'])) : '' ?>
                    </div>
                    <h3 style="margin: 0 0 6px 0; font-size: 1.1rem;">
                        <a href="/pages/news/news-details.php?id=<?= (int) $n['id'] ?>"
                            style="color: inherit; text-decoration: none;"><?= htmlspecialchars($n['titel']) ?></a>
                    </h3>
                    <p style="margin: 0; line-height: 1.6;"><?= htmlspecialchars($teaser) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<?php
require_once __DIR__ . '/templates/footer.php';
?>
