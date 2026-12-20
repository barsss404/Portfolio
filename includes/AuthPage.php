<?php
// includes/AuthPage.php

declare(strict_types=1);

/**
 * Shared page frame of the sign-in and password-recovery pages: animated bubbles, the model photo,
 * the logo and a glass card.
 *   Auth::boot();  AuthPage::begin('Title', 'Eyebrow', 'Heading with <em>accent</em>');  ... AuthPage::end('Back', url);
 */
final class AuthPage
{
    private function __construct() {}

    /** Soft rising bubbles (safe static HTML). Wrap them in <div class="bubbles">. */
    public static function bubbles(int $count = 12): string
    {
        $sizes = [28, 54, 18, 40, 72, 24, 46, 34, 62, 20, 38, 50];
        $lefts = [6, 18, 31, 43, 55, 67, 79, 12, 25, 49, 73, 90];
        $dur   = [15, 19, 12, 21, 17, 14, 20, 13, 18, 16, 22, 11];
        $delay = [0, -4, -8, -2, -10, -6, -12, -1, -7, -3, -9, -5];

        $html = '';
        for ($i = 0, $n = min($count, 12); $i < $n; $i++) {
            $html .= '<span class="bubble" style="--s:' . $sizes[$i] . 'px;--l:' . $lefts[$i] . '%;--d:' . $dur[$i] . 's;--x:' . $delay[$i] . 's"></span>';
        }
        return $html;
    }

    public static function begin(string $title, string $eyebrow, string $headingHtml): void
    {
        $siteName  = Site::setting('full_name', 'Portfolio');
        $brandText = Site::setting('brand_text', 'JMB');
        $tagline   = Site::setting('professional_title', 'Full-Stack Developer');

        $logoFile = BASE_PATH . '/Images/portfolio-logo.png';
        $logoUrl  = is_file($logoFile) ? url('Images/portfolio-logo.png') . '?v=' . (int) @filemtime($logoFile) : null;

        $modelFile = BASE_PATH . '/Images/model-me.png';
        $modelUrl  = null;
        $modelDims = '';
        if (is_file($modelFile)) {
            $modelUrl = url('Images/model-me.png') . '?v=' . (int) @filemtime($modelFile);
            $size     = @getimagesize($modelFile);
            if (is_array($size)) {
                $modelDims = ' width="' . (int) $size[0] . '" height="' . (int) $size[1] . '"';
            }
        }

        $nameParts = preg_split('/\s+/', trim($siteName)) ?: [];
        $initials  = mb_strtoupper(mb_substr($nameParts[0] ?? 'P', 0, 1) . (count($nameParts) > 1 ? mb_substr((string) end($nameParts), 0, 1) : ''));
        ?>
<!doctype html>
<html lang="en"<?= Theme::attributes('admin') ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title><?= e($title) ?> | <?= e($siteName) ?></title>
    <?php if ($logoUrl !== null): ?><link rel="icon" type="image/png" href="<?= e($logoUrl) ?>"><?php endif; ?>
    <?= Theme::bootScript() ?>
    <?= Theme::headAssets() ?>
    <?= Site::style('css/admin.css') ?>
    <?= Site::style('css/admin-bubbles.css') ?>
    <?= Site::style('css/login.css') ?>
</head>
<body class="auth-page">
<div class="auth">
    <div class="bubbles" aria-hidden="true"><?= self::bubbles(12) ?></div>

    <aside class="auth__art" aria-hidden="true">
        <span class="auth__brand">
            <?= logo_text($brandText) ?>
        </span>

        <div class="auth__stage">
            <span class="auth__glow"></span>
            <span class="auth__ring"></span>
            <?php if ($modelUrl !== null): ?>
                <img class="auth__model" src="<?= e($modelUrl) ?>" alt=""<?= $modelDims ?> decoding="async" fetchpriority="high">
            <?php endif; ?>
        </div>

        <p class="auth__caption"><strong>Welcome back</strong><span><?= e($tagline) ?></span></p>
    </aside>

    <main class="auth__panel" id="main">
        <div class="auth__card">
            <div class="auth__logo">
                <?= logo_text($brandText) ?>
            </div>
            <span class="eyebrow"><?= e($eyebrow) ?></span>
            <h1 class="auth__title"><?= $headingHtml ?></h1>
        <?php
    }

    /** @param 'info'|'error'|'ok' $type */
    public static function alert(string $type, string $text): void
    {
        if ($text === '') {
            return;
        }
        echo '<p class="alert-pf alert-pf--' . e($type) . '" role="' . ($type === 'error' ? 'alert' : 'status') . '">' . e($text) . '</p>';
    }

    public static function end(string $backLabel, string $backUrl): void
    {
        ?>
            <p class="auth__back"><a href="<?= e($backUrl) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> <?= e($backLabel) ?></a></p>
        </div>
    </main>
</div>
<?= Site::script('js/login.js') ?>
</body>
</html>
        <?php
    }
}