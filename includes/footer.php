<?php
// includes/footer.php

declare(strict_types=1);

/**
 * Closes the page: footer, back-to-top button and scripts.
 * Expects the variables defined in header.php ($siteName, $jobTitle, $navBase, $isHome).
 */

if (!defined('BASE_PATH')) {
    exit;
}
/** @var string $siteName */
/** @var string $jobTitle */
/** @var string $navBase */

$footerEmail    = Site::setting('public_email');
$footerLocation = Site::setting('location_text');
$footerPhones   = Site::phones();
$footerStatement = Site::setting('hero_statement');
$copyrightName  = Site::setting('copyright_name', $siteName);
?>

<footer class="site-footer">
    <div class="wrap">
        <div class="site-footer__grid">
            <div class="site-footer__brand">
                <p class="site-footer__name"><?= e($siteName) ?></p>
                <p class="site-footer__role"><?= e($jobTitle) ?></p>
                <?php if ($footerStatement !== ''): ?>
                    <p class="text-muted-pf"><?= e($footerStatement) ?></p>
                <?php endif; ?>
            </div>

            <nav class="site-footer__col" aria-label="Footer">
                <p class="footer-heading">Navigate</p>
                <ul class="footer-list">
                    <?php foreach (Site::sections() as $key => $meta): ?>
                        <?php if ($key !== 'hero' && Site::sectionAvailable($key)): ?>
                            <li><a href="<?= e($navBase . '#' . $key) ?>"><?= e($meta['label']) ?></a></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            </nav>

            <div class="site-footer__col">
                <p class="footer-heading">Connect</p>
                <ul class="footer-list">
                    <?php if ($footerEmail !== ''): ?>
                        <li><a href="mailto:<?= e($footerEmail) ?>"><?= e($footerEmail) ?></a></li>
                    <?php endif; ?>
                    <?php foreach ($footerPhones as $phone): ?>
                        <li><a href="tel:<?= e((string) preg_replace('/[^0-9+]/', '', $phone)) ?>"><?= e($phone) ?></a></li>
                    <?php endforeach; ?>
                    <?php if ($footerLocation !== ''): ?>
                        <li class="text-muted-pf"><?= e($footerLocation) ?></li>
                    <?php endif; ?>
                </ul>

                <div class="social-row">
                    <?php foreach (Site::socialLinks() as $link): ?>
                        <a class="icon-btn" href="<?= e((string) $link['url']) ?>" target="_blank"
                           rel="noopener noreferrer" aria-label="<?= e((string) $link['label']) ?>">
                            <i class="<?= e((string) $link['icon_class']) ?>" aria-hidden="true"></i>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="site-footer__bar">
            <p class="mb-0">&copy; <?= e(date('Y')) ?> <?= e($copyrightName) ?>. All rights reserved.</p>
            <a href="#top" data-scroll-top><i class="bi bi-arrow-up" aria-hidden="true"></i> Back to top</a>
        </div>
    </div>
</footer>

<button type="button" class="to-top" id="toTop" aria-label="Back to top">
    <i class="bi bi-arrow-up" aria-hidden="true"></i>
</button>

<?php
if (Jarvis::isReady()) {
    require BASE_PATH . '/includes/jarvis-widget.php';
} elseif (is_debug()) {
    echo "\n<!-- Jarvis hidden: " . e(Jarvis::problem()) . " -->\n";
}
?>

<?= Site::script('js/theme.js') ?>
<?= Site::script('js/app.js') ?>
<?php foreach (glob(BASE_PATH . '/assets/js/section-*.js') ?: [] as $sectionJs): ?>
<?= Site::script('js/' . basename($sectionJs)) ?>
<?php endforeach; ?>
</body>
</html>