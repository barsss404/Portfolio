<?php
// admin/appearance.php

declare(strict_types=1);

/**
 * Admin: appearance. Default theme, which themes visitors can pick, and OS dark-mode following.
 * Theme colors themselves are defined in assets/css/theme.css.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin = Auth::require();
$self  = 'admin/appearance.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Session::verifyCsrf(Session::requestCsrf())) {
        Session::flash('error', 'Your page expired. Please try again.');
        Auth::redirect($self);
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'set_default') {
            $slug    = (string) ($_POST['slug'] ?? '');
            $problem = SettingsAdmin::setDefaultTheme($slug);
            if ($problem === null) {
                Session::flash('notice', 'Default theme changed.');
                Activity::log('theme_default', 'theme', null, 'Changed the default theme to ' . substr($slug, 0, 40));
            } else {
                Session::flash('error', $problem);
            }
        } elseif ($action === 'toggle_theme') {
            $problem = SettingsAdmin::toggleTheme((int) ($_POST['id'] ?? 0));
            if ($problem === null) {
                Session::flash('notice', 'Theme availability changed.');
                Activity::log('theme_toggled', 'theme', (int) ($_POST['id'] ?? 0), 'Changed theme availability');
            } else {
                Session::flash('error', $problem);
            }
        } elseif ($action === 'set_admin_theme') {
            $problem = SettingsAdmin::setAdminTheme((string) ($_POST['slug'] ?? ''));
            if ($problem === null) {
                Session::flash('notice', 'Admin default theme saved.');
                Activity::log('theme_admin', 'theme', null, 'Changed the admin default theme');
            } else {
                Session::flash('error', $problem);
            }
        } elseif ($action === 'follow_os') {
            SettingsAdmin::setFollowOs(!empty($_POST['follow_os']));
            Session::flash('notice', 'Saved.');
            Activity::log('theme_follow_os', 'theme', null, 'Changed the OS dark-mode setting');
        } else {
            Session::flash('error', 'Unknown action.');
        }
    } catch (Throwable $e) {
        error_log('admin/appearance: ' . $e->getMessage());
        Session::flash('error', 'That action could not be completed.');
    }

    Auth::redirect($self);
}

$themes   = SettingsAdmin::themes();
$default  = SettingsAdmin::defaultThemeSlug();
$followOs   = SettingsAdmin::followOs();
$adminTheme = SettingsAdmin::adminThemeSlug();

/** A color from the theme's token JSON, only if it is a plain #RRGGBB value. */
$color = static function (array $tokens, string $key, string $fallback): string {
    $value = (string) ($tokens[$key] ?? '');
    return preg_match('/^#[0-9A-Fa-f]{6}$/', $value) === 1 ? $value : $fallback;
};

AdminLayout::begin($admin, 'Appearance', 'appearance.php');
AdminLayout::heading('Site', '<em>Appearance</em>');
?>

<section class="card-pf pe-card set-follow" aria-labelledby="ap-admin">
    <h2 id="ap-admin" class="pe-card__title">Admin <em>theme</em></h2>
    <form method="post" action="<?= e(url($self)) ?>" class="form">
        <?= Session::csrfField() ?>
        <input type="hidden" name="action" value="set_admin_theme">
        <div class="form-field">
            <label class="field-label" for="ap-admin-theme">Default theme of the dashboard</label>
            <select class="input-pf" id="ap-admin-theme" name="slug">
                <?php foreach ($themes as $theme): ?>
                    <?php if ((int) $theme['is_active'] === 1): ?>
                        <option value="<?= e((string) $theme['slug']) ?>"<?= $theme['slug'] === $adminTheme ? ' selected' : '' ?>><?= e((string) $theme['name']) ?></option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
            <p class="field-help">What the dashboard looks like until you pick a theme yourself with the palette button. Your choice there is remembered separately from the website, so visitors changing their theme never affects the dashboard, and your choice never affects visitors.</p>
        </div>
        <div><button type="submit" class="btn-pf btn-pf-outline btn-pf-sm">Save</button></div>
    </form>
</section>

<section class="card-pf pe-card set-follow" aria-labelledby="ap-os">
    <h2 id="ap-os" class="pe-card__title">Dark mode <em>behavior</em></h2>
    <form method="post" action="<?= e(url($self)) ?>" class="form">
        <?= Session::csrfField() ?>
        <input type="hidden" name="action" value="follow_os">
        <label class="check-inline"><input type="checkbox" name="follow_os" value="1"<?= $followOs ? ' checked' : '' ?>> On a visitor's first visit, use the dark theme if their device is set to dark mode</label>
        <p class="field-help">Once a visitor picks a theme themselves, their choice is remembered and always wins.</p>
        <div><button type="submit" class="btn-pf btn-pf-outline btn-pf-sm">Save</button></div>
    </form>
</section>

<div class="theme-grid">
    <?php foreach ($themes as $theme): ?>
        <?php
        $tokens   = json_decode((string) $theme['tokens'], true);
        $tokens   = is_array($tokens) ? $tokens : [];
        $bg       = $color($tokens, 'bg', '#ffffff');
        $surface  = $color($tokens, 'surface', '#ffffff');
        $text     = $color($tokens, 'text', '#000000');
        $accent   = $color($tokens, 'accent', '#4f46e5');
        $isDef    = $theme['slug'] === $default;
        $isActive = (int) $theme['is_active'] === 1;
        ?>
        <article class="card-pf theme-card<?= $isActive ? '' : ' is-off' ?>">
            <div class="theme-preview" style="background:<?= e($bg) ?>;color:<?= e($text) ?>" aria-hidden="true">
                <span class="theme-preview__card" style="background:<?= e($surface) ?>">
                    <strong>Aa</strong>
                    <span class="theme-preview__dot" style="background:<?= e($accent) ?>"></span>
                </span>
            </div>
            <div class="theme-card__body">
                <h3><?= e((string) $theme['name']) ?></h3>
                <p class="theme-card__chips">
                    <span class="chip chip--sm"><?= e(ucfirst((string) $theme['color_scheme'])) ?></span>
                    <?php if ($isDef): ?><span class="chip chip--sm chip--solid"><i class="bi bi-check2" aria-hidden="true"></i> Default</span><?php endif; ?>
                    <?php if (!$isActive): ?><span class="chip chip--sm">Hidden from visitors</span><?php endif; ?>
                </p>
                <div class="theme-card__actions">
                    <?php if (!$isDef && $isActive): ?>
                        <form method="post" action="<?= e(url($self)) ?>">
                            <?= Session::csrfField() ?>
                            <input type="hidden" name="action" value="set_default">
                            <input type="hidden" name="slug" value="<?= e((string) $theme['slug']) ?>">
                            <button type="submit" class="btn-pf btn-pf-primary btn-pf-sm">Make default</button>
                        </form>
                    <?php endif; ?>
                    <?php if (!$isDef): ?>
                        <form method="post" action="<?= e(url($self)) ?>">
                            <?= Session::csrfField() ?>
                            <input type="hidden" name="action" value="toggle_theme">
                            <input type="hidden" name="id" value="<?= (int) $theme['id'] ?>">
                            <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm"><?= $isActive ? 'Hide from visitors' : 'Show to visitors' ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </article>
    <?php endforeach; ?>
</div>

<p class="adm-note"><i class="bi bi-info-circle" aria-hidden="true"></i> The default theme is what first-time visitors see (unless their device prefers dark mode). Colors are defined in <code>assets/css/theme.css</code>; this page controls which themes exist for visitors, not their colors.</p>

<?php
AdminLayout::end();