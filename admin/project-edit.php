<?php
// admin/project-edit.php

declare(strict_types=1);

/**
 * Admin: create or edit one project  (project-edit.php  or  project-edit.php?id=12).
 * Saves the project, its technologies, extra links, thumbnail and screenshots in one go.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin   = Auth::require();
$adminId = (int) $admin['id'];

// ---------- Load the project being edited ----------
$id      = (int) ($_GET['id'] ?? 0);
$project = null;
if ($id > 0) {
    $project = ProjectsAdmin::find($id);
    if ($project === null) {
        Session::flash('error', 'That project was not found. It may have been deleted.');
        Auth::redirect('admin/projects.php');
    }
}
$isNew = $project === null;

// ---------- Form state ----------
$defaults = [
    'title' => '', 'slug' => '', 'summary' => '', 'overview' => '', 'problem' => '', 'solution' => '',
    'responsibilities' => '', 'development_process' => '', 'outcomes' => '', 'category_id' => null, 'origin_id' => null,
    'platform' => '', 'progress_status' => 'completed', 'client_name' => '', 'is_confidential' => 0,
    'project_date_label' => '', 'live_url' => '', 'github_url' => '', 'is_featured' => 0, 'status' => 'draft',
];
$form = $defaults;
if ($project !== null) {
    foreach (array_keys($defaults) as $key) {
        $form[$key] = $project[$key] ?? $defaults[$key];
    }
}

$formLinks = [];
if ($project !== null) {
    foreach ($project['links'] as $link) {
        $formLinks[] = ['label' => (string) $link['label'], 'url' => (string) $link['url'], 'type' => (string) $link['type']];
    }
}
$formSkills     = $project['skill_ids'] ?? [];
$existingImages = $project['images'] ?? [];
$keep           = null;        // set after a POST: screenshots in the posted order
$errors         = [];

// ---------- Save ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (Uploader::postTooLarge()) {
        $errors['_form'] = 'The files you selected are bigger than this server accepts in one go (limit ' . (string) ini_get('post_max_size')
            . '). Choose fewer or smaller images.';
    } elseif (!Session::verifyCsrf(Session::requestCsrf())) {
        $errors['_form'] = 'Your page expired. Please reload the page and try again.';
    } else {
        $validated  = ProjectsAdmin::validate($_POST, $project !== null ? (int) $project['id'] : null);
        $errors     = $validated['errors'];
        $form       = array_merge($form, $validated['fields']);
        $formLinks  = $validated['links'];
        $formSkills = $validated['skills'];
        $keep       = ProjectsAdmin::readShots($_POST, $existingImages);

        $thumbFiles = Uploader::normalize($_FILES['thumbnail'] ?? null);
        $shotFiles  = Uploader::normalize($_FILES['screenshots'] ?? null);

        if (count($shotFiles) > ProjectsAdmin::MAX_NEW_SHOTS) {
            $errors['screenshots'] = 'Add at most ' . ProjectsAdmin::MAX_NEW_SHOTS . ' new screenshots at a time.';
        } elseif (count($keep) + count($shotFiles) > 30) {
            $errors['screenshots'] = 'A project can have up to 30 screenshots.';
        }

        if ($errors === []) {
            $created = [];      // media rows made during this request (removed again if anything fails)
            $thumbId = null;
            $newIds  = [];

            if ($thumbFiles !== []) {
                $result = Uploader::image($thumbFiles[0], 'projects', $form['title'] . ' thumbnail', $adminId);
                if ($result['ok']) {
                    $thumbId   = (int) $result['media_id'];
                    $created[] = $thumbId;
                } else {
                    $errors['thumbnail'] = $result['error'];
                }
            }
            foreach ($shotFiles as $file) {
                $result = Uploader::image($file, 'projects', $form['title'] . ' screenshot', $adminId);
                if ($result['ok']) {
                    $newIds[]  = (int) $result['media_id'];
                    $created[] = (int) $result['media_id'];
                } else {
                    $errors['screenshots'] = trim(($errors['screenshots'] ?? '') . ' ' . $result['error']);
                }
            }

            if ($errors === []) {
                $savedId = null;
                try {
                    $savedId = ProjectsAdmin::save(
                        $project !== null ? (int) $project['id'] : null,
                        $form, $validated['skills'], $validated['links'], $keep, $newIds, $thumbId,
                        !empty($_POST['remove_thumbnail'])
                    );
                } catch (Throwable $e) {
                    error_log('admin/project-edit save: ' . $e->getMessage());
                    $errors['_form'] = 'The project could not be saved, so nothing was changed. Please try again.';
                }

                if ($savedId !== null) {   // saved: log, tell the admin and leave (the redirect ends the script)
                    Activity::log($isNew ? 'project_created' : 'project_updated', 'project', $savedId, ($isNew ? 'Created' : 'Updated') . ' project “' . $form['title'] . '”');
                    Session::flash('notice', 'Project saved.');
                    Auth::redirect(($_POST['after'] ?? '') === 'close' ? 'admin/projects.php' : 'admin/project-edit.php?id=' . $savedId);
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

// ---------- Screenshot rows for display ----------
$imageById = [];
foreach ($existingImages as $image) {
    $imageById[(int) $image['id']] = $image;
}
$shotRows = [];
if ($keep !== null) {
    $keptIds = [];
    foreach ($keep as $item) {
        $shotRows[]            = ['img' => $imageById[$item['id']], 'caption' => $item['caption'], 'removed' => false];
        $keptIds[$item['id']]  = true;
    }
    foreach ($existingImages as $image) {
        if (!isset($keptIds[(int) $image['id']])) {
            $shotRows[] = ['img' => $image, 'caption' => (string) ($image['caption'] ?? ''), 'removed' => true];
        }
    }
} else {
    foreach ($existingImages as $image) {
        $shotRows[] = ['img' => $image, 'caption' => (string) ($image['caption'] ?? ''), 'removed' => false];
    }
}

// ---------- Choices ----------
$types       = ProjectsAdmin::categories('type', (int) ($form['category_id'] ?? 0));
$origins     = ProjectsAdmin::categories('origin', (int) ($form['origin_id'] ?? 0));
$skillGroups = ProjectsAdmin::skillGroups();
$thumbUrl    = ($project !== null && !empty($project['thumb_name']))
    ? Media::url(['stored_name' => $project['thumb_name'], 'folder' => $project['thumb_folder'], 'visibility' => $project['thumb_visibility']])
    : null;

while (count($formLinks) < 2) {
    $formLinks[] = ['label' => '', 'url' => '', 'type' => 'other'];
}

// ---------- Small render helpers ----------
$val  = static fn (string $key): string => (string) ($form[$key] ?? '');
$err  = static fn (string $key): string => isset($errors[$key]) ? '<div class="field-error" id="err-' . e($key) . '" role="alert">' . e($errors[$key]) . '</div>' : '';
$aria = static fn (string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '';

$linkRow = static function (array $row): string {
    $options = '';
    foreach (ProjectsAdmin::LINK_TYPES as $value => $label) {
        $options .= '<option value="' . e($value) . '"' . ($row['type'] === $value ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return '<div class="link-row" data-link-row>'
        . '<input class="input-pf" type="text" name="link_label[]" value="' . e($row['label']) . '" maxlength="80" placeholder="Label (e.g. Documentation)" aria-label="Link label">'
        . '<input class="input-pf" type="url" name="link_url[]" value="' . e($row['url']) . '" maxlength="500" placeholder="https://…" aria-label="Link address">'
        . '<select class="input-pf" name="link_type[]" aria-label="Link type">' . $options . '</select>'
        . '<button type="button" class="act-btn is-danger" data-link-remove title="Remove this link" aria-label="Remove this link"><i class="bi bi-x-lg" aria-hidden="true"></i></button>'
        . '</div>';
};

$pageTitle = $isNew ? 'New project' : 'Edit project';
AdminLayout::begin($admin, $pageTitle, 'projects.php');

$headActions = '<a class="btn-pf btn-pf-outline btn-pf-sm" href="' . e(url('admin/projects.php')) . '"><i class="bi bi-arrow-left" aria-hidden="true"></i> All projects</a>';
if (!$isNew && $project['status'] === 'published') {
    $headActions .= '<a class="btn-pf btn-pf-outline btn-pf-sm" href="' . e(project_url((string) $project['slug'])) . '" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> View on site</a>';
}
AdminLayout::heading('Projects', $isNew ? 'New <em>project</em>' : 'Edit <em>project</em>', $headActions);
?>

<?php if ($errors !== []): ?>
    <div class="alert-pf alert-pf--error" role="alert">
        <strong><?= isset($errors['_form']) ? e($errors['_form']) : 'Please fix the highlighted fields.' ?></strong>
        <?php if (!isset($errors['_form']) && (isset($errors['thumbnail']) || isset($errors['screenshots']))): ?>
            <br>Selected image files were not kept, so please choose them again.
        <?php endif; ?>
    </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" action="<?= e(url('admin/project-edit.php') . (!$isNew ? '?id=' . (int) $project['id'] : '')) ?>"
      class="pe-form" id="projectForm" data-guard>
    <?= Session::csrfField() ?>

    <div class="pe-layout">
        <div class="pe-main">

            <!-- ===== Basics ===== -->
            <section class="card-pf pe-card" aria-labelledby="pe-basics">
                <h2 id="pe-basics" class="pe-card__title">The <em>basics</em></h2>

                <div class="form-field">
                    <label class="field-label" for="pe-title">Title <span class="field-req">required</span></label>
                    <input class="input-pf" type="text" id="pe-title" name="title" value="<?= e($val('title')) ?>" maxlength="200" required<?= $aria('title') ?>>
                    <?= $err('title') ?>
                </div>

                <div class="form-field">
                    <label class="field-label" for="pe-slug">Web address (slug)</label>
                    <div class="slug-box">
                        <span class="slug-box__prefix">project.php?slug=</span>
                        <input class="input-pf" type="text" id="pe-slug" name="slug" value="<?= e($val('slug')) ?>" maxlength="200"
                               autocomplete="off" spellcheck="false" data-auto="<?= $isNew ? '1' : '0' ?>"<?= $aria('slug') ?>>
                    </div>
                    <p class="field-help">Made from the title automatically. Changing it later breaks links that were already shared.</p>
                    <?= $err('slug') ?>
                </div>

                <div class="form-field">
                    <label class="field-label" for="pe-summary">Short summary <span class="field-hint">(shown on the project card; needed to publish)</span></label>
                    <textarea class="input-pf" id="pe-summary" name="summary" rows="3" maxlength="400"<?= $aria('summary') ?>><?= e($val('summary')) ?></textarea>
                    <div class="form-field__foot"><?= $err('summary') ?: '<span></span>' ?><span class="char-count" data-counter-for="pe-summary"></span></div>
                </div>
            </section>

            <!-- ===== Case study ===== -->
            <section class="card-pf pe-card" aria-labelledby="pe-case">
                <h2 id="pe-case" class="pe-card__title">Case <em>study</em></h2>
                <p class="field-help">All optional. A blank line starts a new paragraph. Start every line of a paragraph with <code>- </code> to make a bullet list. Empty sections are hidden on the site.</p>
                <?php foreach (ProjectsAdmin::CASE_FIELDS as $key => $label): ?>
                    <div class="form-field">
                        <label class="field-label" for="pe-<?= e($key) ?>"><?= e($label) ?></label>
                        <textarea class="input-pf" id="pe-<?= e($key) ?>" name="<?= e($key) ?>" rows="5" maxlength="8000"<?= $aria($key) ?>><?= e($val($key)) ?></textarea>
                        <?= $err($key) ?>
                    </div>
                <?php endforeach; ?>
            </section>

            <!-- ===== Media ===== -->
            <section class="card-pf pe-card" aria-labelledby="pe-media">
                <h2 id="pe-media" class="pe-card__title">Images</h2>
                <p class="field-help"><?= e(Uploader::limitsHint()) ?> Metadata is removed from every image for your privacy.</p>

                <div class="form-field">
                    <span class="field-label">Thumbnail <span class="field-hint">(the picture on the project card)</span></span>
                    <div class="thumb-box">
                        <div class="thumb-box__preview" id="thumbPreview">
                            <?php if ($thumbUrl !== null): ?>
                                <img src="<?= e($thumbUrl) ?>" alt="Current thumbnail">
                            <?php else: ?>
                                <span class="thumb-box__empty"><i class="bi bi-image" aria-hidden="true"></i> No thumbnail</span>
                            <?php endif; ?>
                        </div>
                        <div class="thumb-box__controls">
                            <label class="visually-hidden" for="pe-thumb">Choose a thumbnail image</label>
                            <input class="input-pf" type="file" id="pe-thumb" name="thumbnail" accept="image/jpeg,image/png,image/webp"<?= $aria('thumbnail') ?>>
                            <?php if ($thumbUrl !== null): ?>
                                <label class="check-inline"><input type="checkbox" name="remove_thumbnail" value="1"> Remove the current thumbnail</label>
                            <?php endif; ?>
                            <?= $err('thumbnail') ?>
                        </div>
                    </div>
                </div>

                <div class="form-field">
                    <span class="field-label">Screenshots <span class="field-hint">(shown in the gallery on the project page)</span></span>

                    <?php if ($shotRows !== []): ?>
                        <ul class="shot-list" id="shotList">
                            <?php foreach ($shotRows as $row): ?>
                                <?php
                                $img    = $row['img'];
                                $imgId  = (int) $img['id'];
                                $imgUrl = Media::url(['stored_name' => $img['stored_name'], 'folder' => $img['folder'], 'visibility' => $img['visibility']]);
                                ?>
                                <li class="shot" data-shot>
                                    <input type="hidden" name="shot_order[]" value="<?= $imgId ?>">
                                    <span class="shot__img"><?php if ($imgUrl !== null): ?><img src="<?= e($imgUrl) ?>" alt="" loading="lazy"><?php else: ?><i class="bi bi-image" aria-hidden="true"></i><?php endif; ?></span>
                                    <div class="shot__body">
                                        <label class="visually-hidden" for="shot-cap-<?= $imgId ?>">Caption for this screenshot</label>
                                        <input class="input-pf" type="text" id="shot-cap-<?= $imgId ?>" name="shot_caption[<?= $imgId ?>]" value="<?= e($row['caption']) ?>" maxlength="255" placeholder="Caption (optional)">
                                        <label class="check-inline"><input type="checkbox" name="shot_remove[<?= $imgId ?>]" value="1"<?= $row['removed'] ? ' checked' : '' ?>> Remove from this project</label>
                                    </div>
                                    <div class="shot__move">
                                        <button type="button" class="act-btn" data-shot-up title="Move earlier" aria-label="Move this screenshot earlier"><i class="bi bi-arrow-up" aria-hidden="true"></i></button>
                                        <button type="button" class="act-btn" data-shot-down title="Move later" aria-label="Move this screenshot later"><i class="bi bi-arrow-down" aria-hidden="true"></i></button>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="field-help">Removed screenshots stay in the Media library (unused) until you delete them there.</p>
                    <?php endif; ?>

                    <label class="visually-hidden" for="pe-shots">Add screenshots</label>
                    <input class="input-pf" type="file" id="pe-shots" name="screenshots[]" accept="image/jpeg,image/png,image/webp" multiple<?= $aria('screenshots') ?>>
                    <p class="field-help">Up to <?= e(ProjectsAdmin::MAX_NEW_SHOTS) ?> new screenshots per save. Hold Ctrl (or Shift) to select several.</p>
                    <ul class="file-names" id="shotNames" aria-live="polite"></ul>
                    <?= $err('screenshots') ?>
                </div>
            </section>

            <!-- ===== Links ===== -->
            <section class="card-pf pe-card" aria-labelledby="pe-links">
                <h2 id="pe-links" class="pe-card__title">Links</h2>

                <div class="form-grid">
                    <div class="form-field">
                        <label class="field-label" for="pe-live">Live demo address</label>
                        <input class="input-pf" type="url" id="pe-live" name="live_url" value="<?= e($val('live_url')) ?>" maxlength="500" placeholder="https://…"<?= $aria('live_url') ?>>
                        <?= $err('live_url') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="pe-github">GitHub address</label>
                        <input class="input-pf" type="url" id="pe-github" name="github_url" value="<?= e($val('github_url')) ?>" maxlength="500" placeholder="https://github.com/…"<?= $aria('github_url') ?>>
                        <?= $err('github_url') ?>
                    </div>
                </div>

                <div class="form-field">
                    <span class="field-label">More links <span class="field-hint">(download page, demo video, documentation… up to <?= e(ProjectsAdmin::MAX_LINKS) ?>)</span></span>
                    <div id="linkList" data-max="<?= e(ProjectsAdmin::MAX_LINKS) ?>">
                        <?php foreach ($formLinks as $row): ?><?= $linkRow($row) ?><?php endforeach; ?>
                    </div>
                    <button type="button" class="btn-pf btn-pf-outline btn-pf-sm" id="addLink"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add another link</button>
                    <?= $err('links') ?>
                    <template id="linkTemplate"><?= $linkRow(['label' => '', 'url' => '', 'type' => 'other']) ?></template>
                </div>
            </section>

            <!-- ===== Technologies ===== -->
            <section class="card-pf pe-card" aria-labelledby="pe-tech">
                <h2 id="pe-tech" class="pe-card__title">Technologies <em>used</em></h2>
                <?php if ($skillGroups === []): ?>
                    <p class="text-muted-pf">No technologies exist yet. They come from your Skills.</p>
                <?php else: ?>
                    <?php foreach ($skillGroups as $groupName => $skills): ?>
                        <fieldset class="tech-group">
                            <legend><?= e((string) $groupName) ?></legend>
                            <div class="check-grid">
                                <?php foreach ($skills as $skill): ?>
                                    <?php $skillId = (int) $skill['id']; ?>
                                    <label class="check-pill">
                                        <input type="checkbox" name="skills[]" value="<?= $skillId ?>"<?= in_array($skillId, $formSkills, true) ? ' checked' : '' ?>>
                                        <span><?php if (!empty($skill['icon_class'])): ?><i class="<?= e((string) $skill['icon_class']) ?>" aria-hidden="true"></i> <?php endif; ?><?= e((string) $skill['name']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        </div>

        <aside class="pe-aside">
            <section class="card-pf pe-card" aria-labelledby="pe-publish">
                <h2 id="pe-publish" class="pe-card__title">Publishing</h2>

                <div class="form-field">
                    <label class="field-label" for="pe-status">Status</label>
                    <select class="input-pf" id="pe-status" name="status"<?= $aria('status') ?>>
                        <option value="draft"<?= $val('status') === 'draft' ? ' selected' : '' ?>>Draft (hidden)</option>
                        <option value="published"<?= $val('status') === 'published' ? ' selected' : '' ?>>Published (visible)</option>
                        <option value="archived"<?= $val('status') === 'archived' ? ' selected' : '' ?>>Archived (hidden)</option>
                    </select>
                    <?= $err('status') ?>
                </div>

                <label class="check-inline"><input type="checkbox" name="is_featured" value="1"<?= (int) $form['is_featured'] === 1 ? ' checked' : '' ?>> Featured (shown first)</label>
            </section>

            <section class="card-pf pe-card" aria-labelledby="pe-details">
                <h2 id="pe-details" class="pe-card__title">Details</h2>

                <div class="form-field">
                    <label class="field-label" for="pe-type">Project type</label>
                    <select class="input-pf" id="pe-type" name="category_id"<?= $aria('category_id') ?>>
                        <option value="0">— none —</option>
                        <?php foreach ($types as $type): ?>
                            <option value="<?= e($type['id']) ?>"<?= (int) ($form['category_id'] ?? 0) === (int) $type['id'] ? ' selected' : '' ?>><?= e((string) $type['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('category_id') ?>
                </div>

                <div class="form-field">
                    <label class="field-label" for="pe-origin">Origin</label>
                    <select class="input-pf" id="pe-origin" name="origin_id"<?= $aria('origin_id') ?>>
                        <option value="0">— none —</option>
                        <?php foreach ($origins as $origin): ?>
                            <option value="<?= e($origin['id']) ?>"<?= (int) ($form['origin_id'] ?? 0) === (int) $origin['id'] ? ' selected' : '' ?>><?= e((string) $origin['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('origin_id') ?>
                </div>

                <div class="form-field">
                    <label class="field-label" for="pe-platform">Platform</label>
                    <input class="input-pf" type="text" id="pe-platform" name="platform" value="<?= e($val('platform')) ?>" maxlength="120" placeholder="Web, Android, Windows…"<?= $aria('platform') ?>>
                    <?= $err('platform') ?>
                </div>

                <div class="form-field">
                    <label class="field-label" for="pe-progress">Progress</label>
                    <select class="input-pf" id="pe-progress" name="progress_status"<?= $aria('progress_status') ?>>
                        <?php foreach (ProjectsAdmin::PROGRESS as $value => $label): ?>
                            <option value="<?= e($value) ?>"<?= $val('progress_status') === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('progress_status') ?>
                </div>

                <div class="form-field">
                    <label class="field-label" for="pe-date">Timeframe <span class="field-hint">(free text, e.g. “2026”)</span></label>
                    <input class="input-pf" type="text" id="pe-date" name="project_date_label" value="<?= e($val('project_date_label')) ?>" maxlength="80"<?= $aria('project_date_label') ?>>
                    <?= $err('project_date_label') ?>
                </div>

                <div class="form-field">
                    <label class="field-label" for="pe-client">Client</label>
                    <input class="input-pf" type="text" id="pe-client" name="client_name" value="<?= e($val('client_name')) ?>" maxlength="160"<?= $aria('client_name') ?>>
                    <?= $err('client_name') ?>
                </div>

                <label class="check-inline"><input type="checkbox" name="is_confidential" value="1"<?= (int) $form['is_confidential'] === 1 ? ' checked' : '' ?>> Confidential (hides the client name on the site)</label>
            </section>
        </aside>
    </div>

    <div class="pe-savebar">
        <button type="submit" name="after" value="stay" class="btn-pf btn-pf-primary"><i class="bi bi-check2" aria-hidden="true"></i> Save</button>
        <button type="submit" name="after" value="close" class="btn-pf btn-pf-outline">Save &amp; close</button>
        <a class="btn-pf btn-pf-outline" href="<?= e(url('admin/projects.php')) ?>">Cancel</a>
    </div>
</form>

<?php
AdminLayout::end(['js/admin-projects.js']);
