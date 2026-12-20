<?php
// admin/achievement-edit.php

declare(strict_types=1);

/**
 * Admin: create or edit one achievement  (achievement-edit.php  or  achievement-edit.php?id=3).
 * Saves the fields and the attachments (certificate image/PDF, photos, supporting files) in one go.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin   = Auth::require();
$adminId = (int) $admin['id'];

// ---------- Load the achievement being edited ----------
$id          = (int) ($_GET['id'] ?? 0);
$achievement = null;
if ($id > 0) {
    $achievement = AchievementsAdmin::find($id);
    if ($achievement === null) {
        Session::flash('error', 'That achievement was not found. It may have been deleted.');
        Auth::redirect('admin/achievements.php');
    }
}
$isNew = $achievement === null;

// ---------- Form state ----------
$defaults = [
    'title' => '', 'category_id' => 0, 'award_label' => '', 'organizer' => '', 'event_name' => '', 'location' => '',
    'description' => '', 'date_received' => '', 'date_label' => '', 'verification_url' => '', 'is_featured' => 0, 'status' => 'draft',
];
$form = $defaults;
if ($achievement !== null) {
    foreach (array_keys($defaults) as $key) {
        $form[$key] = $achievement[$key] ?? $defaults[$key];
    }
}

$existingAtt = $achievement['attachments'] ?? [];
$attRows     = null;   // set after a POST: the posted state of the existing attachments
$errors      = [];

// ---------- Save ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (Uploader::postTooLarge()) {
        $errors['_form'] = 'The files you selected are bigger than this server accepts in one go (limit ' . (string) ini_get('post_max_size')
            . '). Choose fewer or smaller files.';
    } elseif (!Session::verifyCsrf(Session::requestCsrf())) {
        $errors['_form'] = 'Your page expired. Please reload the page and try again.';
    } else {
        $validated = AchievementsAdmin::validate($_POST);
        $errors    = $validated['errors'];
        $form      = array_merge($form, $validated['fields']);
        $attRows   = AchievementsAdmin::readAttachments($_POST, $existingAtt);
        $keepCount = count(array_filter($attRows, static fn (array $r): bool => !$r['remove']));

        $certImg = Uploader::normalize($_FILES['cert_image'] ?? null);
        $certPdf = Uploader::normalize($_FILES['cert_pdf'] ?? null);
        $photos  = Uploader::normalize($_FILES['photos'] ?? null);
        $support = Uploader::normalize($_FILES['supporting'] ?? null);

        if (count($photos) + count($support) > AchievementsAdmin::MAX_NEW) {
            $errors['uploads'] = 'Add at most ' . AchievementsAdmin::MAX_NEW . ' photos and supporting files at a time.';
        } elseif ($keepCount + count($certImg) + count($certPdf) + count($photos) + count($support) > AchievementsAdmin::MAX_ATTACHMENT) {
            $errors['uploads'] = 'An achievement can have up to ' . AchievementsAdmin::MAX_ATTACHMENT . ' attachments.';
        }

        if ($errors === []) {
            $created = [];   // media rows made during this request (removed again if anything fails)
            $newAtt  = [];
            $replace = [];

            $store = static function (array $file, string $kind, string $alt) use ($adminId): array {
                $tmp  = (string) ($file['tmp_name'] ?? '');
                $mime = ((int) ($file['error'] ?? 0) === UPLOAD_ERR_OK && $tmp !== '' && is_file($tmp)) ? Uploader::mimeOf($tmp) : '';
                if ($kind === 'pdf' || ($kind === 'auto' && $mime === 'application/pdf')) {
                    return Uploader::pdf($file, 'achievements', false, $adminId);
                }
                return Uploader::image($file, 'achievements', $alt, $adminId);
            };

            $jobs = [];
            foreach ($certImg as $file) { $jobs[] = [$file, 'image', 'certificate_image']; }
            foreach ($certPdf as $file) { $jobs[] = [$file, 'pdf', 'certificate_pdf']; }
            foreach ($photos as $file)  { $jobs[] = [$file, 'image', 'photo']; }
            foreach ($support as $file) { $jobs[] = [$file, 'auto', 'supporting']; }

            foreach ($jobs as [$file, $kind, $type]) {
                $alt    = $form['title'] . ($type === 'certificate_image' ? ' certificate' : '');
                $result = $store($file, $kind, $alt);
                if ($result['ok']) {
                    $newAtt[]  = ['media_id' => (int) $result['media_id'], 'type' => $type];
                    $created[] = (int) $result['media_id'];
                    if ($type === 'certificate_image' || $type === 'certificate_pdf') {
                        $replace[$type] = $type;   // a new certificate replaces the old one
                    }
                } else {
                    $errors['uploads'] = trim(($errors['uploads'] ?? '') . ' ' . $result['error']);
                }
            }

            if ($errors === []) {
                $savedId = null;
                try {
                    $savedId = AchievementsAdmin::save(
                        $achievement !== null ? (int) $achievement['id'] : null,
                        $form, $attRows, $newAtt, array_values($replace)
                    );
                } catch (Throwable $e) {
                    error_log('admin/achievement-edit save: ' . $e->getMessage());
                    $errors['_form'] = 'The achievement could not be saved, so nothing was changed. Please try again.';
                }

                if ($savedId !== null) {   // saved: log, tell the admin and leave (the redirect ends the script)
                    Activity::log($isNew ? 'achievement_created' : 'achievement_updated', 'achievement', $savedId, ($isNew ? 'Created' : 'Updated') . ' achievement “' . $form['title'] . '”');
                    Session::flash('notice', 'Achievement saved.');
                    Auth::redirect(($_POST['after'] ?? '') === 'close' ? 'admin/achievements.php' : 'admin/achievement-edit.php?id=' . $savedId);
                }
            }

            // Something failed: remove the files uploaded a moment ago so nothing is left behind
            foreach ($created as $mediaId) {
                try {
                    Uploader::discard($mediaId);
                } catch (Throwable) {
                    // best effort
                }
            }
        }
    }
}

// ---------- Attachment rows for display ----------
$attById = [];
foreach ($existingAtt as $att) {
    $attById[(int) $att['id']] = $att;
}
$displayRows = [];
if ($attRows !== null) {
    foreach ($attRows as $row) {
        $displayRows[] = ['att' => $attById[$row['id']], 'caption' => $row['caption'], 'public' => $row['public'], 'removed' => $row['remove']];
    }
} else {
    foreach ($existingAtt as $att) {
        $displayRows[] = ['att' => $att, 'caption' => (string) ($att['caption'] ?? ''), 'public' => (int) $att['is_public'], 'removed' => false];
    }
}

$categories = AchievementsAdmin::categories();

// ---------- Small render helpers ----------
$val  = static fn (string $key): string => (string) ($form[$key] ?? '');
$err  = static fn (string $key): string => isset($errors[$key]) ? '<div class="field-error" id="err-' . e($key) . '" role="alert">' . e($errors[$key]) . '</div>' : '';
$aria = static fn (string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '';

$pageTitle = $isNew ? 'New achievement' : 'Edit achievement';
AdminLayout::begin($admin, $pageTitle, 'achievements.php');

AdminLayout::heading(
    'Achievements',
    $isNew ? 'New <em>achievement</em>' : 'Edit <em>achievement</em>',
    '<a class="btn-pf btn-pf-outline btn-pf-sm" href="' . e(url('admin/achievements.php')) . '"><i class="bi bi-arrow-left" aria-hidden="true"></i> All achievements</a>'
);
?>

<?php if ($errors !== []): ?>
    <div class="alert-pf alert-pf--error" role="alert">
        <strong><?= isset($errors['_form']) ? e($errors['_form']) : 'Please fix the highlighted fields.' ?></strong>
        <?php if (!isset($errors['_form']) && isset($errors['uploads'])): ?>
            <br><?= e($errors['uploads']) ?> Selected files were not kept, so please choose them again.
        <?php endif; ?>
    </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" action="<?= e(url('admin/achievement-edit.php') . (!$isNew ? '?id=' . (int) $achievement['id'] : '')) ?>"
      class="pe-form" id="achievementForm" data-guard>
    <?= Session::csrfField() ?>

    <div class="pe-layout">
        <div class="pe-main">

            <section class="card-pf pe-card" aria-labelledby="ac-basics">
                <h2 id="ac-basics" class="pe-card__title">The <em>basics</em></h2>
                <p class="field-help">Only enter what is true. Anything you leave empty shows as “to be added” on the website (or stays hidden, depending on your settings).</p>

                <div class="form-field">
                    <label class="field-label" for="ac-title">Title <span class="field-req">required</span></label>
                    <input class="input-pf" type="text" id="ac-title" name="title" value="<?= e($val('title')) ?>" maxlength="200" required<?= $aria('title') ?>>
                    <?= $err('title') ?>
                </div>

                <div class="form-grid">
                    <div class="form-field">
                        <label class="field-label" for="ac-cat">Category</label>
                        <select class="input-pf" id="ac-cat" name="category_id"<?= $aria('category_id') ?>>
                            <option value="0">— none —</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= e($cat['id']) ?>"<?= (int) $val('category_id') === (int) $cat['id'] ? ' selected' : '' ?>><?= e((string) $cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= $err('category_id') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ac-award">Award label <span class="field-hint">(e.g. Champion)</span></label>
                        <input class="input-pf" type="text" id="ac-award" name="award_label" value="<?= e($val('award_label')) ?>" maxlength="120"<?= $aria('award_label') ?>>
                        <?= $err('award_label') ?>
                    </div>
                </div>

                <div class="form-field">
                    <label class="field-label" for="ac-desc">Description</label>
                    <textarea class="input-pf" id="ac-desc" name="description" rows="5" maxlength="3000"<?= $aria('description') ?>><?= e($val('description')) ?></textarea>
                    <div class="form-field__foot"><?= $err('description') ?: '<span></span>' ?><span class="char-count" data-counter-for="ac-desc"></span></div>
                </div>
            </section>

            <section class="card-pf pe-card" aria-labelledby="ac-event">
                <h2 id="ac-event" class="pe-card__title">Event &amp; <em>issuer</em></h2>

                <div class="form-grid">
                    <div class="form-field">
                        <label class="field-label" for="ac-org">Issuer / organizer</label>
                        <input class="input-pf" type="text" id="ac-org" name="organizer" value="<?= e($val('organizer')) ?>" maxlength="200"<?= $aria('organizer') ?>>
                        <?= $err('organizer') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ac-event-name">Event name</label>
                        <input class="input-pf" type="text" id="ac-event-name" name="event_name" value="<?= e($val('event_name')) ?>" maxlength="200"<?= $aria('event_name') ?>>
                        <?= $err('event_name') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ac-loc">Venue / location</label>
                        <input class="input-pf" type="text" id="ac-loc" name="location" value="<?= e($val('location')) ?>" maxlength="200"<?= $aria('location') ?>>
                        <?= $err('location') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ac-url">Verification URL</label>
                        <input class="input-pf" type="url" id="ac-url" name="verification_url" value="<?= e($val('verification_url')) ?>" maxlength="500" placeholder="https://…"<?= $aria('verification_url') ?>>
                        <?= $err('verification_url') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ac-date">Date received</label>
                        <input class="input-pf" type="date" id="ac-date" name="date_received" value="<?= e($val('date_received')) ?>"<?= $aria('date_received') ?>>
                        <?= $err('date_received') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ac-date-label">Date as text <span class="field-hint">(shown instead of the date, e.g. “March 2026”)</span></label>
                        <input class="input-pf" type="text" id="ac-date-label" name="date_label" value="<?= e($val('date_label')) ?>" maxlength="80"<?= $aria('date_label') ?>>
                        <?= $err('date_label') ?>
                    </div>
                </div>
            </section>

            <section class="card-pf pe-card" aria-labelledby="ac-files">
                <h2 id="ac-files" class="pe-card__title">Certificates &amp; <em>attachments</em></h2>
                <p class="field-help">Images: JPG, PNG or WebP up to 5 MB (resized and cleaned). PDFs up to 10 MB. Files marked “Show on the website” are visible to visitors.</p>

                <?php if ($displayRows !== []): ?>
                    <ul class="shot-list" id="attList">
                        <?php foreach ($displayRows as $row): ?>
                            <?php
                            $att     = $row['att'];
                            $attId   = (int) $att['id'];
                            $isImage = str_starts_with((string) $att['mime_type'], 'image/');
                            $attUrl  = Media::url($att);
                            ?>
                            <li class="shot" data-shot>
                                <input type="hidden" name="att_order[]" value="<?= $attId ?>">
                                <span class="shot__img">
                                    <?php if ($isImage && $attUrl !== null): ?><img src="<?= e($attUrl) ?>" alt="" loading="lazy">
                                    <?php else: ?><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i><?php endif; ?>
                                </span>
                                <div class="shot__body">
                                    <span class="att-meta">
                                        <span class="chip chip--sm"><?= e(AchievementsAdmin::TYPES[(string) $att['attachment_type']] ?? 'File') ?></span>
                                        <?php if ($attUrl !== null): ?><a href="<?= e($attUrl) ?>" target="_blank" rel="noopener"><?= e((string) $att['original_name']) ?></a>
                                        <?php else: ?><span class="text-muted-pf"><?= e((string) $att['original_name']) ?> (file missing)</span><?php endif; ?>
                                    </span>
                                    <label class="visually-hidden" for="att-cap-<?= $attId ?>">Caption</label>
                                    <input class="input-pf" type="text" id="att-cap-<?= $attId ?>" name="att_caption[<?= $attId ?>]" value="<?= e($row['caption']) ?>" maxlength="255" placeholder="Caption (optional)">
                                    <label class="check-inline"><input type="checkbox" name="att_public[<?= $attId ?>]" value="1"<?= $row['public'] === 1 ? ' checked' : '' ?>> Show on the website</label>
                                    <label class="check-inline"><input type="checkbox" name="att_remove[<?= $attId ?>]" value="1"<?= $row['removed'] ? ' checked' : '' ?>> Remove from this achievement</label>
                                </div>
                                <div class="shot__move">
                                    <button type="button" class="act-btn" data-shot-up title="Move earlier" aria-label="Move this file earlier"><i class="bi bi-arrow-up" aria-hidden="true"></i></button>
                                    <button type="button" class="act-btn" data-shot-down title="Move later" aria-label="Move this file later"><i class="bi bi-arrow-down" aria-hidden="true"></i></button>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="field-help">Removed files stay in the Media library (unused) until you delete them there.</p>
                <?php endif; ?>

                <div class="upload-grid">
                    <div class="form-field">
                        <label class="field-label" for="ac-cert-img">Certificate image</label>
                        <input class="input-pf" type="file" id="ac-cert-img" name="cert_image" accept="image/jpeg,image/png,image/webp" data-names="namesCertImg">
                        <p class="field-help">The main picture on the card. A new one replaces the current certificate image.</p>
                        <ul class="file-names" id="namesCertImg" aria-live="polite"></ul>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ac-cert-pdf">Certificate PDF</label>
                        <input class="input-pf" type="file" id="ac-cert-pdf" name="cert_pdf" accept="application/pdf" data-names="namesCertPdf">
                        <p class="field-help">A new one replaces the current certificate PDF.</p>
                        <ul class="file-names" id="namesCertPdf" aria-live="polite"></ul>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ac-photos">Photos</label>
                        <input class="input-pf" type="file" id="ac-photos" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple data-names="namesPhotos">
                        <p class="field-help">Event or award photos (gallery thumbnails). Hold Ctrl to select several.</p>
                        <ul class="file-names" id="namesPhotos" aria-live="polite"></ul>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ac-support">Supporting files</label>
                        <input class="input-pf" type="file" id="ac-support" name="supporting[]" accept="image/jpeg,image/png,image/webp,application/pdf" multiple data-names="namesSupport">
                        <p class="field-help">Images or PDFs, up to <?= e(AchievementsAdmin::MAX_NEW) ?> photos and supporting files per save.</p>
                        <ul class="file-names" id="namesSupport" aria-live="polite"></ul>
                    </div>
                </div>
                <?= $err('uploads') ?>
            </section>
        </div>

        <aside class="pe-aside">
            <section class="card-pf pe-card" aria-labelledby="ac-publish">
                <h2 id="ac-publish" class="pe-card__title">Publishing</h2>

                <div class="form-field">
                    <label class="field-label" for="ac-status">Status</label>
                    <select class="input-pf" id="ac-status" name="status"<?= $aria('status') ?>>
                        <option value="draft"<?= $val('status') === 'draft' ? ' selected' : '' ?>>Draft (hidden)</option>
                        <option value="published"<?= $val('status') === 'published' ? ' selected' : '' ?>>Published (visible)</option>
                        <option value="archived"<?= $val('status') === 'archived' ? ' selected' : '' ?>>Archived (hidden)</option>
                    </select>
                    <?= $err('status') ?>
                </div>

                <label class="check-inline"><input type="checkbox" name="is_featured" value="1"<?= (int) $val('is_featured') === 1 ? ' checked' : '' ?>> Featured (full-width card, shown first)</label>
            </section>
        </aside>
    </div>

    <div class="pe-savebar">
        <button type="submit" name="after" value="stay" class="btn-pf btn-pf-primary"><i class="bi bi-check2" aria-hidden="true"></i> Save</button>
        <button type="submit" name="after" value="close" class="btn-pf btn-pf-outline">Save &amp; close</button>
        <a class="btn-pf btn-pf-outline" href="<?= e(url('admin/achievements.php')) ?>">Cancel</a>
    </div>
</form>

<?php
AdminLayout::end(['js/admin-achievements.js']);