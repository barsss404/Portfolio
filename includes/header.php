<?php
// includes/header.php

declare(strict_types=1);

/**
 * Opens the page: <head>, SEO tags, header and navigation.
 * Pages set these variables BEFORE requiring this file (all optional):
 *   $isHome (bool, default true), $pageTitle, $pageDescription, $canonicalPath, $bodyClass
 */

if (!defined('BASE_PATH')) {
    exit;
}

$isHome        = $isHome ?? true;
$pageTitle     = $pageTitle ?? null;
$bodyClass     = $bodyClass ?? '';
$siteName      = Site::setting('full_name', 'Portfolio');
$siteTitle     = Site::setting('site_title', $siteName);
$jobTitle      = Site::setting('professional_title', 'Full-Stack Developer');
$fullTitle     = $pageTitle ? $pageTitle . ' | ' . $siteName : $siteTitle;
$metaDesc      = $pageDescription ?? Site::setting('meta_description');
$ogTitle       = $pageTitle ? $fullTitle : Site::setting('og_title', $fullTitle);
$ogDesc        = $pageDescription ?? Site::setting('og_description', $metaDesc);
$ogImage       = (string) ($pageOgImage ?? Site::setting('og_image'));
if ($ogImage !== '' && !preg_match('#^https?://#i', $ogImage)) {
    $ogImage = url($ogImage);
}
$canonical     = url($canonicalPath ?? '');
$navBase       = $isHome ? '' : url('/');   // anchors become absolute on inner pages
$navItems      = Site::navItems();

// Initials: only used when the logo image file is missing
$nameParts = preg_split('/\s+/', trim($siteName)) ?: [];
$initials  = mb_strtoupper(
    mb_substr($nameParts[0] ?? 'P', 0, 1) . (count($nameParts) > 1 ? mb_substr((string) end($nameParts), 0, 1) : '')
);

// Logo (Images/portfolio-logo.png) and the script text next to it (editable in Settings)
$logoFile  = BASE_PATH . '/Images/portfolio-logo.png';
$logoUrl   = is_file($logoFile) ? url('Images/portfolio-logo.png') . '?v=' . (int) @filemtime($logoFile) : null;
$brandText = Site::setting('brand_text', 'JMB');

$personLd = [
    '@context' => 'https://schema.org',
    '@type'    => 'Person',
    'name'     => $siteName,
    'jobTitle' => $jobTitle,
    'url'      => url('/'),
    'sameAs'   => array_column(Site::socialLinks(), 'url'),
];
?>
<!doctype html>
<html lang="en"<?= Theme::attributes() ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($fullTitle) ?></title>
    <?php if ($metaDesc !== ''): ?>
    <meta name="description" content="<?= e($metaDesc) ?>">
    <?php endif; ?>
    <link rel="canonical" href="<?= e($canonical) ?>">
    <?php if ($logoUrl !== null): ?>
    <link rel="icon" type="image/png" href="<?= e($logoUrl) ?>">
    <?php else: ?>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%234F46E5'/%3E%3Ctext x='32' y='42' font-family='Georgia,serif' font-size='30' font-weight='700' text-anchor='middle' fill='white'%3EJB%3C/text%3E%3C/svg%3E">
    <?php endif; ?>

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= e($siteName) ?>">
    <meta property="og:title" content="<?= e($ogTitle) ?>">
    <?php if ($ogDesc !== ''): ?>
    <meta property="og:description" content="<?= e($ogDesc) ?>">
    <?php endif; ?>
    <meta property="og:url" content="<?= e($canonical) ?>">
    <?php if ($ogImage !== ''): ?>
    <meta property="og:image" content="<?= e($ogImage) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <?php else: ?>
    <meta name="twitter:card" content="summary">
    <?php endif; ?>

    <?= Theme::bootScript() ?>
    <?= Theme::headAssets() ?>
    <?= Site::style('css/layout.css') ?>
    <?php foreach (glob(BASE_PATH . '/assets/css/section-*.css') ?: [] as $sectionCss): ?>
    <?= Site::style('css/' . basename($sectionCss)) ?>
    <?php endforeach; ?>

    <script type="application/ld+json"><?= json_encode($personLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</head>
<body id="top" class="<?= e($bodyClass) ?>">
<a class="skip-link" href="#main">Skip to content</a>

<header class="site-header" id="siteHeader">
    <div class="wrap site-header__inner">
        <a class="brand" href="<?= e(url('/')) ?>" aria-label="<?= e($siteName) ?>, home">
            <?= logo_text($brandText) ?>
        </a>

        <nav class="site-nav" id="siteNav" aria-label="Primary">
            <ul>
                <?php foreach ($navItems as $key => $label): ?>
                    <li><a href="<?= e($navBase . '#' . $key) ?>" data-spy="<?= e($key) ?>"><?= e($label) ?></a></li>
                <?php endforeach; ?>
                <?php if (Site::sectionAvailable('resume')): ?>
                    <li class="only-mobile"><a href="<?= e($navBase . '#resume') ?>" data-spy="resume">Resume</a></li>
                <?php endif; ?>
            </ul>
        </nav>

        <div class="site-header__actions">
            <div class="theme-menu" id="themeMenu">
                <button type="button" class="icon-btn" id="themeToggle" aria-haspopup="true"
                        aria-expanded="false" aria-controls="themePanel" aria-label="Choose theme">
                    <i class="bi bi-palette2" aria-hidden="true"></i>
                </button>
                <div class="theme-panel" id="themePanel" role="group" aria-label="Theme" hidden>
                    <?php foreach (Theme::all() as $t): ?>
                        <button type="button" class="theme-option" data-theme-set="<?= e($t['slug']) ?>" aria-pressed="false">
                            <span class="theme-swatch" aria-hidden="true"></span>
                            <span class="theme-option__name"><?= e($t['name']) ?></span>
                            <i class="bi bi-check2 theme-option__check" aria-hidden="true"></i>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if (Site::sectionAvailable('resume')): ?>
                <a class="btn-pf btn-pf-primary btn-pf-sm only-desktop" href="<?= e($navBase . '#resume') ?>">Resume</a>
            <?php endif; ?>

            <button type="button" class="icon-btn nav-toggle" id="navToggle" aria-expanded="false"
                    aria-controls="siteNav" aria-label="Open menu">
                <i class="bi bi-list" aria-hidden="true"></i>
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>
    </div>
</header>