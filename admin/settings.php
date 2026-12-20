<?php
// admin/settings.php

declare(strict_types=1);

/**
 * Admin: website settings in three tabs.
 *   settings.php?tab=general   identity, hero text, contact, availability, SEO
 *   settings.php?tab=content   editable text of every homepage section
 *   settings.php?tab=social    social links
 * Every change is a POST with a CSRF token; GET never changes anything.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin   = Auth::require();
$adminId = (int) $admin['id'];

$tab = (string) ($_GET['tab'] ?? 'general');
if (!in_array($tab, ['general', 'content', 'social'], true)) {
    $tab = 'general';
}
$blockKey = (string) ($_GET['block'] ?? 'about');
if (!isset(SettingsAdmin::BLOCKS[$blockKey])) {
    $blockKey = 'about';
}

$urlFor = static fn (string $t, string $block = ''): string => 'admin/settings.php?tab=' . $t . ($block !== '' ? '&block=' . $block : '');
$self   = $urlFor($tab, $tab === 'content' ? $blockKey : '');

$form      = SettingsAdmin::values();
$form['admin_name'] = (string) $admin['display_name'];
$errors    = [];
$blockForm = null;

// ---------- Actions ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (Uploader::postTooLarge()) {
        Session::flash('error', 'The file is bigger than this server accepts in one go (limit ' . (string) ini_get('post_max_size') . ').');
        Auth::redirect($self);
    }
    if (!Session::verifyCsrf(Session::requestCsrf())) {
        Session::flash('error', 'Your page expired. Please try again.');
        Auth::redirect($self);
    }

    $action   = (string) ($_POST['action'] ?? '');
    $id       = (int) ($_POST['id'] ?? 0);
    $redirect = null;

    try {
        if ($action === 'save_general') {
            $tab       = 'general';
            $validated = SettingsAdmin::validateGeneral($_POST);
            $errors    = $validated['errors'];
            $form      = array_merge($form, $validated['values']);
            $form['admin_name'] = trim((string) ($_POST['admin_name'] ?? ''));
            $adminNameProblem   = SettingsAdmin::checkAdminName($form['admin_name']);
            if ($adminNameProblem !== null) {
                $errors['admin_name'] = $adminNameProblem;
            }

            $newImage = null;
            $created  = null;
            $files    = Uploader::normalize($_FILES['og_image'] ?? null);
            if ($errors === [] && $files !== []) {
                $result = Uploader::image($files[0], 'profile', (string) $form['og_title'], $adminId);
                if ($result['ok']) {
                    $created  = (int) $result['media_id'];
                    $newImage = SettingsAdmin::mediaPath($created);
                    if ($newImage === null) {
                        $errors['og_image'] = 'The image could not be saved.';
                    }
                } else {
                    $errors['og_image'] = $result['error'];
                }
            }

            if ($errors === []) {
                $values = $validated['values'];
                if ($newImage !== null) {
                    $values['og_image'] = $newImage;
                } elseif (!empty($_POST['remove_og_image'])) {
                    $values['og_image'] = '';
                }
                try {
                    SettingsAdmin::saveGeneral($values);
                    SettingsAdmin::saveAdminName($adminId, (string) $form['admin_name']);
                    Session::flash('notice', 'Settings saved.');
                    Activity::log('settings_saved', 'settings', null, 'Updated website settings');
                    $redirect = $urlFor('general');
                } catch (Throwable $e) {
                    error_log('admin/settings save: ' . $e->getMessage());
                    $errors['_form'] = 'The settings could not be saved, so nothing was changed. Please try again.';
                    if ($created !== null) {
                        Uploader::discard($created);
                    }
                }
            } elseif ($created !== null) {
                Uploader::discard($created);
            }
        } elseif ($action === 'save_block') {
            $tab      = 'content';
            $blockKey = (string) ($_POST['block'] ?? '');
            if (!isset(SettingsAdmin::BLOCKS[$blockKey]) || SettingsAdmin::block($blockKey) === null) {
                Session::flash('error', 'That text block does not exist.');
                $redirect = $urlFor('content');
            } else {
                $validated = SettingsAdmin::validateBlock($_POST);
                if ($validated['errors'] === []) {
                    SettingsAdmin::saveBlock($blockKey, $validated['fields']);
                    Session::flash('notice', '“' . SettingsAdmin::BLOCKS[$blockKey] . '” saved.');
                    Activity::log('content_saved', 'content', null, 'Edited homepage text: ' . SettingsAdmin::BLOCKS[$blockKey]);
                    $redirect = $urlFor('content', $blockKey);
                } else {
                    $errors    = $validated['errors'];
                    $blockForm = $validated['fields'];
                }
            }
        } elseif ($action === 'social_add') {
            $problem = SettingsAdmin::addSocial((string) ($_POST['platform'] ?? ''), (string) ($_POST['label'] ?? ''), (string) ($_POST['url'] ?? ''));
            if ($problem === null) {
                Session::flash('notice', 'Social link added.');
                Activity::log('social_added', 'social_link', null, 'Added a social link');
            } else {
                Session::flash('error', $problem);
            }
            $redirect = $urlFor('social');
        } elseif ($action === 'social_update') {
            $problem = SettingsAdmin::updateSocial($id, (string) ($_POST['platform'] ?? ''), (string) ($_POST['label'] ?? ''), (string) ($_POST['url'] ?? ''));
            if ($problem === null) {
                Session::flash('notice', 'Social link saved.');
                Activity::log('social_updated', 'social_link', $id, 'Updated a social link');
            } else {
                Session::flash('error', $problem);
            }
            $redirect = $urlFor('social');
        } elseif ($action === 'social_toggle') {
            SettingsAdmin::toggleSocial($id);
            Session::flash('notice', 'Visibility changed.');
            Activity::log('social_toggled', 'social_link', $id, 'Toggled a social link');
            $redirect = $urlFor('social');
        } elseif ($action === 'social_move_up' || $action === 'social_move_down') {
            if (!SettingsAdmin::moveSocial($id, $action === 'social_move_up' ? 'up' : 'down')) {
                Session::flash('error', 'That link cannot be moved any further.');
            }
            $redirect = $urlFor('social');
        } elseif ($action === 'social_delete') {
            if (SettingsAdmin::deleteSocial($id)) {
                Session::flash('notice', 'Social link deleted.');
                Activity::log('social_deleted', 'social_link', $id, 'Deleted a social link');
            } else {
                Session::flash('error', 'That link no longer exists.');
            }
            $redirect = $urlFor('social');
        } else {
            Session::flash('error', 'Unknown action.');
            $redirect = $self;
        }
    } catch (Throwable $e) {
        error_log('admin/settings: ' . $e->getMessage());
        Session::flash('error', 'That action could not be completed.');
        $redirect = $self;
    }

    if ($redirect !== null) {
        Auth::redirect($redirect);
    }
}

// ---------- Render helpers ----------
$val  = static fn (string $key): string => (string) ($GLOBALS['form'][$key] ?? '');
$err  = static fn (string $key): string => isset($GLOBALS['errors'][$key]) ? '<div class="field-error" id="err-' . e($key) . '" role="alert">' . e($GLOBALS['errors'][$key]) . '</div>' : '';
$aria = static fn (string $key): string => isset($GLOBALS['errors'][$key]) ? ' aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '';

$tabLinks = ['general' => 'General', 'content' => 'Homepage text', 'social' => 'Social links'];

AdminLayout::begin($admin, 'Website settings', 'settings.php');
AdminLayout::heading('Site', 'Website <em>settings</em>');
?>

<nav class="adm-tabs" aria-label="Settings sections">
    <?php foreach ($tabLinks as $key => $label): ?>
        <a class="adm-tab<?= $tab === $key ? ' is-active' : '' ?>" href="<?= e(url($urlFor($key))) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($tab === 'general'): ?>
    <?php if (isset($errors['_form'])): ?><p class="alert-pf alert-pf--error" role="alert"><?= e($errors['_form']) ?></p>
    <?php elseif ($errors !== []): ?><p class="alert-pf alert-pf--error" role="alert">Please fix the highlighted fields.</p><?php endif; ?>

    <form method="post" enctype="multipart/form-data" action="<?= e(url($urlFor('general'))) ?>" class="pe-form">
        <?= Session::csrfField() ?>
        <input type="hidden" name="action" value="save_general">

        <div class="pe-layout">
            <div class="pe-main">
                <section class="card-pf pe-card" aria-labelledby="st-id">
                    <h2 id="st-id" class="pe-card__title">Identity &amp; <em>hero</em></h2>
                    <div class="form-grid">
                        <div class="form-field">
                            <label class="field-label" for="st-name">Full name <span class="field-req">required</span></label>
                            <input class="input-pf" type="text" id="st-name" name="full_name" value="<?= e($val('full_name')) ?>" maxlength="120" required<?= $aria('full_name') ?>>
                            <?= $err('full_name') ?>
                        </div>
                        <div class="form-field">
                            <label class="field-label" for="st-role">Professional title</label>
                            <input class="input-pf" type="text" id="st-role" name="professional_title" value="<?= e($val('professional_title')) ?>" maxlength="120"<?= $aria('professional_title') ?>>
                            <?= $err('professional_title') ?>
                        </div>
                        <div class="form-field">
                            <label class="field-label" for="st-brand">Header logo text</label>
                            <input class="input-pf" type="text" id="st-brand" name="brand_text" value="<?= e($val('brand_text')) ?>" maxlength="20" placeholder="JMB"<?= $aria('brand_text') ?>>
                            <p class="field-help">The script text next to your logo (empty = JMB).</p>
                            <?= $err('brand_text') ?>
                        </div>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="st-spec">Specialization line</label>
                        <input class="input-pf" type="text" id="st-spec" name="hero_specialization" value="<?= e($val('hero_specialization')) ?>" maxlength="200"<?= $aria('hero_specialization') ?>>
                        <?= $err('hero_specialization') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="st-stmt">Hero statement</label>
                        <textarea class="input-pf" id="st-stmt" name="hero_statement" rows="3" maxlength="400"<?= $aria('hero_statement') ?>><?= e($val('hero_statement')) ?></textarea>
                        <?= $err('hero_statement') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="st-accent">Italic accent word <span class="field-hint">(one word from the statement, shown in italics)</span></label>
                        <input class="input-pf" type="text" id="st-accent" name="hero_accent_word" value="<?= e($val('hero_accent_word')) ?>" maxlength="60"<?= $aria('hero_accent_word') ?>>
                        <?= $err('hero_accent_word') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="st-hs">Hero background style</label>
                        <select class="input-pf" id="st-hs" name="hero_style"<?= $aria('hero_style') ?>>
                            <option value="wind"<?= $val('hero_style') !== 'blob' ? ' selected' : '' ?>>Wind (flowing air streaks)</option>
                            <option value="blob"<?= $val('hero_style') === 'blob' ? ' selected' : '' ?>>Blob (soft shape and ring)</option>
                        </select>
                        <p class="field-help">Save, then reload the homepage to compare the two.</p>
                        <?= $err('hero_style') ?>
                    </div>
                </section>

                <section class="card-pf pe-card" aria-labelledby="st-contact">
                    <h2 id="st-contact" class="pe-card__title">Contact <em>details</em></h2>
                    <div class="form-grid">
                        <div class="form-field">
                            <label class="field-label" for="st-email">Public email</label>
                            <input class="input-pf" type="email" id="st-email" name="public_email" value="<?= e($val('public_email')) ?>" maxlength="190"<?= $aria('public_email') ?>>
                            <p class="field-help">Shown on the website and used as the Reply-To of your replies.</p>
                            <?= $err('public_email') ?>
                        </div>
                        <div class="form-field">
                            <label class="field-label" for="st-loc">Location</label>
                            <input class="input-pf" type="text" id="st-loc" name="location_text" value="<?= e($val('location_text')) ?>" maxlength="250"<?= $aria('location_text') ?>>
                            <?= $err('location_text') ?>
                        </div>
                        <div class="form-field">
                            <label class="field-label" for="st-p1">Phone</label>
                            <input class="input-pf" type="text" id="st-p1" name="phone_primary" value="<?= e($val('phone_primary')) ?>" maxlength="30"<?= $aria('phone_primary') ?>>
                            <?= $err('phone_primary') ?>
                        </div>
                        <div class="form-field">
                            <label class="field-label" for="st-p2">Second phone</label>
                            <input class="input-pf" type="text" id="st-p2" name="phone_secondary" value="<?= e($val('phone_secondary')) ?>" maxlength="30"<?= $aria('phone_secondary') ?>>
                            <?= $err('phone_secondary') ?>
                        </div>
                    </div>
                    <label class="check-inline"><input type="checkbox" name="show_phone_publicly" value="1"<?= $val('show_phone_publicly') === '1' ? ' checked' : '' ?>> Show my phone number(s) on the website</label>
                </section>

                <section class="card-pf pe-card" aria-labelledby="st-seo">
                    <h2 id="st-seo" class="pe-card__title">SEO &amp; <em>sharing</em></h2>
                    <div class="form-field">
                        <label class="field-label" for="st-title">Browser title</label>
                        <input class="input-pf" type="text" id="st-title" name="site_title" value="<?= e($val('site_title')) ?>" maxlength="160"<?= $aria('site_title') ?>>
                        <?= $err('site_title') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="st-meta">Meta description <span class="field-hint">(shown by search engines, about 150 characters)</span></label>
                        <textarea class="input-pf" id="st-meta" name="meta_description" rows="3" maxlength="320"<?= $aria('meta_description') ?>><?= e($val('meta_description')) ?></textarea>
                        <?= $err('meta_description') ?>
                    </div>
                    <div class="form-grid">
                        <div class="form-field">
                            <label class="field-label" for="st-ogt">Share title (Open Graph)</label>
                            <input class="input-pf" type="text" id="st-ogt" name="og_title" value="<?= e($val('og_title')) ?>" maxlength="160"<?= $aria('og_title') ?>>
                            <?= $err('og_title') ?>
                        </div>
                        <div class="form-field">
                            <label class="field-label" for="st-ogd">Share description</label>
                            <input class="input-pf" type="text" id="st-ogd" name="og_description" value="<?= e($val('og_description')) ?>" maxlength="320"<?= $aria('og_description') ?>>
                            <?= $err('og_description') ?>
                        </div>
                    </div>
                    <div class="form-field">
                        <span class="field-label">Share image</span>
                        <?php if ($val('og_image') !== ''): ?>
                            <?php $ogUrl = preg_match('#^https?://#i', $val('og_image')) === 1 ? $val('og_image') : url($val('og_image')); ?>
                            <p class="doc-file"><i class="bi bi-image" aria-hidden="true"></i> <a href="<?= e($ogUrl) ?>" target="_blank" rel="noopener">Current image</a>
                                <label class="check-inline"><input type="checkbox" name="remove_og_image" value="1"> Remove it</label></p>
                        <?php endif; ?>
                        <label class="visually-hidden" for="st-ogi">Choose a share image</label>
                        <input class="input-pf" type="file" id="st-ogi" name="og_image" accept="image/jpeg,image/png,image/webp"<?= $aria('og_image') ?>>
                        <p class="field-help">The picture shown when your link is shared (best: 1200 × 630 px). <?= e(Uploader::limitsHint()) ?></p>
                        <?= $err('og_image') ?>
                    </div>
                </section>
            </div>

            <aside class="pe-aside">
                <section class="card-pf pe-card" aria-labelledby="st-av">
                    <h2 id="st-av" class="pe-card__title">Availability</h2>
                    <div class="form-field">
                        <label class="field-label" for="st-avs">Status</label>
                        <select class="input-pf" id="st-avs" name="availability_status"<?= $aria('availability_status') ?>>
                            <option value="available"<?= $val('availability_status') !== 'busy' ? ' selected' : '' ?>>Available (green dot)</option>
                            <option value="busy"<?= $val('availability_status') === 'busy' ? ' selected' : '' ?>>Not available now (grey dot)</option>
                        </select>
                        <?= $err('availability_status') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="st-avt">Badge text</label>
                        <input class="input-pf" type="text" id="st-avt" name="availability_text" value="<?= e($val('availability_text')) ?>" maxlength="120"<?= $aria('availability_text') ?>>
                        <p class="field-help">Leave empty to hide the badge.</p>
                        <?= $err('availability_text') ?>
                    </div>
                </section>

                <section class="card-pf pe-card" aria-labelledby="st-misc">
                    <h2 id="st-misc" class="pe-card__title">Display</h2>
                    <div class="form-field">
                        <label class="field-label" for="st-adm">Admin name <span class="field-hint">(shown in the dashboard)</span></label>
                        <input class="input-pf" type="text" id="st-adm" name="admin_name" value="<?= e($val('admin_name')) ?>" maxlength="60" required<?= $aria('admin_name') ?>>
                        <?= $err('admin_name') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="st-copy">Copyright name</label>
                        <input class="input-pf" type="text" id="st-copy" name="copyright_name" value="<?= e($val('copyright_name')) ?>" maxlength="120"<?= $aria('copyright_name') ?>>
                        <?= $err('copyright_name') ?>
                    </div>
                    <label class="check-inline"><input type="checkbox" name="show_missing_placeholders" value="1"<?= $val('show_missing_placeholders') === '1' ? ' checked' : '' ?>> Show “to be added” notes for missing details</label>
                    <p class="field-help">Turn this off for launch so visitors never see unfinished notes.</p>
                </section>
            </aside>
        </div>

        <div class="pe-savebar">
            <button type="submit" class="btn-pf btn-pf-primary"><i class="bi bi-check2" aria-hidden="true"></i> Save settings</button>
        </div>
    </form>

<?php elseif ($tab === 'content'): ?>
    <?php
    $blocks  = SettingsAdmin::blocks();
    $current = SettingsAdmin::block($blockKey);
    $bv      = static function (string $key) use ($blockForm, $current): string {
        if ($blockForm !== null) {
            return (string) ($blockForm[$key] ?? '');
        }
        return (string) ($current[$key] ?? '');
    };
    ?>
    <div class="set-layout">
        <aside class="card-pf pe-card" aria-label="Homepage sections">
            <p class="footer-heading">Sections</p>
            <ul class="set-list">
                <?php foreach ($blocks as $block): ?>
                    <?php $k = (string) $block['content_key']; ?>
                    <li><a href="<?= e(url($urlFor('content', $k))) ?>"<?= $k === $blockKey ? ' aria-current="page"' : '' ?>>
                        <span><?= e(SettingsAdmin::BLOCKS[$k]) ?></span>
                        <?php if ((int) $block['is_published'] === 0): ?><small>Hidden</small><?php endif; ?>
                    </a></li>
                <?php endforeach; ?>
            </ul>
        </aside>

        <section class="card-pf pe-card" aria-labelledby="ct-title">
            <?php if ($current === null): ?>
                <p class="adm-empty">This text block is not in the database.</p>
            <?php else: ?>
                <h2 id="ct-title" class="pe-card__title"><?= e(SettingsAdmin::BLOCKS[$blockKey]) ?></h2>
                <?php if ($errors !== []): ?><p class="alert-pf alert-pf--error" role="alert">Please fix the highlighted fields.</p><?php endif; ?>

                <form method="post" action="<?= e(url($urlFor('content', $blockKey))) ?>" class="form">
                    <?= Session::csrfField() ?>
                    <input type="hidden" name="action" value="save_block">
                    <input type="hidden" name="block" value="<?= e($blockKey) ?>">

                    <div class="form-field">
                        <label class="field-label" for="ct-t">Heading <span class="field-hint">(put <code>*word*</code> around the word to show in italics; empty = built-in default)</span></label>
                        <input class="input-pf" type="text" id="ct-t" name="title" value="<?= e($bv('title')) ?>" maxlength="255"<?= $aria('title') ?>>
                        <?= $err('title') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ct-s">Small label above the heading</label>
                        <input class="input-pf" type="text" id="ct-s" name="subtitle" value="<?= e($bv('subtitle')) ?>" maxlength="255"<?= $aria('subtitle') ?>>
                        <?= $err('subtitle') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ct-b">Text <span class="field-hint">(a blank line starts a new paragraph)</span></label>
                        <textarea class="input-pf" id="ct-b" name="body" rows="9" maxlength="8000"<?= $aria('body') ?>><?= e($bv('body')) ?></textarea>
                        <?= $err('body') ?>
                    </div>
                    <?php if ($blockKey === 'about'): ?>
                        <div class="form-field">
                            <label class="field-label" for="ct-x">Quick facts <span class="field-hint">(one per line, written as <code>Label | Value</code>, up to 8)</span></label>
                            <textarea class="input-pf" id="ct-x" name="extra" rows="6" maxlength="2500"<?= $aria('extra') ?>><?= e($bv('extra')) ?></textarea>
                            <p class="field-help">Example: <code>Based in | Davao City</code>. These are typed by you, so they never change when you delete a job or a school.</p>
                            <?= $err('extra') ?>
                        </div>
                    <?php endif; ?>
                    <label class="check-inline"><input type="checkbox" name="is_published" value="1"<?= $bv('is_published') === '1' || ($blockForm === null && (int) $current['is_published'] === 1) ? ' checked' : '' ?>> Use this text on the website</label>
                    <p class="field-help">For About, unchecking hides the whole About section. For the other sections the built-in default text is used instead.</p>

                    <div><button type="submit" class="btn-pf btn-pf-primary"><i class="bi bi-check2" aria-hidden="true"></i> Save text</button></div>
                </form>
            <?php endif; ?>
        </section>
    </div>

<?php else: ?>
    <?php
    $socials  = SettingsAdmin::socials();
    $lastSoc  = count($socials) - 1;
    $socialUrl = url($urlFor('social'));
    $btn = static function (string $action, int $id, string $icon, string $label, array $opts = []) use ($socialUrl): string {
        $confirm = (string) ($opts['confirm'] ?? '');
        return '<form method="post" action="' . e($socialUrl) . '" class="act-form"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
            . Session::csrfField()
            . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="' . e($action) . '">'
            . '<button type="submit" class="act-btn ' . e((string) ($opts['class'] ?? '')) . '" title="' . e($label) . '" aria-label="' . e($label) . '"'
            . (!empty($opts['disabled']) ? ' disabled' : '') . '><i class="bi ' . e($icon) . '" aria-hidden="true"></i></button></form>';
    };
    $platformOptions = static function (string $selected): string {
        $html = '';
        foreach (SettingsAdmin::PLATFORMS as $key => [$label]) {
            $html .= '<option value="' . e($key) . '"' . ($key === $selected ? ' selected' : '') . '>' . e($label) . '</option>';
        }
        return $html;
    };
    ?>
    <section class="card-pf pe-card" aria-labelledby="so-add">
        <h2 id="so-add" class="pe-card__title">Add a <em>link</em></h2>
        <form method="post" action="<?= e($socialUrl) ?>" class="soc-row">
            <?= Session::csrfField() ?>
            <input type="hidden" name="action" value="social_add">
            <label class="visually-hidden" for="so-p">Platform</label>
            <select class="input-pf" id="so-p" name="platform" required><?= $platformOptions('github') ?></select>
            <label class="visually-hidden" for="so-l">Label</label>
            <input class="input-pf" type="text" id="so-l" name="label" maxlength="120" placeholder="Label (optional)">
            <label class="visually-hidden" for="so-u">Address</label>
            <input class="input-pf" type="url" id="so-u" name="url" maxlength="500" placeholder="https://…" required>
            <button type="submit" class="btn-pf btn-pf-primary btn-pf-sm"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add</button>
        </form>
    </section>

    <?php if ($socials === []): ?>
        <div class="adm-emptybox card-pf"><i class="bi bi-share" aria-hidden="true"></i><p class="lead">No social links yet.</p></div>
    <?php else: ?>
        <section class="card-pf pe-card" aria-label="Your social links">
            <ul class="cat-list">
                <?php foreach ($socials as $position => $row): ?>
                    <?php $rowId = (int) $row['id']; $hidden = (int) $row['is_published'] === 0; ?>
                    <li class="cat-row<?= $hidden ? ' is-inactive' : '' ?>">
                        <form method="post" action="<?= e($socialUrl) ?>" class="soc-row">
                            <?= Session::csrfField() ?>
                            <input type="hidden" name="action" value="social_update">
                            <input type="hidden" name="id" value="<?= $rowId ?>">
                            <label class="visually-hidden" for="sp-<?= $rowId ?>">Platform</label>
                            <select class="input-pf" id="sp-<?= $rowId ?>" name="platform"><?= $platformOptions((string) $row['platform']) ?></select>
                            <label class="visually-hidden" for="sl-<?= $rowId ?>">Label</label>
                            <input class="input-pf" type="text" id="sl-<?= $rowId ?>" name="label" value="<?= e((string) $row['label']) ?>" maxlength="120">
                            <label class="visually-hidden" for="su-<?= $rowId ?>">Address</label>
                            <input class="input-pf" type="url" id="su-<?= $rowId ?>" name="url" value="<?= e((string) $row['url']) ?>" maxlength="500" required>
                            <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm">Save</button>
                        </form>
                        <div class="cat-row__meta">
                            <span class="chip chip--sm"><i class="<?= e((string) $row['icon_class']) ?>" aria-hidden="true"></i> <?= e((string) $row['platform']) ?></span>
                            <?php if ($hidden): ?><span class="chip chip--sm">Hidden on site</span><?php endif; ?>
                        </div>
                        <div class="adm-actions">
                            <?= $btn('social_move_up', $rowId, 'bi-arrow-up', 'Move up', ['disabled' => $position === 0]) ?>
                            <?= $btn('social_move_down', $rowId, 'bi-arrow-down', 'Move down', ['disabled' => $position === $lastSoc]) ?>
                            <?= $btn('social_toggle', $rowId, $hidden ? 'bi-eye-slash' : 'bi-eye', $hidden ? 'Show on the website' : 'Hide from the website') ?>
                            <?= $btn('social_delete', $rowId, 'bi-trash3', 'Delete', ['class' => 'is-danger', 'confirm' => 'Delete the link “' . $row['label'] . '”? This cannot be undone.']) ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <p class="adm-note"><i class="bi bi-info-circle" aria-hidden="true"></i> Visible links appear in the hero, the Contact section and the footer, in the order shown here.</p>
    <?php endif; ?>
<?php endif; ?>

<?php
AdminLayout::end();