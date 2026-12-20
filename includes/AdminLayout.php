<?php
// includes/AdminLayout.php

declare(strict_types=1);

/**
 * Shared frame for every admin page.
 *
 *   $admin = Auth::require();
 *   AdminLayout::begin($admin, 'Projects', 'projects.php');
 *   AdminLayout::heading('Content', 'Your <em>projects</em>');
 *   ... page content ...
 *   AdminLayout::end();
 *
 * Any file named assets/css/admin-*.css is loaded automatically on every admin page.
 */
final class AdminLayout
{
    /** group => [ [file, label, icon, badge key], ... ] */
    private const NAV = [
        'Overview' => [
            ['index.php', 'Dashboard', 'bi-grid-1x2', null],
        ],
        'Content' => [
            ['projects.php', 'Projects', 'bi-kanban', null],
            ['experience.php', 'Experience', 'bi-briefcase', null],
            ['skills.php', 'Skills', 'bi-cpu', null],
            ['education.php', 'Education', 'bi-mortarboard', null],
            ['achievements.php', 'Achievements', 'bi-trophy', null],
            ['documents.php', 'Resume & CV', 'bi-file-earmark-person', null],
            ['media.php', 'Media library', 'bi-images', null],
            ['categories.php', 'Categories', 'bi-tags', null],
        ],
        'Engagement' => [
            ['messages.php', 'Messages', 'bi-envelope', 'msgs'],
            ['reviews.php', 'Reviews', 'bi-star', 'revs'],
            ['notifications.php', 'Notifications', 'bi-bell', 'notes'],
        ],
        'Site' => [
            ['appearance.php', 'Appearance', 'bi-palette2', null],
            ['jarvis.php', 'Jarvis', 'bi-lightning-charge', null],
            ['settings.php', 'Website settings', 'bi-sliders', null],
        ],
        'System' => [
            ['archive.php', 'Recycle bin', 'bi-trash3', null],
            ['activity.php', 'Activity log', 'bi-clock-history', null],
            ['change-password.php', 'Security', 'bi-shield-lock', null],
        ],
    ];

    /** @var array{msgs:int,revs:int,notes:int}|null */
    private static ?array $counts = null;

    private function __construct() {}

    /** URL of an admin page, or null while that page does not exist yet. */
    public static function pageUrl(string $file): ?string
    {
        return preg_match('/^[a-z0-9-]{1,40}\.php$/', $file) === 1 && is_file(BASE_PATH . '/admin/' . $file)
            ? url('admin/' . $file)
            : null;
    }

    /** @return array{msgs:int,revs:int,notes:int} items waiting for attention */
    public static function counts(): array
    {
        if (self::$counts === null) {
            self::$counts = ['msgs' => 0, 'revs' => 0, 'notes' => 0];
            try {
                $row = Database::fetchOne(
                    "SELECT (SELECT COUNT(*) FROM contact_messages WHERE status = 'unread' AND deleted_at IS NULL) AS msgs,
                            (SELECT COUNT(*) FROM reviews WHERE status = 'pending' AND deleted_at IS NULL) AS revs,
                            (SELECT COUNT(*) FROM notifications WHERE is_read = 0) AS notes"
                );
                foreach (['msgs', 'revs', 'notes'] as $key) {
                    self::$counts[$key] = (int) ($row[$key] ?? 0);
                }
            } catch (Throwable) {
                // Badges are informational only.
            }
        }
        return self::$counts;
    }

    /**
     * Prints everything from <!doctype> to the opening of the page content.
     * @param array<string,mixed> $admin the signed-in admin (from Auth::require())
     */
    public static function begin(array $admin, string $title, string $active): void
    {
        Trash::autoPurge();
        $siteName = Site::setting('full_name', 'Portfolio');
        $counts   = self::counts();
        $notice   = Session::pullFlash('notice');
        $flashErr = Session::pullFlash('error');
        $bellUrl  = self::pageUrl('notifications.php') ?? url('admin/index.php') . '#notifications';
        $display  = (string) ($admin['display_name'] ?? 'Admin');
        $initial  = mb_strtoupper(mb_substr(trim($display), 0, 1));
        $brandText = Site::setting('brand_text', 'JMB');
        $logoFile  = BASE_PATH . '/Images/portfolio-logo.png';
        $logoUrl   = is_file($logoFile) ? url('Images/portfolio-logo.png') . '?v=' . (int) @filemtime($logoFile) : null;
        ?>
<!doctype html>
<html lang="en"<?= Theme::attributes('admin') ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <?php if ($logoUrl !== null): ?><link rel="icon" type="image/png" href="<?= e($logoUrl) ?>"><?php endif; ?>
    <link rel="manifest" href="<?= e(url('admin/manifest.php')) ?>">
    <link rel="apple-touch-icon" href="<?= e(url('admin/pwa-icon.php?size=180')) ?>">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Admin">
    <title><?= e($title) ?> | Admin · <?= e($siteName) ?></title>
    <?= Theme::bootScript() ?>
    <?= Theme::headAssets() ?>
    <?= Site::style('css/layout.css') ?>
    <?= Site::style('css/admin.css') ?>
    <?php foreach (glob(BASE_PATH . '/assets/css/admin-*.css') ?: [] as $moduleCss): ?>
    <?= Site::style('css/' . basename($moduleCss)) ?>
    <?php endforeach; ?>
</head>
<body class="admin-app">
<a class="skip-link" href="#main">Skip to content</a>

<div class="adm-shell">
    <aside class="adm-sidebar" id="admSidebar" aria-label="Admin navigation">
        <a class="adm-brand" href="<?= e(url('admin/index.php')) ?>">
            <span class="adm-brand__text"><?= logo_text($brandText) ?><small>Admin</small></span>
        </a>

        <nav class="adm-nav">
            <?php foreach (self::NAV as $group => $items): ?>
                <p class="adm-nav__group"><?= e($group) ?></p>
                <ul class="adm-nav__list">
                    <?php foreach ($items as [$file, $label, $icon, $badgeKey]): ?>
                        <?= self::navItem($file, $label, $icon, $badgeKey, $active, $counts) ?>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
        </nav>

        <div class="adm-sidebar__foot">
            <a class="adm-nav__item" href="<?= e(url('/')) ?>" target="_blank" rel="noopener">
                <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i><span>View website</span>
            </a>
            <form method="post" action="<?= e(url('admin/logout.php')) ?>">
                <?= Session::csrfField() ?>
                <button type="submit" class="adm-nav__item adm-nav__button">
                    <i class="bi bi-box-arrow-right" aria-hidden="true"></i><span>Sign out</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="adm-overlay" id="admOverlay" hidden></div>

    <div class="adm-main">
        <header class="adm-topbar">
            <div class="adm-topbar__left">
                <button type="button" class="icon-btn adm-menu-btn" id="admMenu" aria-controls="admSidebar" aria-expanded="false" aria-label="Open menu">
                    <i class="bi bi-list" aria-hidden="true"></i>
                </button>
                <span class="adm-topbar__title"><?= e($title) ?></span>
            </div>

            <div class="adm-topbar__right">
                <a class="icon-btn adm-bell" href="<?= e($bellUrl) ?>" aria-label="Notifications<?= $counts['notes'] > 0 ? ', ' . e($counts['notes']) . ' unread' : '' ?>">
                    <i class="bi bi-bell" aria-hidden="true"></i>
                    <?php if ($counts['notes'] > 0): ?><span class="adm-dot" aria-hidden="true"></span><?php endif; ?>
                </a>

                <div class="theme-menu" id="admThemeMenu">
                    <button type="button" class="icon-btn" id="admThemeToggle" aria-haspopup="true" aria-expanded="false"
                            aria-controls="admThemePanel" aria-label="Choose theme">
                        <i class="bi bi-palette2" aria-hidden="true"></i>
                    </button>
                    <div class="theme-panel" id="admThemePanel" role="group" aria-label="Theme" hidden>
                        <?php foreach (Theme::all() as $theme): ?>
                            <button type="button" class="theme-option" data-theme-set="<?= e($theme['slug']) ?>" aria-pressed="false">
                                <span class="theme-swatch" aria-hidden="true"></span>
                                <span class="theme-option__name"><?= e($theme['name']) ?></span>
                                <i class="bi bi-check2 theme-option__check" aria-hidden="true"></i>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <a class="adm-user" href="<?= e(self::pageUrl('change-password.php') ?? url('admin/index.php')) ?>" title="<?= e($display) ?>">
                    <span class="adm-user__avatar" aria-hidden="true"><?= e($initial) ?></span>
                    <span class="adm-user__name hide-sm"><?= e($display) ?></span>
                </a>
            </div>
        </header>

        <main id="main" class="adm-content">
            <?php if ($notice !== ''): ?><p class="alert-pf alert-pf--ok" role="status"><?= e($notice) ?></p><?php endif; ?>
            <?php if ($flashErr !== ''): ?><p class="alert-pf alert-pf--error" role="alert"><?= e($flashErr) ?></p><?php endif; ?>
        <?php
    }

    /**
     * Page title row. $titleHtml and $actionsHtml must already be escaped HTML.
     */
    public static function heading(string $eyebrow, string $titleHtml, string $actionsHtml = ''): void
    {
        echo '<div class="adm-head"><div><span class="eyebrow">' . e($eyebrow) . '</span><h1>' . $titleHtml . '</h1></div>';
        if ($actionsHtml !== '') {
            echo '<div class="adm-head__actions">' . $actionsHtml . '</div>';
        }
        echo '</div>';
    }

    /**
     * Closes the page and loads scripts (all deferred, so order is kept).
     * @param array<int,string> $localScripts paths inside assets/, e.g. 'js/admin-dashboard.js'
     * @param array<int,string> $cdnScripts   full https URLs, loaded BEFORE the local scripts
     */
    public static function end(array $localScripts = [], array $cdnScripts = []): void
    {
        echo '</main></div></div>';

        foreach ($cdnScripts as $src) {
            if (preg_match('#^https://cdn\.jsdelivr\.net/#', $src) === 1) {
                echo '<script src="' . e($src) . '" defer></script>';
            }
        }
        echo Site::script('js/theme.js');
        echo Site::script('js/admin.js');
        foreach ($localScripts as $rel) {
            echo Site::script($rel);
        }
        echo '</body></html>';
    }

    /** @param array{msgs:int,revs:int,notes:int} $counts */
    private static function navItem(string $file, string $label, string $icon, ?string $badgeKey, string $active, array $counts): string
    {
        $iconHtml = '<i class="bi ' . e($icon) . '" aria-hidden="true"></i>';
        $url      = self::pageUrl($file);

        if ($url === null) {
            return '<li><span class="adm-nav__item is-soon" aria-disabled="true" title="Coming in a later update">'
                . $iconHtml . '<span>' . e($label) . '</span><span class="adm-soon">Soon</span></span></li>';
        }

        $badge = '';
        $n     = $badgeKey !== null ? (int) ($counts[$badgeKey] ?? 0) : 0;
        if ($n > 0) {
            $badge = '<span class="adm-badge" aria-label="' . e($n) . ' new">' . ($n > 99 ? '99+' : (string) $n) . '</span>';
        }
        $current = $file === $active ? ' aria-current="page"' : '';

        return '<li><a class="adm-nav__item" href="' . e($url) . '"' . $current . '>'
            . $iconHtml . '<span>' . e($label) . '</span>' . $badge . '</a></li>';
    }
}
