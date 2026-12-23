<footer id="main-footer">
    <p>
        &copy; <?php echo date("Y"); ?>
        <a href="/index.php" style="font-weight: bold; color: inherit;">SKV9killer.de</a> |
        <a href="/pages/rechtliches/impressum.php">Impressum</a> |
        <a href="/pages/rechtliches/datenschutz.php">Datenschutz</a> |
        <?php if (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] === true): ?>
            <a href="/pages/admin/logout.php" class="footer-login-link">Logout</a>
        <?php else: ?>
            <a href="/pages/admin/login.php" class="footer-login-link">Login</a>
        <?php endif; ?>
    </p>
</footer>

<!-- Globale Lightbox (wird von script.js gesteuert) -->
<div id="imageLightbox" class="news-lightbox-modal">
    <span class="news-lightbox-close">&times;</span>
    <div class="news-lightbox-content">
        <img class="news-lightbox-image" id="lightboxImage" alt="Vergrößerte Ansicht" loading="lazy">
    </div>
</div>

<script src="<?= assetUrl('/assets/js/script.js') ?>"></script>

<script>
    // Service Worker fuer die "Zum Startbildschirm hinzufuegen"-Installation.
    // Cacht nur /assets/ – Inhalte kommen weiterhin immer frisch vom Server (sw.js).
    if ('serviceWorker' in navigator && location.protocol === 'https:') {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('/sw.js').catch(function () { /* still ignorieren */ });
        });
    }
</script>
</body>

</html>