<?php
session_start();
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../saison_helper.php';
$pageTitle = "Termine & Spieltage";

$heute = date('Y-m-d');

// --- Saison-Filter: ?saison=<id>  (Default = aktuelle Saison), oder ?saison=alle ---
$saisons = getSaisons($pdo);
$saisonIds = array_map(fn($s) => (int) $s['id'], $saisons);
$saisonParam = $_GET['saison'] ?? '';
if ($saisonParam === 'alle') {
    $filterSaisonId = null; // kein Filter
} elseif ($saisonParam !== '' && in_array((int) $saisonParam, $saisonIds, true)) {
    $filterSaisonId = (int) $saisonParam;
} else {
    $filterSaisonId = getAktuelleSaisonId($pdo);
}
// Ligaspiele werden nach Saison gefiltert; Termine ohne Saison-Bezug (Feiern, Turniere) bleiben immer sichtbar.
$saisonWhere = $filterSaisonId ? " AND (t.saison_id = :saison OR t.saison_id IS NULL)" : "";
$saisonBind = $filterSaisonId ? [':saison' => $filterSaisonId] : [];

$select = "SELECT t.*, g.name AS gegner_name, g.strasse, g.plz, g.ort AS gegner_ort, g.bahnen
           FROM termine t
           LEFT JOIN gegner g ON t.gegner_id = g.id
           WHERE t.is_deleted = 0";

// --- ANSTEHENDE TERMINE (inkl. heute) – nächster Termin zuerst ---
$stmtUp = $pdo->prepare("$select$saisonWhere AND t.termin_datum >= :heute ORDER BY t.termin_datum ASC, t.uhrzeit ASC");
$stmtUp->execute([':heute' => $heute] + $saisonBind);
$anstehende = $stmtUp->fetchAll();

// --- ARCHIV (vergangene Termine) – neueste zuerst; Anzeige/Chunking passiert per JS ---
$stmtArch = $pdo->prepare("$select$saisonWhere AND t.termin_datum < :heute ORDER BY t.termin_datum DESC, t.uhrzeit DESC");
$stmtArch->execute([':heute' => $heute] + $saisonBind);
$archiv = $stmtArch->fetchAll();

// Wie viele Karten zeigen wir initial / pro "Mehr anzeigen"-Klick
$chunk = 5;

// Anstehende Spiele als schema.org-SportsEvent an den Header geben (JSON-LD).
// Muss VOR dem Header-Include stehen, der die Bloecke ausgibt.
$strukturierteTermine = $anstehende;

// Header & Navigation (angepasst an unsere Architektur)
require_once __DIR__ . '/../../templates/header.php';
require_once __DIR__ . '/../../templates/navigation.php';

// Hilfsfunktion um Spielernamen/Bild zu holen – lädt alle Mitglieder einmalig (kein N+1)
function getSpielerInfo($id, $pdo)
{
    static $alle = null;
    if ($alle === null) {
        $alle = [];
        foreach ($pdo->query("SELECT id, vorname, nachname, profilbild FROM mitglieder")->fetchAll() as $m) {
            $alle[(int) $m['id']] = $m;
        }
    }
    return $id ? ($alle[(int) $id] ?? null) : null;
}

// Rendert eine einzelne Termin-Kachel (identisch für "Anstehend" und "Archiv")
function renderTerminCard($t, $pdo)
{
    static $verein = null;
    if ($verein === null) {
        $verein = require __DIR__ . '/../../verein_info.php';
    }
    ?>
    <article class="content-tile"
        style="border-left: 6px solid <?= ($t['typ'] === 'spiel') ? '#e67e22' : '#3498db' ?>;">

        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap;">

            <div class="termin-date-box">
                <span class="termin-date-day">
                    <?= date("d.m.", strtotime($t['termin_datum'])) ?>
                </span>
                <span class="termin-date-year">
                    <?= date("Y", strtotime($t['termin_datum'])) ?>
                </span>
                <hr style="margin: 8px 0; border: 0; border-top: 1px solid #ddd;">
                <span class="termin-date-time">
                    <?= $t['uhrzeit'] ? date("H:i", strtotime($t['uhrzeit'])) . ' Uhr' : 'TBA' ?>
                </span>
            </div>

            <div class="termin-details">
                <?php if ($t['typ'] === 'spiel'): ?>
                    <h3 style="margin-bottom: 5px; font-size: 1.4rem;">
                        SKV 9 Killers vs.
                        <?= htmlspecialchars($t['gegner_name'] ?? '') ?>
                    </h3>
                    <p
                        style="color: <?= ($t['heimspiel'] ? '#e67e22' : '#3498db') ?>; font-weight: bold; text-transform: uppercase; font-size: 0.85rem; margin-bottom: 10px;">
                        <?= ($t['heimspiel'] ? '<i class="fa-solid fa-house"></i> Heimspiel' : '<i class="fa-solid fa-bus"></i> Auswärtsspiel') ?>
                    </p>

                    <?php if ($t['mp_wir'] !== null && $t['mp_gegner'] !== null): ?>
                        <?php
                        $mpW = rtrim(rtrim(number_format((float) $t['mp_wir'], 1, ',', ''), '0'), ',');
                        $mpG = rtrim(rtrim(number_format((float) $t['mp_gegner'], 1, ',', ''), '0'), ',');
                        $gewonnen = (float) $t['mp_wir'] > (float) $t['mp_gegner'];
                        $unent = (float) $t['mp_wir'] === (float) $t['mp_gegner'];
                        $farbe = $unent ? '#7f8c8d' : ($gewonnen ? '#27ae60' : '#c0392b');
                        ?>
                        <div style="display: inline-flex; align-items: baseline; gap: 10px; background: <?= $farbe ?>1a; border: 1px solid <?= $farbe ?>; border-radius: 8px; padding: 6px 14px; margin-bottom: 10px;">
                            <span style="font-weight: bold; color: <?= $farbe ?>; font-size: 1.2rem;">
                                <?= htmlspecialchars($mpW) ?> : <?= htmlspecialchars($mpG) ?>
                            </span>
                            <?php if ($t['holz_wir'] !== null && $t['holz_gegner'] !== null): ?>
                                <span style="font-size: 0.8rem; color: #555;">
                                    (<?= (int) $t['holz_wir'] ?> : <?= (int) $t['holz_gegner'] ?> Holz)
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="termin-extra-info"
                        style="display: none; margin-top: 15px; padding-top: 15px; border-top: 1px solid #eee;">

                        <div style="font-size: 0.95rem; color: #555;">
                            <strong><i class="fa-solid fa-location-dot"></i> Ort:</strong>
                            <?php if ($t['heimspiel']): ?>
                                <?= htmlspecialchars($verein['strasse'] . ', ' . $verein['plz'] . ' ' . $verein['ort']) ?>
                                <a href="https://www.google.com/maps/search/?api=1&query=<?= urlencode($verein['strasse'] . ' ' . $verein['plz'] . ' ' . $verein['ort']) ?>"
                                    target="_blank" rel="noopener noreferrer"
                                    style="color: #3498db; margin-left: 10px; text-decoration: none; font-weight: bold;">
                                    <i class="fa-solid fa-map-location-dot"></i> Maps
                                </a>
                            <?php else: ?>
                                <?= htmlspecialchars($t['strasse'] . ", " . $t['plz'] . " " . $t['gegner_ort']) ?>
                                <a href="https://www.google.com/maps/search/?api=1&query=<?= urlencode($t['strasse'] . " " . $t['plz'] . " " . $t['gegner_ort']) ?>"
                                    target="_blank" rel="noopener noreferrer"
                                    style="color: #3498db; margin-left: 10px; text-decoration: none; font-weight: bold;">
                                    <i class="fa-solid fa-map-location-dot"></i> Maps
                                </a>
                                <?php if (!empty($t['bahnen'])): ?>
                                    <span style="margin-left: 10px; color: #e67e22;"><i class="fa-solid fa-bowling-ball"></i>
                                        Bahnen: <?= htmlspecialchars($t['bahnen']) ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>

                        <p style="font-size: 0.95rem; margin-top: 8px; color: #555;">
                            <strong><i class="fa-solid fa-play"></i> Spielbeginn:</strong>
                            <?= $t['uhrzeit'] ? date("H:i", strtotime($t['uhrzeit'])) . ' Uhr' : 'Noch nicht bekannt' ?>
                        </p>

                        <?php
                        // Treffpunkt: bei Heimspielen immer 30 Min. vor Spielbeginn (sofern
                        // Uhrzeit bekannt), ein manuell gesetzter Treffpunkt hat Vorrang.
                        // Bei Auswärtsspielen wie bisher: nur wenn hinterlegt.
                        $treffpunkt_zeit_anzeige = $t['treffpunkt_zeit'] ? date("H:i", strtotime($t['treffpunkt_zeit'])) : '';
                        if ($t['heimspiel'] && !$treffpunkt_zeit_anzeige && $t['uhrzeit']) {
                            $treffpunkt_zeit_anzeige = date("H:i", strtotime($t['uhrzeit']) - 30 * 60);
                        }
                        $treffpunkt_ort_anzeige = $t['heimspiel'] ? '' : ($t['treffpunkt_ort'] ?? '');
                        ?>
                        <?php if ($treffpunkt_zeit_anzeige || $treffpunkt_ort_anzeige): ?>
                            <p style="font-size: 0.95rem; margin-top: 8px; color: #555;">
                                <strong><i class="fa-solid fa-handshake"></i> Treffpunkt:</strong>
                                <?= $treffpunkt_zeit_anzeige ? htmlspecialchars($treffpunkt_zeit_anzeige) . ' Uhr' : '' ?>
                                <?= ($treffpunkt_zeit_anzeige && $treffpunkt_ort_anzeige) ? ' - ' : '' ?>
                                <?= $treffpunkt_ort_anzeige ? htmlspecialchars($treffpunkt_ort_anzeige) : '' ?>
                                <?php if ($t['heimspiel']): ?>
                                    <span style="color: #999;">(Vereinsheim)</span>
                                <?php endif; ?>
                            </p>
                        <?php endif; ?>

                        <button onclick="toggleAufstellung(<?= $t['id'] ?>)" class="btn btn-primary btn-sm"
                            style="margin-top: 15px;">
                            <i class="fa-solid fa-users-viewfinder"></i> Kader anzeigen
                        </button>
                    </div>

                <?php else: ?>
                    <h3 style="margin-bottom: 5px; font-size: 1.4rem;">
                        <?= htmlspecialchars($t['titel'] ?: ($t['veranstaltungsart'] ?? '')) ?>
                    </h3>
                    <?php if (!empty($t['veranstaltungsart'])): ?>
                        <p
                            style="color: #3498db; font-weight: bold; text-transform: uppercase; font-size: 0.85rem; margin-bottom: 10px;">
                            <i class="fa-solid fa-tag"></i> <?= htmlspecialchars($t['veranstaltungsart']) ?>
                        </p>
                    <?php endif; ?>

                    <div class="termin-extra-info"
                        style="display: none; margin-top: 15px; padding-top: 15px; border-top: 1px solid #eee;">
                        <?php if (!empty($t['beschreibung'])): ?>
                            <p style="margin-bottom: 10px; color: #555;">
                                <?= nl2br(htmlspecialchars($t['beschreibung'])) ?>
                            </p>
                        <?php endif; ?>
                        <p style="font-size: 0.95rem; color: #555;">
                            <strong><i class="fa-solid fa-location-dot"></i> Ort/Treffpunkt:</strong>
                            <?= htmlspecialchars($t['ort'] ?? 'Kein Ort angegeben') ?>
                        </p>
                    </div>
                <?php endif; ?>

                <button type="button" class="btn btn-secondary btn-sm" onclick="toggleTerminDetails(this)"
                    style="margin-top: 15px;">
                    <i class="fa-solid fa-chevron-down"></i> Mehr erfahren
                </button>
            </div>
        </div>

        <?php if ($t['typ'] === 'spiel'): ?>
            <div id="aufstellung-<?= $t['id'] ?>" class="termin-aufstellung-box"
                style="display:none; margin-top: 25px; padding-top: 20px; border-top: 1px dashed #ccc;">
                <h4 class="termin-aufstellung-title" style="text-align: center; margin-bottom: 20px; color: #333;">
                    Kader für diesen Spieltag
                </h4>

                <div class="kader-grid">
                    <?php
                    $kader = [
                        'Stamm' => [$t['s1'], $t['s2'], $t['s3'], $t['s4'], $t['s5'], $t['s6']],
                        'Ersatz' => [$t['a1'], $t['a2'], $t['a3']]
                    ];

                    foreach ($kader as $gruppe => $ids):
                        foreach ($ids as $s_id):
                            $s = getSpielerInfo($s_id, $pdo);
                            if (!$s)
                                continue; // Wenn ID leer oder 0 ist, überspringen
                            ?>
                            <div class="spieler-card">
                                <div class="spieler-avatar">
                                    <img src="<?= !empty($s['profilbild']) ? '/assets/img/mitglieder/' . htmlspecialchars($s['profilbild']) : '/assets/img/mitglieder/default-user.png' ?>"
                                        alt="Profilbild von <?= htmlspecialchars(trim(($s['vorname'] ?? '') . ' ' . ($s['nachname'] ?? ''))) ?>" width="80" height="80" loading="lazy">
                                    <?php if ($s_id == $t['spielfuehrer_id']): ?>
                                        <div title="Spielführer" class="spielfuehrer-badge">
                                            <i class="fa-solid fa-star"></i>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="spieler-name-label"
                                    style="font-weight: bold; font-size: 0.9rem; color: #333; line-height: 1.2;">
                                    <?= htmlspecialchars($s['vorname']) ?><br>
                                    <?= htmlspecialchars($s['nachname']) ?>
                                </div>
                            </div>
                        <?php endforeach;
                    endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

    </article>
    <?php
}
?>

<noscript>
    <style>
        #archiv-body { display: block !important; }
        .termin-cards > .content-tile { display: block !important; }
        .mehr-wrap, #archiv-toggle { display: none !important; }
    </style>
</noscript>

<main>
    <div style="display: flex; align-items: baseline; gap: 15px; flex-wrap: wrap;">
        <h2 style="margin-right: auto;">Termine &amp; Spieltage</h2>
        <?php if (count($saisons) > 1): ?>
            <form method="get" style="margin: 0;">
                <select name="saison" class="form-control" style="width: auto; display: inline-block;"
                    onchange="this.form.submit()">
                    <?php foreach ($saisons as $s): ?>
                        <option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === $filterSaisonId ? 'selected' : '' ?>>
                            Saison <?= htmlspecialchars($s['label']) ?><?= !empty($s['ist_aktuell']) ? ' (aktuell)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                    <option value="alle" <?= $filterSaisonId === null ? 'selected' : '' ?>>Alle Saisons</option>
                </select>
                <noscript><button type="submit" class="btn btn-sm btn-secondary">anzeigen</button></noscript>
            </form>
        <?php endif; ?>
    </div>

    <p style="margin: -5px 0 20px; font-size: 0.9rem;">
        <a href="/pages/termine/ical.php" style="color: var(--sidebar-color); text-decoration: none;">
            <i class="fa-regular fa-calendar-plus"></i> Alle Termine im Kalender abonnieren (iCal)
        </a>
    </p>

    <?php if ($anstehende): ?>
        <div class="termine-liste" data-chunk="<?= $chunk ?>">
            <div class="termin-cards">
                <?php foreach ($anstehende as $t)
                    renderTerminCard($t, $pdo); ?>
            </div>
            <div class="mehr-wrap" style="text-align: center; margin-top: 20px;">
                <button type="button" class="btn btn-secondary mehr-btn">Mehr anzeigen</button>
            </div>
        </div>
    <?php else: ?>
        <p class="content-tile" style="text-align: center; color: #555;">
            Aktuell sind keine anstehenden Termine eingetragen.
        </p>
    <?php endif; ?>

    <?php if ($archiv): ?>
        <h2 id="archiv" style="margin-top: 45px;">
            <i class="fa-solid fa-box-archive"></i> Archiv
        </h2>

        <div style="margin-bottom: 20px;">
            <button type="button" id="archiv-toggle" class="btn btn-secondary" aria-expanded="false">
                <i class="fa-solid fa-chevron-down"></i> Archiv anzeigen (<?= count($archiv) ?> Termine)
            </button>
        </div>

        <div id="archiv-body" class="termine-liste" data-chunk="<?= $chunk ?>" style="display: none;">
            <div class="termin-cards">
                <?php foreach ($archiv as $t)
                    renderTerminCard($t, $pdo); ?>
            </div>
            <div class="mehr-wrap" style="text-align: center; margin-top: 20px;">
                <button type="button" class="btn btn-secondary mehr-btn">Mehr anzeigen</button>
            </div>
        </div>
    <?php endif; ?>
</main>

<script>
    // "Mehr anzeigen": pro Liste initial data-chunk Karten zeigen, je Klick weitere data-chunk
    document.querySelectorAll('.termine-liste[data-chunk]').forEach(function (liste) {
        var step = parseInt(liste.getAttribute('data-chunk'), 10) || 5;
        var cards = Array.prototype.slice.call(liste.querySelectorAll('.termin-cards > .content-tile'));
        var wrap = liste.querySelector('.mehr-wrap');
        var btn = wrap ? wrap.querySelector('.mehr-btn') : null;
        var shown = step;

        function render() {
            cards.forEach(function (el, i) { el.style.display = i < shown ? '' : 'none'; });
            var rest = cards.length - shown;
            if (wrap) wrap.style.display = rest > 0 ? '' : 'none';
            if (btn && rest > 0) btn.textContent = 'Mehr anzeigen (' + Math.min(step, rest) + ' weitere)';
        }
        if (btn) btn.addEventListener('click', function () { shown += step; render(); });
        render();
    });

    // Archiv ein-/ausklappen
    (function () {
        var toggle = document.getElementById('archiv-toggle');
        var body = document.getElementById('archiv-body');
        if (!toggle || !body) return;
        toggle.addEventListener('click', function () {
            var open = body.style.display === 'none';
            body.style.display = open ? '' : 'none';
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            toggle.innerHTML = open
                ? '<i class="fa-solid fa-chevron-up"></i> Archiv ausblenden'
                : '<i class="fa-solid fa-chevron-down"></i> Archiv anzeigen (<?= count($archiv) ?> Termine)';
        });
    })();

    function toggleAufstellung(id) {
        // Ein kleiner jQuery-Trick für weiches Ein-/Ausblenden (da wir jQuery ja im Header haben!)
        $('#aufstellung-' + id).slideToggle(300);
    }

    function toggleTerminDetails(btn) {
        const $extra = $(btn).siblings('.termin-extra-info');
        $extra.slideToggle(300, function () {
            if ($extra.is(':visible')) {
                $(btn).html('<i class="fa-solid fa-chevron-up"></i> Weniger anzeigen');
            } else {
                $(btn).html('<i class="fa-solid fa-chevron-down"></i> Mehr erfahren');
                // Schließe den Kader direkt mit, wenn die Details eingeklappt werden
                $(btn).closest('.content-tile').find('div[id^="aufstellung-"]').slideUp(300);
            }
        });
    }
</script>

<?php require_once __DIR__ . '/../../templates/footer.php'; ?>
