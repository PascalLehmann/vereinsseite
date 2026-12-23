<?php
session_start();
// Fehlerberichterstattung für die Entwicklung
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli-server' ? '1' : '0');

// 1. DATENBANK EINBINDEN (2 Ebenen nach oben ins Hauptverzeichnis)
require_once __DIR__ . '/../../db.php';

// 2. LAYOUT EINBINDEN
require_once __DIR__ . '/../../templates/header.php';
require_once __DIR__ . '/../../templates/navigation.php';
?>

<main class="content">
    <h1>Datenschutzerklärung</h1>

    <h2>1. Datenschutz auf einen Blick</h2>
    <p>Die folgenden Hinweise geben einen einfachen Überblick darüber, was mit Ihren personenbezogenen Daten
        passiert, wenn Sie unsere Website besuchen.</p>

    <h2>2. Datenerfassung auf unserer Website</h2>
    <h3>Wer ist verantwortlich für die Datenerfassung auf dieser Website?</h3>
    <p>Die Datenverarbeitung auf dieser Website erfolgt durch den Websitebetreiber (siehe Impressum).</p>

    <h3>Wie erfassen wir Ihre Daten?</h3>
    <p>Ihre Daten werden zum einen dadurch erhoben, dass Sie uns diese mitteilen (z. B. durch ein
        Kontaktformular). Andere Daten werden automatisch beim Besuch der Website durch unsere IT-Systeme
        erfasst (z. B. IP-Adresse, Browser oder Uhrzeit des Seitenaufrufs).</p>

    <h2>3. Hosting (Netcup)</h2>
    <p>Wir hosten unsere Website bei der netcup GmbH, Daimlerstraße 25, 76185 Karlsruhe. Die personenbezogenen
        Daten, die auf dieser Website erfasst werden, werden auf den Servern des Hosters in Deutschland
        gespeichert. Dies erfolgt auf Grundlage von Art. 6 Abs. 1 lit. f DSGVO (berechtigtes Interesse an einer
        sicheren Bereitstellung der Webseite). Mit netcup besteht ein Vertrag zur Auftragsverarbeitung (AVV).</p>

    <h2>4. Server-Logfiles</h2>
    <p>Der Provider erhebt und speichert automatisch Informationen in sogenannten Server-Logfiles, die Ihr
        Browser automatisch übermittelt: Browsertyp und -version, verwendetes Betriebssystem, Referrer-URL,
        Hostname des zugreifenden Rechners, Uhrzeit der Serveranfrage und die IP-Adresse. Eine Zusammenführung
        dieser Daten mit anderen Datenquellen wird nicht vorgenommen. Rechtsgrundlage ist Art. 6 Abs. 1 lit. f
        DSGVO (berechtigtes Interesse an einem technisch fehlerfreien und sicheren Betrieb der Website). Die
        Logdaten werden nach kurzer Zeit gelöscht.</p>

    <h2>5. Cookies</h2>
    <p>Diese Website setzt nur ein einziges, technisch notwendiges Cookie: eine Sitzungskennung
        (Session-Cookie), die für den Login im internen Vereinsbereich und den Schutz von Formularen vor
        Missbrauch (CSRF) benötigt wird. Sie enthält keine personenbezogenen Inhalte, wird nach dem Schließen
        des Browsers gelöscht und nicht für Analyse- oder Werbezwecke verwendet. Es kommen keine Cookies von
        Drittanbietern zum Einsatz. Eine Einwilligung ist nach § 25 Abs. 2 TDDDG nicht erforderlich.</p>

    <h2>6. Externe Spieldaten (Sportwinner)</h2>
    <p>Tabellen-, Spielplan- und Ergebnisdaten stammen von Sportwinner (blbk.sportwinner.de). Diese Daten
        werden ausschließlich <strong>von unserem Server</strong> abgerufen und Ihnen dann über unsere Seite
        angezeigt. Ihr Browser baut dabei keine direkte Verbindung zu Sportwinner auf; Ihre IP-Adresse wird
        nicht an Sportwinner übermittelt. Alle Schriftarten, Skripte und Bilder unserer öffentlichen Seiten
        werden von unserem eigenen Server ausgeliefert – es werden keine Inhalte von Drittservern nachgeladen.</p>

    <h2>7. Ihre Rechte</h2>
    <p>Sie haben jederzeit das Recht, unentgeltlich Auskunft über Herkunft, Empfänger und Zweck Ihrer
        gespeicherten personenbezogenen Daten zu erhalten. Sie haben außerdem ein Recht auf Berichtigung,
        Löschung oder Einschränkung der Verarbeitung, ein Widerspruchsrecht sowie das Recht auf
        Datenübertragbarkeit. Zudem steht Ihnen ein Beschwerderecht bei einer Aufsichtsbehörde zu
        (für Baden-Württemberg: Der Landesbeauftragte für den Datenschutz und die Informationsfreiheit).</p>

    <p><small>Hinweis: Da wir keine externen Tracking-Tools wie Google Analytics oder Werbecookies verwenden
            und keine Inhalte von Drittservern einbinden, bleibt diese Erklärung angenehm kurz und
            nutzerfreundlich.</small></p>
</main>
<?php
// 3. FOOTER EINBINDEN
require_once __DIR__ . '/../../templates/footer.php';
?>