<?php
// admin/experience.php

declare(strict_types=1);

/**
 * Admin: experience (employment timeline + freelance).
 *   experience.php          the list
 *   experience.php?new=1    new entry form
 *   experience.php?id=3     edit form
 * Every change is a POST with a CSRF token; GET never changes anything.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin   = Auth::require();
$adminId = (int) $admin['id'];
$self    = 'admin/experience.php';

$defaults = [
    'entry_type' => 'employment', 'position_title' => '', 'organization' => '', 'employment_type' => '', 'location' => '',
    'date_label' => '', 'is_current' => 0, 'summary' => '', 'status' => 'published', 'highlights_text' => '',
];
$form     = $defaults;
$errors   = [];
$formId   = max(0, (int) ($_GET['id'] ?? 0));
$showForm = isset($_GET['new']) || $formId > 0;

if ($formId > 0) {
    $entry = ExperienceAdmin::find($formId);
    if ($entry === null) {
        Session::flash('error', 'That entry was not found. It may have been deleted.');
        Auth::redirect($self);
    }
    foreach (array_keys($defaults) as $key) {
        $form[$key] = $entry[$key] ?? $defaults[$key];
    }
    $form['highlights_text'] = implode("\n", $entry['highlights']);
}

// ---------- Actions ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Session::verifyCsrf(Session::requestCsrf())) {
        Session::flash('error', 'Your page expired. Please try again.');
        Auth::redirect($self);
    }

    $action   = (string) ($_POST['action'] ?? '');
    $id       = (int) ($_POST['id'] ?? 0);
    $targets  = ['publish' => 'published', 'unpublish' => 'draft', 'archive' => 'archived', 'restore' => 'draft'];
    $verbs    = ['publish' => 'published', 'unpublish' => 'unpublished (it is a draft now)', 'archive' => 'archived', 'restore' => 'restored as a draft'];
    $redirect = null;

    try {
        if ($action === 'save') {
            $editing = $id > 0 ? $id : null;
            if ($editing !== null && ExperienceAdmin::find($editing) === null) {
                Session::flash('error', 'That entry no longer exists.');
                $redirect = $self;
            } else {
                $validated = ExperienceAdmin::validate($_POST);
                if ($validated['errors'] === []) {
                    $savedId = ExperienceAdmin::save($editing, $validated['fields'], $validated['highlights']);
                    Session::flash('notice', '“' . $validated['fields']['position_title'] . '” saved.');
                    Activity::log($editing === null ? 'experience_created' : 'experience_updated', 'experience', $savedId, ($editing === null ? 'Added' : 'Updated') . ' experience “' . $validated['fields']['position_title'] . '”');
                    $redirect = $self;
                } else {
                    $errors   = $validated['errors'];   // show the form again with what was typed
                    $form     = array_merge($form, $validated['fields']);
                    $formId   = $editing ?? 0;
                    $showForm = true;
                }
            }
        } elseif (isset($targets[$action])) {
            $title = ExperienceAdmin::setStatus($id, $targets[$action]);
            if ($title !== null) {
                Session::flash('notice', '“' . $title . '” was ' . $verbs[$action] . '.');
                Activity::log('experience_' . $action, 'experience', $id, ucfirst($action) . ' experience “' . $title . '”');
            } else {
                Session::flash('error', 'That entry no longer exists.');
            }
            $redirect = $self;
        } elseif ($action === 'move_up' || $action === 'move_down') {
            if (!ExperienceAdmin::move($id, $action === 'move_up' ? 'up' : 'down')) {
                Session::flash('error', 'That entry cannot be moved any further.');
            }
            $redirect = $self;
        } elseif ($action === 'delete') {
            $title = ExperienceAdmin::softDelete($id, $adminId);
            if ($title !== null) {
                Session::flash('notice', '“' . $title . '” was moved to the recycle bin. It can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days.');
                Activity::log('experience_delete', 'experience', $id, 'Deleted experience “' . $title . '” (recycle bin)');
            } else {
                Session::flash('error', 'That entry no longer exists.');
            }
            $redirect = $self;
        } else {
            Session::flash('error', 'Unknown action.');
            $redirect = $self;
        }
    } catch (Throwable $e) {
        error_log('admin/experience: ' . $e->getMessage());
        Session::flash('error', 'That action could not be completed.');
        $redirect = $self;
    }

    if ($redirect !== null) {
        Auth::redirect($redirect);
    }
}

$val  = static fn (string $key): string => (string) ($form[$key] ?? '');
$err  = static fn (string $key): string => isset($errors[$key]) ? '<div class="field-error" id="err-' . e($key) . '" role="alert">' . e($errors[$key]) . '</div>' : '';
$aria = static fn (string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '';

// =====================================================================
// The form
// =====================================================================
if ($showForm) {
    AdminLayout::begin($admin, $formId > 0 ? 'Edit experience' : 'New experience', 'experience.php');
    AdminLayout::heading(
        'Experience',
        $formId > 0 ? 'Edit <em>entry</em>' : 'New <em>entry</em>',
        '<a class="btn-pf btn-pf-outline btn-pf-sm" href="' . e(url($self)) . '"><i class="bi bi-arrow-left" aria-hidden="true"></i> All entries</a>'
    );
    ?>

<?php if ($errors !== []): ?>
    <div class="alert-pf alert-pf--error" role="alert"><strong>Please fix the highlighted fields.</strong></div>
<?php endif; ?>

<form method="post" action="<?= e(url($self . ($formId > 0 ? '?id=' . $formId : '?new=1'))) ?>" class="pe-form" id="experienceForm">
    <?= Session::csrfField() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= $formId ?>">

    <div class="pe-layout">
        <div class="pe-main">
            <section class="card-pf pe-card" aria-labelledby="ex-basics">
                <h2 id="ex-basics" class="pe-card__title">The <em>basics</em></h2>
                <p class="field-help">Only fill in what is true. Leave a field empty rather than guess: empty fields are simply not shown.</p>

                <div class="form-field">
                    <label class="field-label" for="ex-title">Position title <span class="field-req">required</span></label>
                    <input class="input-pf" type="text" id="ex-title" name="position_title" value="<?= e($val('position_title')) ?>" maxlength="160" required<?= $aria('position_title') ?>>
                    <?= $err('position_title') ?>
                </div>

                <div class="form-grid">
                    <div class="form-field">
                        <label class="field-label" for="ex-org">Employer / organization</label>
                        <input class="input-pf" type="text" id="ex-org" name="organization" value="<?= e($val('organization')) ?>" maxlength="200"<?= $aria('organization') ?>>
                        <?= $err('organization') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ex-date">Dates <span class="field-hint">(free text, e.g. “2023 – Present”)</span></label>
                        <input class="input-pf" type="text" id="ex-date" name="date_label" value="<?= e($val('date_label')) ?>" maxlength="80"<?= $aria('date_label') ?>>
                        <?= $err('date_label') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ex-etype">Employment type</label>
                        <input class="input-pf" type="text" id="ex-etype" name="employment_type" value="<?= e($val('employment_type')) ?>" maxlength="80" placeholder="Full-time, Contract…"<?= $aria('employment_type') ?>>
                        <?= $err('employment_type') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ex-loc">Location</label>
                        <input class="input-pf" type="text" id="ex-loc" name="location" value="<?= e($val('location')) ?>" maxlength="160"<?= $aria('location') ?>>
                        <?= $err('location') ?>
                    </div>
                </div>

                <div class="form-field">
                    <label class="field-label" for="ex-summary">Summary</label>
                    <textarea class="input-pf" id="ex-summary" name="summary" rows="4" maxlength="2000"<?= $aria('summary') ?>><?= e($val('summary')) ?></textarea>
                    <?= $err('summary') ?>
                </div>
            </section>

            <section class="card-pf pe-card" aria-labelledby="ex-hl">
                <h2 id="ex-hl" class="pe-card__title">Responsibilities &amp; <em>highlights</em></h2>
                <div class="form-field">
                    <label class="field-label" for="ex-highlights">One per line <span class="field-hint">(up to <?= e(ExperienceAdmin::MAX_HIGHLIGHTS) ?>, shown as a bullet list)</span></label>
                    <textarea class="input-pf" id="ex-highlights" name="highlights" rows="7"<?= $aria('highlights') ?>><?= e($val('highlights_text')) ?></textarea>
                    <p class="field-help">Start a new line for every bullet. Each one can have up to 400 characters.</p>
                    <?= $err('highlights') ?>
                </div>
            </section>
        </div>

        <aside class="pe-aside">
            <section class="card-pf pe-card" aria-labelledby="ex-pub">
                <h2 id="ex-pub" class="pe-card__title">Publishing</h2>

                <div class="form-field">
                    <label class="field-label" for="ex-type">List</label>
                    <select class="input-pf" id="ex-type" name="entry_type"<?= $aria('entry_type') ?>>
                        <?php foreach (ExperienceAdmin::TYPES as $key => $label): ?>
                            <option value="<?= e($key) ?>"<?= $val('entry_type') === $key ? ' selected' : '' ?>><?= e($label) ?><?= $key === 'freelance' ? ' (separate block)' : ' (timeline)' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $err('entry_type') ?>
                </div>

                <div class="form-field">
                    <label class="field-label" for="ex-status">Status</label>
                    <select class="input-pf" id="ex-status" name="status"<?= $aria('status') ?>>
                        <option value="published"<?= $val('status') === 'published' ? ' selected' : '' ?>>Published (visible)</option>
                        <option value="draft"<?= $val('status') === 'draft' ? ' selected' : '' ?>>Draft (hidden)</option>
                        <option value="archived"<?= $val('status') === 'archived' ? ' selected' : '' ?>>Archived (hidden)</option>
                    </select>
                    <?= $err('status') ?>
                </div>

                <label class="check-inline"><input type="checkbox" name="is_current" value="1"<?= (int) $val('is_current') === 1 ? ' checked' : '' ?>> This is my current work (shows a “Current” badge)</label>
            </section>
        </aside>
    </div>

    <div class="pe-savebar">
        <button type="submit" class="btn-pf btn-pf-primary"><i class="bi bi-check2" aria-hidden="true"></i> Save</button>
        <a class="btn-pf btn-pf-outline" href="<?= e(url($self)) ?>">Cancel</a>
    </div>
</form>

    <?php
    AdminLayout::end();
    return;
}

// =====================================================================
// The list
// =====================================================================
$all    = ExperienceAdmin::all();
$byType = ['employment' => [], 'freelance' => []];
foreach ($all as $row) {
    $byType[(string) $row['entry_type']][] = $row;
}

/** One small POST form with an icon button. */
$btn = static function (string $action, int $id, string $icon, string $label, array $opts = []) use ($self): string {
    $confirm = (string) ($opts['confirm'] ?? '');
    return '<form method="post" action="' . e(url($self)) . '" class="act-form"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . Session::csrfField()
        . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="' . e($action) . '">'
        . '<button type="submit" class="act-btn ' . e((string) ($opts['class'] ?? '')) . '" title="' . e($label) . '" aria-label="' . e($label) . '"'
        . (!empty($opts['disabled']) ? ' disabled' : '') . '><i class="bi ' . e($icon) . '" aria-hidden="true"></i></button></form>';
};

AdminLayout::begin($admin, 'Experience', 'experience.php');
AdminLayout::heading(
    'Content',
    'Your <em>experience</em>',
    '<a class="btn-pf btn-pf-primary" href="' . e(url($self . '?new=1')) . '"><i class="bi bi-plus-lg" aria-hidden="true"></i> New entry</a>'
);

if ($all === []) {
    echo '<div class="adm-emptybox card-pf"><i class="bi bi-briefcase" aria-hidden="true"></i><p class="lead">No experience entries yet.</p>'
        . '<a class="btn-pf btn-pf-primary" href="' . e(url($self . '?new=1')) . '"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add your first entry</a></div>';
}

foreach (ExperienceAdmin::TYPES as $typeKey => $typeLabel):
    $items = $byType[$typeKey];
    if ($items === []) {
        continue;
    }
    $last = count($items) - 1;
    ?>
    <section class="sk-group" aria-label="<?= e($typeLabel) ?>">
        <div class="sk-group__head">
            <h2><?= $typeKey === 'freelance' ? 'Freelance <em>work</em>' : 'Employment <em>timeline</em>' ?></h2>
            <span class="chip chip--sm"><?= e(count($items)) ?> entr<?= count($items) === 1 ? 'y' : 'ies' ?></span>
        </div>

        <div class="adm-table-wrap card-pf">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th scope="col">Position</th>
                        <th scope="col">Dates</th>
                        <th scope="col">Status</th>
                        <th scope="col">Highlights</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $position => $row): ?>
                    <?php
                    $id       = (int) $row['id'];
                    $rowStat  = (string) $row['status'];
                    $editLink = url($self) . '?id=' . $id;
                    ?>
                    <tr>
                        <td data-label="Position">
                            <a class="proj-cell__title" href="<?= e($editLink) ?>"><?= e((string) $row['position_title']) ?></a>
                            <?php if ((int) $row['is_current'] === 1): ?><span class="chip chip--sm chip--solid">Current</span><?php endif; ?>
                            <small class="sk-note"><?= !empty($row['organization']) ? e((string) $row['organization']) : 'Employer not added yet' ?></small>
                        </td>
                        <td data-label="Dates" class="adm-nowrap"><?= !empty($row['date_label']) ? e((string) $row['date_label']) : '<span class="text-muted-pf">—</span>' ?></td>
                        <td data-label="Status"><span class="badge-status badge-status--<?= e($rowStat) ?>"><?= e(ucfirst($rowStat)) ?></span></td>
                        <td data-label="Highlights" class="adm-nowrap"><i class="bi bi-list-ul" aria-hidden="true"></i> <?= e((int) $row['highlight_count']) ?></td>
                        <td data-label="Actions">
                            <div class="adm-actions">
                                <a class="act-btn" href="<?= e($editLink) ?>" title="Edit" aria-label="Edit <?= e((string) $row['position_title']) ?>"><i class="bi bi-pencil" aria-hidden="true"></i></a>
                                <?= $btn('move_up', $id, 'bi-arrow-up', 'Move up', ['disabled' => $position === 0]) ?>
                                <?= $btn('move_down', $id, 'bi-arrow-down', 'Move down', ['disabled' => $position === $last]) ?>
                                <?php if ($rowStat === 'draft'): ?>
                                    <?= $btn('publish', $id, 'bi-eye', 'Publish') ?>
                                <?php elseif ($rowStat === 'published'): ?>
                                    <?= $btn('unpublish', $id, 'bi-eye-slash', 'Unpublish (make a draft)') ?>
                                <?php else: ?>
                                    <?= $btn('restore', $id, 'bi-arrow-counterclockwise', 'Restore as a draft') ?>
                                <?php endif; ?>
                                <?php if ($rowStat !== 'archived'): ?><?= $btn('archive', $id, 'bi-archive', 'Archive') ?><?php endif; ?>
                                <?= $btn('delete', $id, 'bi-trash3', 'Delete', ['class' => 'is-danger', 'confirm' => 'Delete “' . $row['position_title'] . '”? It moves to the recycle bin and can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days.']) ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endforeach; ?>

<?php if ($all !== []): ?>
    <p class="adm-note"><i class="bi bi-info-circle" aria-hidden="true"></i> Visitors see published entries only, in the order shown here. The employment list is a timeline; freelance entries appear in their own block.</p>
<?php endif; ?>

<?php
AdminLayout::end();