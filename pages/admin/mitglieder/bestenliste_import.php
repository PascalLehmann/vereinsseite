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
$isAdmin = !empty($perms['admin']);
$canBestleistungen = $isAdmin || !empty($perms['mitglieder_bestleistungen']);
if (!$canBestleistungen) {
    die("Zugriff verweigert: Du hast nicht die nötigen Rechte für diese Seite.");
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../saison_helper.php';
require_once __DIR__ . '/../../../sportwinner_helper.php';
require_once __DIR__ . '/../../../saison_bestenliste_helper.php';
require_once __DIR__ . '/../../../mannschaftsrekord_helper.php';
$vereinInfo = require __DIR__ . '/../../../verein_info.php';

// --- Saisonbestenliste + Mannschaftsrekorde sofort aus Sportwinner aktualisieren ---
$refreshInfo = null;
if (($_POST['action'] ?? '') === 'refresh_saison') {
    csrf_verify();
    $ligenInfo = null;
    $rows = refreshSaisonBestenliste($pdo, true, $ligenInfo);
    $aktS = bl_aktuelle_saison($pdo);
    $mr = mr_import($pdo, !empty($_POST['voll']), 100);
    $refreshInfo = [
        'anzahl' => count($rows),
        'label'  => $aktS['label'] ?? '?',
        'stand'  => $aktS ? bl_cache_stand($pdo, (int) $aktS['id']) : null,
        'ok'     => $aktS && !empty($aktS['sw_saison_id']),
        'liga'   => $ligenInfo,
        'mr'     => $mr,
        'rekorde' => mr_rekorde($pdo),
    ];
}

$WURF = 120; // Liga-Automatik nur für 120-Wurf
$MIN_VOLLSPIEL = 380; // darunter = mutmaßliches Teilspiel/Einwechslung (60 Wurf), zählt nicht automatisch
$UNSER_TEAM_REGEX = '/eisingen|n[üu]{1,2}nerkiller|9\s?killer/i';

$error = '';
$hinweis = '';
$summary = null;
$step = 1;

// --- Datenquellen für Schritt 1 -------------------------------------------------
$saisons = getSaisons($pdo);
$spielberichte = $pdo->query("
    SELECT n.id, n.titel, n.sw_spieltag, n.sw_saison_id, n.erstellt_am,
           (sb.news_id IS NOT NULL) AS has_cache
    FROM news n
    LEFT JOIN news_spielberichte sb ON sb.news_id = n.id
    WHERE n.is_spielbericht = 1 AND n.is_deleted = 0
    ORDER BY n.erstellt_am DESC
")->fetchAll(PDO::FETCH_ASSOC);

/** "So. 19.04.2026" / "19.04.2026" -> "2026-04-19" (oder null) */
function sse_parse_datum(?string $raw): ?string
{
    if (!$raw) return null;
    if (preg_match('/(\d{1,2})\.(\d{1,2})\.(\d{4})/', $raw, $m)) {
        return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    }
    return null;
}

/** Alle nicht ausgeschiedenen Mitglieder für das Namens-Matching. */
$mitglieder = $pdo->query("
    SELECT id, vorname, nachname, best_{$WURF}_wert AS best_wert
    FROM mitglieder
    WHERE status <> 'ausgeschieden'
    ORDER BY nachname, vorname
")->fetchAll(PDO::FETCH_ASSOC);

/** Besten Mitglieds-Treffer für einen Sportwinner-Namen finden. */
function sse_best_match(string $swName, array $mitglieder): array
{
    $bestId = 0;
    $bestScore = 0;
    foreach ($mitglieder as $m) {
        $sc = swNameMatchScore($swName, (string) $m['vorname'], (string) $m['nachname']);
        if ($sc > $bestScore) {
            $bestScore = $sc;
            $bestId = (int) $m['id'];
        }
    }
    return ['id' => $bestId, 'score' => $bestScore];
}

/**
 * Lädt Spielbericht + ermittelt unsere Spieler mit 120-Wurf-Holz.
 * @return array{ok:bool,msg:string,rows:array,datum:?string,gegner:string,heimspiel:int,spieltag:int}
 */
function sse_lade_vorschau(PDO $pdo, int $newsId, string $teamRegex): array
{
    $res = ['ok' => false, 'msg' => '', 'rows' => [], 'datum' => null, 'gegner' => '', 'heimspiel' => 0,
        'spieltag' => 0, 'ergebnis' => null];

    $stmt = $pdo->prepare("SELECT n.sw_spieltag, sb.* FROM news n
                           LEFT JOIN news_spielberichte sb ON sb.news_id = n.id
                           WHERE n.id = ?");
    $stmt->execute([$newsId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        $res['msg'] = "Der gewählte Artikel wurde nicht gefunden.";
        return $res;
    }
    $res['spieltag'] = (int) $row['sw_spieltag'];

    if (empty($row['news_id'])) {
        $res['msg'] = "Für diesen Artikel sind noch keine Spieldaten zwischengespeichert. "
            . "Bitte den Spielbericht einmal öffentlich aufrufen (Menü → News), damit die "
            . "Sportwinner-Daten geladen werden, danach hier erneut versuchen.";
        return $res;
    }

    $is120 = (bool) $row['is120Wurf'];
    if (!$is120) {
        $res['msg'] = "Dieser Spielbericht ist kein 120-Wurf-Spiel. Die automatische Übernahme "
            . "ist nur für 120-Wurf-Ligaspiele vorgesehen – bitte solche Bestwerte manuell im "
            . "Mitglieder-Formular pflegen.";
        return $res;
    }

    $data = json_decode((string) $row['spielbericht_data'], true);
    if (!is_array($data) || !$data) {
        $res['msg'] = "Die zwischengespeicherten Spieldaten konnten nicht gelesen werden.";
        return $res;
    }

    $heim = (string) $row['heim'];
    $gast = (string) $row['gast'];
    $wirSindHeim = (bool) preg_match($teamRegex, $heim);
    $wirSindGast = (bool) preg_match($teamRegex, $gast);
    if (!$wirSindHeim && !$wirSindGast) {
        $res['msg'] = "In diesem Spielbericht konnte unsere Mannschaft nicht eindeutig einer "
            . "Seite zugeordnet werden (Heim: " . htmlspecialchars($heim) . " / Gast: "
            . htmlspecialchars($gast) . ").";
        return $res;
    }
    $unsereSeite = $wirSindHeim ? 'heim' : 'gast';

    $res['heimspiel'] = $wirSindHeim ? 1 : 0;
    $res['gegner'] = trim($wirSindHeim ? $gast : $heim);
    $res['datum'] = sse_parse_datum($row['datum'] ?? null);

    // Mannschaftsergebnis (aus unserer Sicht) für die Termin-Ergebnis-Box
    $mpUns = $wirSindHeim ? $row['punkte_heim'] : $row['punkte_gast'];
    $mpGeg = $wirSindHeim ? $row['punkte_gast'] : $row['punkte_heim'];
    $holzUns = $wirSindHeim ? $row['holz_heim'] : $row['holz_gast'];
    $holzGeg = $wirSindHeim ? $row['holz_gast'] : $row['holz_heim'];
    if (is_numeric($mpUns) && is_numeric($mpGeg) && (int) $holzUns > 0 && (int) $holzGeg > 0) {
        $res['ergebnis'] = [
            'mp_wir' => (float) $mpUns, 'mp_gegner' => (float) $mpGeg,
            'holz_wir' => (int) $holzUns, 'holz_gegner' => (int) $holzGeg,
        ];
    }

    $alle = parseSpielberichtSpieler($data, true);
    $unsere = [];
    foreach ($alle as $e) {
        if ($e['seite'] === $unsereSeite) {
            // Bei Ein-/Auswechslung kann ein Name doppelt auftauchen -> besten Holzwert behalten
            $key = mb_strtolower($e['name']);
            if (!isset($unsere[$key]) || $e['holz'] > $unsere[$key]['holz']) {
                $unsere[$key] = $e;
            }
        }
    }
    $res['rows'] = array_values($unsere);
    if (!$res['rows']) {
        $res['msg'] = "Im Spielbericht wurden keine Spielerzeilen für unsere Mannschaft gefunden.";
        return $res;
    }

    $res['ok'] = true;
    return $res;
}

// --- Schritt 3: Import schreiben ---------------------------------------------
if (($_POST['action'] ?? '') === 'import') {
    csrf_verify();
    $saisonId = (int) ($_POST['saison_id'] ?? 0);
    $spieltag = (int) ($_POST['sw_spieltag'] ?? 0);
    $rows = $_POST['row'] ?? [];

    if (!$saisonId || !$spieltag || !is_array($rows)) {
        $error = "Unvollständige Import-Daten – bitte erneut versuchen.";
    } else {
        $updAllTime = $pdo->prepare(
            "UPDATE mitglieder
                SET best_{$WURF}_wert = :wert, best_{$WURF}_datum = :datum, best_{$WURF}_ort = :ort
              WHERE id = :id
                AND (best_{$WURF}_wert IS NULL OR best_{$WURF}_wert < :wert2)"
        );
        $insSaison = $pdo->prepare(
            "INSERT INTO spieler_saison_ergebnisse
                (mitglied_id, saison_id, sw_spieltag, spiel_datum, gegner, heimspiel, holz, wurf, quelle)
             VALUES (:mid, :sid, :spieltag, :datum, :gegner, :heimspiel, :holz, {$WURF}, 'sportwinner')
             ON DUPLICATE KEY UPDATE
                holz = VALUES(holz), spiel_datum = VALUES(spiel_datum),
                gegner = VALUES(gegner), heimspiel = VALUES(heimspiel),
                erfasst_am = CURRENT_TIMESTAMP"
        );

        $nAllTime = 0;
        $nAllTimeSkip = 0;
        $nSaison = 0;
        $nOhneZuordnung = 0;

        foreach ($rows as $r) {
            $mid = (int) ($r['mitglied_id'] ?? 0);
            $holz = (int) ($r['holz'] ?? 0);
            if ($holz <= 0) {
                continue;
            }
            if (!$mid) {
                $nOhneZuordnung++;
                continue;
            }
            $datum = !empty($r['datum']) ? $r['datum'] : null;
            $gegner = trim((string) ($r['gegner'] ?? '')) ?: null;
            $heimspiel = isset($r['heimspiel']) && $r['heimspiel'] !== '' ? (int) $r['heimspiel'] : null;
            $ort = trim((string) ($r['ort'] ?? '')) ?: null;

            if (!empty($r['alltime'])) {
                $updAllTime->execute([
                    ':wert' => $holz, ':datum' => $datum, ':ort' => $ort,
                    ':id' => $mid, ':wert2' => $holz,
                ]);
                if ($updAllTime->rowCount() > 0) {
                    $nAllTime++;
                } else {
                    $nAllTimeSkip++;
                }
            }

            if (!empty($r['saison'])) {
                $insSaison->execute([
                    ':mid' => $mid, ':sid' => $saisonId, ':spieltag' => $spieltag,
                    ':datum' => $datum, ':gegner' => $gegner, ':heimspiel' => $heimspiel,
                    ':holz' => $holz,
                ]);
                $nSaison++;
            }
        }

        // Mannschaftsergebnis am Ligaspiel-Termin eintragen (optional)
        $terminErgebnis = false;
        if (!empty($_POST['termin_ergebnis']) && (int) ($_POST['termin_id'] ?? 0) > 0) {
            $tu = $pdo->prepare("UPDATE termine
                                    SET mp_wir = :mw, mp_gegner = :mg, holz_wir = :hw, holz_gegner = :hg
                                  WHERE id = :id AND typ = 'spiel' AND is_deleted = 0");
            $tu->execute([
                ':mw' => (float) ($_POST['erg_mp_wir'] ?? 0),
                ':mg' => (float) ($_POST['erg_mp_gegner'] ?? 0),
                ':hw' => (int) ($_POST['erg_holz_wir'] ?? 0),
                ':hg' => (int) ($_POST['erg_holz_gegner'] ?? 0),
                ':id' => (int) $_POST['termin_id'],
            ]);
            $terminErgebnis = $tu->rowCount() > 0;
        }

        $summary = [
            'alltime' => $nAllTime,
            'alltime_skip' => $nAllTimeSkip,
            'saison' => $nSaison,
            'ohne' => $nOhneZuordnung,
            'termin_ergebnis' => $terminErgebnis,
        ];
        $step = 4;
    }
}

// --- Schritt 2: Vorschau aufbauen ------------------------------------------
$vorschau = null;
$selNewsId = (int) ($_POST['news_id'] ?? 0);
$selSaisonId = (int) ($_POST['saison_id'] ?? 0);

if ($step !== 4 && ($_POST['action'] ?? '') === 'vorschau') {
    if (!$selNewsId) {
        $error = "Bitte einen Spielbericht auswählen.";
    } else {
        $v = sse_lade_vorschau($pdo, $selNewsId, $UNSER_TEAM_REGEX);
        if (!$v['ok']) {
            $error = $v['msg'];
        } else {
            if (!$selSaisonId) {
                $selSaisonId = getAktuelleSaisonId($pdo) ?? 0;
            }
            // Spieler-Zeilen mit Match + Rekord-Prüfung anreichern
            $mById = [];
            foreach ($mitglieder as $m) {
                $mById[(int) $m['id']] = $m;
            }
            $ort = $v['heimspiel'] ? trim(($vereinInfo['ort'] ?? '')) : $v['gegner'];
            $prepared = [];
            foreach ($v['rows'] as $e) {
                $match = sse_best_match($e['name'], $mitglieder);
                $mid = $match['id'];
                $currentBest = $mid && isset($mById[$mid]) ? (int) ($mById[$mid]['best_wert'] ?? 0) : 0;
                $vollspiel = $e['holz'] >= $MIN_VOLLSPIEL;
                $istRekord = $mid && $vollspiel && $e['holz'] > $currentBest;
                $prepared[] = [
                    'sw_name' => $e['name'],
                    'holz' => $e['holz'],
                    'mid' => $mid,
                    'score' => $match['score'],
                    'current_best' => $currentBest,
                    'vollspiel' => $vollspiel,
                    'ist_rekord' => $istRekord,
                    'ort' => $ort,
                ];
            }
            // Passenden Ligaspiel-Termin für die Ergebnis-Übernahme suchen
            $termin = null;
            if ($v['ergebnis'] && $selSaisonId && $v['spieltag']) {
                $tStmt = $pdo->prepare("SELECT id, titel, heimspiel, mp_wir, mp_gegner, holz_wir, holz_gegner
                                        FROM termine
                                        WHERE typ = 'spiel' AND is_deleted = 0
                                          AND saison_id = :sid AND sw_spieltag = :spt
                                        ORDER BY termin_datum LIMIT 1");
                $tStmt->execute([':sid' => $selSaisonId, ':spt' => $v['spieltag']]);
                $termin = $tStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            }

            $vorschau = [
                'news_id' => $selNewsId,
                'saison_id' => $selSaisonId,
                'spieltag' => $v['spieltag'],
                'datum' => $v['datum'],
                'gegner' => $v['gegner'],
                'heimspiel' => $v['heimspiel'],
                'rows' => $prepared,
                'ergebnis' => $v['ergebnis'],
                'termin' => $termin,
            ];
            $step = 2;
        }
    }
}

$pageTitle = "Bestenlisten-Import";
require_once __DIR__ . '/../../../templates/header.php';
require_once __DIR__ . '/../../../templates/navigation.php';
?>

<main>
    <h2>Bestenlisten-Import (Sportwinner)</h2>
    <div class="action-bar"><a href="../dashboard.php" class="btn btn-secondary">&larr; Zurück zum Dashboard</a></div>

    <div class="content-tile" style="max-width: 800px; border-left: 4px solid #3498db;">
        <p style="margin-top: 0;">
            Die <strong>Saisonbestenliste</strong> (Ø&nbsp;Holz und bestes Einzelergebnis je Spieler)
            wird <strong>automatisch</strong> aus Sportwinner aktualisiert &ndash; wöchentlich
            montags im Zeitraum 01.09.&ndash;01.05. Dabei werden <strong>alle Ligen</strong> der Saison
            durchsucht, nicht nur eine: Spielt jemand in mehreren Mannschaften, zählen alle Spiele und
            das beste Einzelergebnis aus allen Ligen. Angezeigt werden nur aktive und passive Mitglieder.
            Zurückliegende Saisons liegen fest hinterlegt.
        </p>
        <p>
            Beim Import werden außerdem <strong>Heim- und Auswärtsrekord</strong> der Mannschaften über
            <strong>alle Saisons</strong> ausgewertet. Der erste Lauf braucht dafür etwas länger (alle
            Saisons und Ligen werden einmal durchsucht), danach werden nur noch neue Spiele geladen.
        </p>
        <p style="margin-bottom: 10px;">
            Der Dialog darunter dient der Übernahme des <strong>Mannschaftsergebnisses</strong> in den
            Ligaspiel-Termin sowie als manueller Notnagel für die All-Time-Bestwerte.
        </p>
        <form method="POST" style="margin: 0;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="refresh_saison">
            <button type="submit" class="btn btn-secondary btn-sm">
                <i class="fa-solid fa-rotate"></i> Saisonbestenliste &amp; Mannschaftsrekorde jetzt aus Sportwinner aktualisieren
            </button>
            <label style="display: block; margin-top: 8px; font-size: 0.85rem; color: #666; cursor: pointer;">
                <input type="checkbox" name="voll" value="1">
                Alle zurückliegenden Saisons komplett neu abgleichen (dauert länger)
            </label>
        </form>
        <?php if ($refreshInfo): ?>
            <?php $mr = $refreshInfo['mr']; $li = $refreshInfo['liga']; ?>
            <div style="margin-top: 12px; padding: 10px 14px; border-radius: 4px;
                        background: <?= $refreshInfo['ok'] ? '#d4edda' : '#fff3cd' ?>;
                        border: 1px solid <?= $refreshInfo['ok'] ? '#c3e6cb' : '#ffeeba' ?>;">
                <?php if ($refreshInfo['ok']): ?>
                    <strong>Saisonbestenliste <?= htmlspecialchars($refreshInfo['label']) ?>:</strong>
                    <?= (int) $refreshInfo['anzahl'] ?> Spieler aus
                    <?= (int) $li['ligen'] ?> durchsuchten Ligen
                    <?php if (!empty($li['ligen_mit_spielern'])): ?>
                        (Treffer in: <?= swH(implode(', ', $li['ligen_mit_spielern'])) ?>)
                    <?php endif; ?>.
                    <?php if ($refreshInfo['stand']): ?>
                        Stand: <?= date('d.m.Y H:i', strtotime($refreshInfo['stand'])) ?> Uhr.
                    <?php endif; ?>
                    <?php if ((int) $li['all_time'] > 0): ?>
                        <?= (int) $li['all_time'] ?> neue All-Time-Bestwert(e) (120 Wurf) übernommen.
                    <?php endif; ?>
                    <?php if (!empty($li['api_fehler'])): ?>
                        <div style="color: #b45309;">&#9888; Sportwinner war nicht erreichbar &ndash; der bisherige Stand wurde behalten.</div>
                    <?php elseif (!empty($li['abgebrochen'])): ?>
                        <div style="color: #b45309;">&#9888; Zeitlimit erreicht &ndash; der bisherige Stand wurde behalten. Bitte erneut ausführen.</div>
                    <?php endif; ?>
                <?php else: ?>
                    Für die aktuelle Saison ist noch keine Sportwinner-Saison hinterlegt
                    (<code>saisons.sw_saison_id</code>) &ndash; bitte zuerst setzen.
                <?php endif; ?>

                <div style="margin-top: 8px;">
                    <strong>Mannschaftsrekorde:</strong>
                    <?php if (!$mr['ok']): ?>
                        <span style="color: #b45309;"><?= htmlspecialchars($mr['fehler']) ?></span>
                    <?php else: ?>
                        <?= (int) $mr['saisons'] ?> Saison(en) durchsucht
                        (<?= (int) $mr['saisons_uebersprungen'] ?> bereits vollständig erfasst),
                        <?= (int) $mr['spiele'] ?> Spiele der eigenen Mannschaften geprüft,
                        <strong><?= (int) $mr['neu'] ?> neu erfasst</strong>.
                        <?php if ($mr['abgebrochen']): ?>
                            <div style="color: #b45309;">&#9888; Zeitlimit erreicht &ndash; bitte erneut ausführen, der nächste Lauf macht weiter.</div>
                        <?php endif; ?>
                        <?php if ($mr['holz_fehler']): ?>
                            <div style="color: #b45309;">&#9888; Die Spielerdetails waren nicht abrufbar
                                (<?= (int) $mr['ohne_holz'] ?> Spiele ohne Holz). Vermutlich ist der Fingerprint
                                <code>data/sw_thumbmark.json</code> abgelaufen.</div>
                        <?php elseif ($mr['ohne_holz'] > 0): ?>
                            <div style="color: #666;"><?= (int) $mr['ohne_holz'] ?> Spiele ohne Holz-Details bei Sportwinner (werden später erneut versucht).</div>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php foreach (['heim' => 'Heim-Rekord', 'auswaerts' => 'Auswärts-Rekord'] as $k => $titel): ?>
                        <?php $rk = $refreshInfo['rekorde'][$k]; ?>
                        <div>
                            <?= $titel ?>:
                            <?php if ($rk): ?>
                                <strong><?= (int) $rk['holz'] ?> Holz</strong> gegen <?= swH($rk['gegner']) ?>
                                <?= $rk['datum'] ? '(' . date('d.m.Y', strtotime($rk['datum'])) . ')' : '' ?>
                            <?php else: ?>
                                noch kein Spiel erfasst
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($error): ?>
        <div class="content-tile alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($step === 4 && $summary): ?>
        <div class="content-tile" style="max-width: 800px;">
            <div style="color: #155724; background: #d4edda; border: 1px solid #c3e6cb; padding: 15px; border-radius: 4px; font-weight: bold; margin-bottom: 15px;">
                Import abgeschlossen.
            </div>
            <ul style="line-height: 1.8;">
                <li><strong><?= (int) $summary['alltime'] ?></strong> All-Time-Bestwerte aktualisiert
                    <?php if ($summary['alltime_skip'] > 0): ?>
                        <span style="color:#666;">(<?= (int) $summary['alltime_skip'] ?>&times; kein neuer Rekord – unverändert gelassen)</span>
                    <?php endif; ?>
                </li>
                <li><strong><?= (int) $summary['saison'] ?></strong> Saison-Ergebnisse erfasst / aktualisiert</li>
                <?php if (!empty($summary['termin_ergebnis'])): ?>
                    <li>Mannschaftsergebnis am Ligaspiel-Termin eingetragen</li>
                <?php endif; ?>
                <?php if ($summary['ohne'] > 0): ?>
                    <li style="color:#b45309;"><strong><?= (int) $summary['ohne'] ?></strong> Spieler ohne Mitglieds-Zuordnung übersprungen</li>
                <?php endif; ?>
            </ul>
            <div style="margin-top: 15px; display: flex; gap: 10px;">
                <a href="bestenliste_import.php" class="btn btn-primary">Weiteren Spieltag importieren</a>
                <a href="/pages/verein/bestenliste.php" class="btn btn-secondary">Zur Bestenliste</a>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($step === 1 || ($step !== 4 && !$vorschau)): ?>
        <div class="content-tile" style="max-width: 800px;">
            <h3>1. Spielbericht auswählen</h3>
            <p style="color:#666; margin-bottom:15px;">
                Grundlage ist ein bereits angelegter <strong>Spielbericht-Artikel</strong>. Die
                Spielerergebnisse werden aus den zu diesem Artikel gespeicherten Sportwinner-Daten gelesen.
            </p>
            <?php if (empty($spielberichte)): ?>
                <div class="alert-error">Es sind noch keine Spielbericht-Artikel vorhanden.</div>
            <?php else: ?>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="vorschau">
                    <div class="form-group">
                        <label>Spielbericht:</label>
                        <select name="news_id" class="form-control" required>
                            <option value="">-- Bitte wählen --</option>
                            <?php foreach ($spielberichte as $sb): ?>
                                <option value="<?= (int) $sb['id'] ?>" <?= $selNewsId === (int) $sb['id'] ? 'selected' : '' ?>>
                                    <?= $sb['sw_spieltag'] ? (int) $sb['sw_spieltag'] . '. Spieltag – ' : '' ?><?= htmlspecialchars($sb['titel']) ?><?= $sb['has_cache'] ? '' : ' (Daten noch nicht geladen)' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Interne Saison (für die Saisonbestenliste):</label>
                        <select name="saison_id" class="form-control" required>
                            <?php $defSaison = getAktuelleSaisonId($pdo);
                            foreach ($saisons as $s): ?>
                                <option value="<?= (int) $s['id'] ?>" <?= ($selSaisonId ?: $defSaison) == $s['id'] ? 'selected' : '' ?>>
                                    Saison <?= htmlspecialchars($s['label']) ?><?= !empty($s['ist_aktuell']) ? ' (aktuell)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%; padding:12px; font-size:1.05rem;">
                        <i class="fa-solid fa-magnifying-glass-chart"></i> Vorschau anzeigen
                    </button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($vorschau): ?>
        <div class="content-tile" style="overflow-x:auto;">
            <h3 style="margin-top:0;">
                2. Vorschau &amp; Bestätigung –
                <?= $vorschau['heimspiel'] ? 'Heimspiel' : 'Auswärtsspiel' ?> gegen
                <?= htmlspecialchars($vorschau['gegner']) ?>
                <?php if ($vorschau['datum']): ?>
                    <span style="color:#666; font-weight:normal;">(<?= date('d.m.Y', strtotime($vorschau['datum'])) ?>)</span>
                <?php endif; ?>
            </h3>
            <p style="color:#666; margin-bottom:15px;">
                <strong>All-Time-Bestwert</strong> wird nur überschrieben, wenn das gespielte
                Ergebnis <em>höher</em> ist als der gespeicherte Wert. <strong>Saison-Ergebnis</strong>
                trägt das Ergebnis dieses Spieltags in die Saisonbestenliste ein (bestehender Eintrag
                für denselben Spieltag wird ersetzt).
            </p>

            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="import">
                <input type="hidden" name="saison_id" value="<?= (int) $vorschau['saison_id'] ?>">
                <input type="hidden" name="sw_spieltag" value="<?= (int) $vorschau['spieltag'] ?>">

                <?php if ($vorschau['ergebnis']): ?>
                    <?php $erg = $vorschau['ergebnis']; $trm = $vorschau['termin']; ?>
                    <div style="background:#f3f4f6; border:1px solid #e5e7eb; border-radius:6px; padding:12px 15px; margin-bottom:18px;">
                        <label style="display:flex; align-items:center; gap:10px; cursor:<?= $trm ? 'pointer' : 'default' ?>;">
                            <input type="checkbox" name="termin_ergebnis" value="1" style="width:20px;height:20px;"
                                   <?= $trm ? 'checked' : 'disabled' ?>>
                            <span>
                                <strong>Mannschaftsergebnis am Ligaspiel-Termin eintragen:</strong>
                                <?= htmlspecialchars(number_format($erg['mp_wir'], 1, ',', '')) ?> :
                                <?= htmlspecialchars(number_format($erg['mp_gegner'], 1, ',', '')) ?> MP &nbsp;/&nbsp;
                                <?= (int) $erg['holz_wir'] ?> : <?= (int) $erg['holz_gegner'] ?> Holz
                            </span>
                        </label>
                        <div style="font-size:0.8rem; color:#666; margin-top:6px; margin-left:30px;">
                            <?php if ($trm): ?>
                                Termin: „<?= htmlspecialchars($trm['titel']) ?>"
                                <?php if ($trm['mp_wir'] !== null || $trm['holz_wir'] !== null): ?>
                                    – <span style="color:#b45309;">bereits ein Ergebnis hinterlegt, wird überschrieben</span>
                                <?php endif; ?>
                            <?php else: ?>
                                Kein passender Ligaspiel-Termin (Saison + Spieltag <?= (int) $vorschau['spieltag'] ?>) gefunden –
                                Ergebnis bitte manuell im Termin-Formular eintragen.
                            <?php endif; ?>
                        </div>
                        <input type="hidden" name="termin_id" value="<?= $trm ? (int) $trm['id'] : 0 ?>">
                        <input type="hidden" name="erg_mp_wir" value="<?= htmlspecialchars((string) $erg['mp_wir']) ?>">
                        <input type="hidden" name="erg_mp_gegner" value="<?= htmlspecialchars((string) $erg['mp_gegner']) ?>">
                        <input type="hidden" name="erg_holz_wir" value="<?= (int) $erg['holz_wir'] ?>">
                        <input type="hidden" name="erg_holz_gegner" value="<?= (int) $erg['holz_gegner'] ?>">
                    </div>
                <?php endif; ?>

                <table class="admin-table" style="font-size:0.9rem;">
                    <thead>
                        <tr>
                            <th>Sportwinner-Spieler</th>
                            <th>Mitglied</th>
                            <th style="text-align:center;">Gespielt</th>
                            <th style="text-align:center;">Bestwert aktuell</th>
                            <th style="text-align:center;">All-Time übernehmen</th>
                            <th style="text-align:center;">Saison-Ergebnis</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vorschau['rows'] as $i => $r): ?>
                            <tr>
                                <td>
                                    <?= htmlspecialchars($r['sw_name']) ?>
                                    <input type="hidden" name="row[<?= $i ?>][holz]" value="<?= (int) $r['holz'] ?>">
                                    <input type="hidden" name="row[<?= $i ?>][datum]" value="<?= htmlspecialchars((string) $vorschau['datum']) ?>">
                                    <input type="hidden" name="row[<?= $i ?>][gegner]" value="<?= htmlspecialchars($vorschau['gegner']) ?>">
                                    <input type="hidden" name="row[<?= $i ?>][heimspiel]" value="<?= (int) $vorschau['heimspiel'] ?>">
                                    <input type="hidden" name="row[<?= $i ?>][ort]" value="<?= htmlspecialchars((string) $r['ort']) ?>">
                                </td>
                                <td>
                                    <select name="row[<?= $i ?>][mitglied_id]" class="form-control"
                                            style="min-width:200px;<?= $r['score'] === 1 ? 'border-color:#f0ad4e;background:#fff8ec;' : ($r['score'] === 0 ? 'border-color:#dc3545;background:#fdf0f0;' : '') ?>">
                                        <option value="0">— keine Zuordnung —</option>
                                        <?php foreach ($mitglieder as $m): ?>
                                            <option value="<?= (int) $m['id'] ?>" <?= $r['mid'] === (int) $m['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($m['nachname'] . ', ' . $m['vorname']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if ($r['score'] === 1): ?>
                                        <div style="font-size:0.75rem; color:#b45309; margin-top:3px;">&#9888; automatische Zuordnung unsicher – bitte prüfen</div>
                                    <?php elseif ($r['score'] === 0): ?>
                                        <div style="font-size:0.75rem; color:#dc3545; margin-top:3px;">&#10007; kein Mitglied erkannt</div>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:center; font-weight:bold;"><?= (int) $r['holz'] ?></td>
                                <td style="text-align:center; color:#666;">
                                    <?= $r['mid'] ? ((int) $r['current_best'] ?: '–') : '' ?>
                                </td>
                                <td style="text-align:center;">
                                    <input type="checkbox" name="row[<?= $i ?>][alltime]" value="1"
                                           style="width:20px;height:20px;"
                                           <?= ($r['ist_rekord'] && $r['score'] === 2) ? 'checked' : '' ?>>
                                    <?php if (!$r['vollspiel']): ?>
                                        <div style="font-size:0.72rem; color:#b45309;">Teilspiel? (&lt; <?= (int) $MIN_VOLLSPIEL ?> Holz)</div>
                                    <?php elseif ($r['mid'] && !$r['ist_rekord']): ?>
                                        <div style="font-size:0.72rem; color:#999;">kein Rekord</div>
                                    <?php elseif ($r['ist_rekord'] && $r['score'] !== 2): ?>
                                        <div style="font-size:0.72rem; color:#b45309;">Rekord – Zuordnung prüfen</div>
                                    <?php elseif ($r['ist_rekord']): ?>
                                        <div style="font-size:0.72rem; color:#188038;">+<?= (int) $r['holz'] - (int) $r['current_best'] ?> Holz</div>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:center;">
                                    <input type="checkbox" name="row[<?= $i ?>][saison]" value="1"
                                           style="width:20px;height:20px;"
                                           <?= ($r['score'] === 2 && $r['vollspiel']) ? 'checked' : '' ?>>
                                    <?php if (!$r['vollspiel']): ?>
                                        <div style="font-size:0.72rem; color:#999;">Teilspiel</div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div style="margin-top:20px; display:flex; gap:10px;">
                    <button type="submit" class="btn btn-primary" style="padding:12px 24px; font-size:1.05rem;">
                        <i class="fa-solid fa-check"></i> Import bestätigen
                    </button>
                    <a href="bestenliste_import.php" class="btn btn-secondary">Abbrechen</a>
                </div>
            </form>
        </div>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../../../templates/footer.php'; ?>
