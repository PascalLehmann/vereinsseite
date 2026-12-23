<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli-server' ? '1' : '0');

require_once __DIR__ . '/../../db.php';
$verein = require __DIR__ . '/../../verein_info.php';

// Vereinsregister: VR 701398, Amtsgericht Mannheim
// (bestätigt am 2026-09-10 über das Gemeinsame Registerportal der Länder, handelsregister.de).
$registernummer = '701398';

$pageTitle = "Impressum";
require_once __DIR__ . '/../../templates/header.php';
require_once __DIR__ . '/../../templates/navigation.php';
?>

<style>
    .impressum-tile h3 {
        margin-top: 1.8em;
        margin-bottom: 0.4em;
    }

    .impressum-tile h3:first-of-type {
        margin-top: 1em;
    }
</style>

<main class="content">
    <div class="content-tile impressum-tile" style="max-width: 800px;">
        <h1>Impressum</h1>

        <h3>Angaben gemäß § 5 DDG</h3>
        <p>
            <strong><?= htmlspecialchars($verein['name']) ?></strong><br>
            <?= htmlspecialchars($verein['strasse']) ?><br>
            <?= htmlspecialchars($verein['plz'] . ' ' . $verein['ort']) ?>
        </p>

        <h3>Vertreten durch</h3>
        <p>
            Pascal Lehmann (1. Vorsitzender)
        </p>

        <h3>Kontakt</h3>
        <p>
            Telefon: <?= htmlspecialchars($verein['telefon']) ?><br>
            E-Mail: <a href="mailto:<?= htmlspecialchars($verein['email']) ?>"
                style="color: var(--sidebar-color); text-decoration: none;"><?= htmlspecialchars($verein['email']) ?></a>
        </p>

        <h3>Registereintrag</h3>
        <p>
            Eingetragen im Vereinsregister.<br>
            Registergericht: Amtsgericht Mannheim<br>
            Registernummer:
            <?= $registernummer !== '' ? 'VR ' . htmlspecialchars($registernummer) : '<em>wird nachgereicht</em>' ?>
        </p>

        <h3>Verantwortlich für den Inhalt nach § 18 Abs. 2 MStV</h3>
        <p>
            Pascal Lehmann<br>
            <?= htmlspecialchars($verein['strasse']) ?><br>
            <?= htmlspecialchars($verein['plz'] . ' ' . $verein['ort']) ?>
        </p>

        <h3>Haftung für Inhalte</h3>
        <p>
            Als Diensteanbieter sind wir gemäß § 7 Abs. 1 DDG für eigene Inhalte auf diesen Seiten nach den
            allgemeinen Gesetzen verantwortlich. Nach §§ 8 bis 10 DDG sind wir als Diensteanbieter jedoch nicht
            verpflichtet, übermittelte oder gespeicherte fremde Informationen zu überwachen oder nach Umständen zu
            forschen, die auf eine rechtswidrige Tätigkeit hinweisen. Verpflichtungen zur Entfernung oder Sperrung der
            Nutzung von Informationen nach den allgemeinen Gesetzen bleiben hiervon unberührt. Bei Bekanntwerden von
            entsprechenden Rechtsverletzungen werden wir diese Inhalte umgehend entfernen.
        </p>

        <h3>Haftung für Links</h3>
        <p>
            Unser Angebot enthält Links zu externen Websites Dritter, auf deren Inhalte wir keinen Einfluss haben.
            Deshalb können wir für diese fremden Inhalte auch keine Gewähr übernehmen. Für die Inhalte der verlinkten
            Seiten ist stets der jeweilige Anbieter oder Betreiber der Seiten verantwortlich. Bei Bekanntwerden von
            Rechtsverletzungen werden wir derartige Links umgehend entfernen.
        </p>

        <h3>Urheberrecht</h3>
        <p>
            Die durch die Seitenbetreiber erstellten Inhalte und Werke auf diesen Seiten unterliegen dem deutschen
            Urheberrecht. Die Vervielfältigung, Bearbeitung, Verbreitung und jede Art der Verwertung außerhalb der
            Grenzen des Urheberrechtes bedürfen der schriftlichen Zustimmung des jeweiligen Autors bzw. Erstellers.
        </p>

        <p style="margin-top: 25px; font-size: 0.85rem; color: #888;">
            Tabellen- und Spieldaten werden von
            <a href="https://blbk.sportwinner.de/" target="_blank" rel="noopener noreferrer"
                style="color: #888;">Sportwinner</a> bereitgestellt.
        </p>
    </div>
</main>
<?php
require_once __DIR__ . '/../../templates/footer.php';
?>
