<?php
// admin/education.php

declare(strict_types=1);

/**
 * Admin: education.
 *   education.php          the list
 *   education.php?new=1    new entry form
 *   education.php?id=3     edit form
 * Every change is a POST with a CSRF token; GET never changes anything.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin   = Auth::require();
$adminId = (int) $admin['id'];
$self    = 'admin/education.php';

$defaults = [
    'institution' => '', 'program' => '', 'level' => '', 'location' => '', 'start_label' => '', 'end_label' => '',
    'status_label' => '', 'description' => '', 'status' => 'published',
];
$form     = $defaults;
$errors   = [];
$formId   = max(0, (int) ($_GET['id'] ?? 0));
$showForm = isset($_GET['new']) || $formId > 0;

if ($formId > 0) {
    $entry = EducationAdmin::find($formId);
    if ($entry === null) {
        Session::flash('error', 'That entry was not found. It may have been deleted.');
        Auth::redirect($self);
    }
    foreach (array_keys($defaults) as $key) {
        $form[$key] = $entry[$key] ?? $defaults[$key];
    }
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
            if ($editing !== null && EducationAdmin::find($editing) === null) {
                Session::flash('error', 'That entry no longer exists.');
                $redirect = $self;
            } else {
                $validated = EducationAdmin::validate($_POST);
                if ($validated['errors'] === []) {
                    $savedId = EducationAdmin::save($editing, $validated['fields']);
                    Session::flash('notice', '“' . $validated['fields']['institution'] . '” saved.');
                    Activity::log($editing === null ? 'education_created' : 'education_updated', 'education', $savedId, ($editing === null ? 'Added' : 'Updated') . ' education “' . $validated['fields']['institution'] . '”');
                    $redirect = $self;
                } else {
                    $errors   = $validated['errors'];   // show the form again with what was typed
                    $form     = array_merge($form, $validated['fields']);
                    $formId   = $editing ?? 0;
                    $showForm = true;
                }
            }
        } elseif (isset($targets[$action])) {
            $name = EducationAdmin::setStatus($id, $targets[$action]);
            if ($name !== null) {
                Session::flash('notice', '“' . $name . '” was ' . $verbs[$action] . '.');
                Activity::log('education_' . $action, 'education', $id, ucfirst($action) . ' education “' . $name . '”');
            } else {
                Session::flash('error', 'That entry no longer exists.');
            }
            $redirect = $self;
        } elseif ($action === 'move_up' || $action === 'move_down') {
            if (!EducationAdmin::move($id, $action === 'move_up' ? 'up' : 'down')) {
                Session::flash('error', 'That entry cannot be moved any further.');
            }
            $redirect = $self;
        } elseif ($action === 'delete') {
            $name = EducationAdmin::softDelete($id, $adminId);
            if ($name !== null) {
                Session::flash('notice', '“' . $name . '” was moved to the recycle bin. It can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days.');
                Activity::log('education_delete', 'education', $id, 'Deleted education “' . $name . '” (recycle bin)');
            } else {
                Session::flash('error', 'That entry no longer exists.');
            }
            $redirect = $self;
        } else {
            Session::flash('error', 'Unknown action.');
            $redirect = $self;
        }
    } catch (Throwable $e) {
        error_log('admin/education: ' . $e->getMessage());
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
    AdminLayout::begin($admin, $formId > 0 ? 'Edit education' : 'New education', 'education.php');
    AdminLayout::heading(
        'Education',
        $formId > 0 ? 'Edit <em>entry</em>' : 'New <em>entry</em>',
        '<a class="btn-pf btn-pf-outline btn-pf-sm" href="' . e(url($self)) . '"><i class="bi bi-arrow-left" aria-hidden="true"></i> All entries</a>'
    );
    ?>

<?php if ($errors !== []): ?>
    <div class="alert-pf alert-pf--error" role="alert"><strong>Please fix the highlighted fields.</strong></div>
<?php endif; ?>

<form method="post" action="<?= e(url($self . ($formId > 0 ? '?id=' . $formId : '?new=1'))) ?>" class="pe-form" id="educationForm">
    <?= Session::csrfField() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= $formId ?>">

    <div class="pe-layout">
        <div class="pe-main">
            <section class="card-pf pe-card" aria-labelledby="ed-basics">
                <h2 id="ed-basics" class="pe-card__title">School <em>details</em></h2>
                <p class="field-help">Only fill in what is true. Empty fields are simply not shown on the website.</p>

                <div class="form-field">
                    <label class="field-label" for="ed-inst">School / institution <span class="field-req">required</span></label>
                    <input class="input-pf" type="text" id="ed-inst" name="institution" value="<?= e($val('institution')) ?>" maxlength="200" required<?= $aria('institution') ?>>
                    <?= $err('institution') ?>
                </div>

                <div class="form-field">
                    <label class="field-label" for="ed-program">Program / course</label>
                    <input class="input-pf" type="text" id="ed-program" name="program" value="<?= e($val('program')) ?>" maxlength="200"<?= $aria('program') ?>>
                    <?= $err('program') ?>
                </div>

                <div class="form-grid">
                    <div class="form-field">
                        <label class="field-label" for="ed-level">Level</label>
                        <input class="input-pf" type="text" id="ed-level" name="level" value="<?= e($val('level')) ?>" maxlength="80" placeholder="Bachelor's Degree"<?= $aria('level') ?>>
                        <?= $err('level') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ed-status-label">Progress label</label>
                        <input class="input-pf" type="text" id="ed-status-label" name="status_label" value="<?= e($val('status_label')) ?>" maxlength="80" placeholder="4th Year · In progress"<?= $aria('status_label') ?>>
                        <?= $err('status_label') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ed-start">Start <span class="field-hint">(free text, e.g. “2022”)</span></label>
                        <input class="input-pf" type="text" id="ed-start" name="start_label" value="<?= e($val('start_label')) ?>" maxlength="60"<?= $aria('start_label') ?>>
                        <?= $err('start_label') ?>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="ed-end">End <span class="field-hint">(free text, e.g. “Present”)</span></label>
                        <input class="input-pf" type="text" id="ed-end" name="end_label" value="<?= e($val('end_label')) ?>" maxlength="60"<?= $aria('end_label') ?>>
                        <?= $err('end_label') ?>
                    </div>
                </div>

                <div class="form-field">
                    <label class="field-label" for="ed-loc">Location</label>
                    <input class="input-pf" type="text" id="ed-loc" name="location" value="<?= e($val('location')) ?>" maxlength="160"<?= $aria('location') ?>>
                    <?= $err('location') ?>
                </div>

                <div class="form-field">
                    <label class="field-label" for="ed-desc">Description</label>
                    <textarea class="input-pf" id="ed-desc" name="description" rows="4" maxlength="2000"<?= $aria('description') ?>><?= e($val('description')) ?></textarea>
                    <?= $err('description') ?>
                </div>
            </section>
        </div>

        <aside class="pe-aside">
            <section class="card-pf pe-card" aria-labelledby="ed-pub">
                <h2 id="ed-pub" class="pe-card__title">Publishing</h2>
                <div class="form-field">
                    <label class="field-label" for="ed-status">Status</label>
                    <select class="input-pf" id="ed-status" name="status"<?= $aria('status') ?>>
                        <option value="published"<?= $val('status') === 'published' ? ' selected' : '' ?>>Published (visible)</option>
                        <option value="draft"<?= $val('status') === 'draft' ? ' selected' : '' ?>>Draft (hidden)</option>
                        <option value="archived"<?= $val('status') === 'archived' ? ' selected' : '' ?>>Archived (hidden)</option>
                    </select>
                    <?= $err('status') ?>
                </div>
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
$rows = EducationAdmin::all();
$last = count($rows) - 1;

/** One small POST form with an icon button. */
$btn = static function (string $action, int $id, string $icon, string $label, array $opts = []) use ($self): string {
    $confirm = (string) ($opts['confirm'] ?? '');
    return '<form method="post" action="' . e(url($self)) . '" class="act-form"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . Session::csrfField()
        . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="' . e($action) . '">'
        . '<button type="submit" class="act-btn ' . e((string) ($opts['class'] ?? '')) . '" title="' . e($label) . '" aria-label="' . e($label) . '"'
        . (!empty($opts['disabled']) ? ' disabled' : '') . '><i class="bi ' . e($icon) . '" aria-hidden="true"></i></button></form>';
};

AdminLayout::begin($admin, 'Education', 'education.php');
AdminLayout::heading(
    'Content',
    'Your <em>education</em>',
    '<a class="btn-pf btn-pf-primary" href="' . e(url($self . '?new=1')) . '"><i class="bi bi-plus-lg" aria-hidden="true"></i> New entry</a>'
);

if ($rows === []) {
    echo '<div class="adm-emptybox card-pf"><i class="bi bi-mortarboard" aria-hidden="true"></i><p class="lead">No education entries yet.</p>'
        . '<a class="btn-pf btn-pf-primary" href="' . e(url($self . '?new=1')) . '"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add your first entry</a></div>';
} else {
    ?>
<div class="adm-table-wrap card-pf">
    <table class="adm-table">
        <thead>
            <tr>
                <th scope="col">School</th>
                <th scope="col">Years</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="visually-hidden">Actions</span></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $position => $row): ?>
            <?php
            $id       = (int) $row['id'];
            $rowStat  = (string) $row['status'];
            $editLink = url($self) . '?id=' . $id;
            $years    = trim((string) $row['start_label'] . ((string) $row['start_label'] !== '' && (string) $row['end_label'] !== '' ? ' – ' : '') . (string) $row['end_label']);
            ?>
            <tr>
                <td data-label="School">
                    <a class="proj-cell__title" href="<?= e($editLink) ?>"><?= e((string) $row['institution']) ?></a>
                    <small class="sk-note"><?= !empty($row['program']) ? e((string) $row['program']) : 'Program not added yet' ?><?= !empty($row['status_label']) ? ' · ' . e((string) $row['status_label']) : '' ?></small>
                </td>
                <td data-label="Years" class="adm-nowrap"><?= $years !== '' ? e($years) : '<span class="text-muted-pf">—</span>' ?></td>
                <td data-label="Status"><span class="badge-status badge-status--<?= e($rowStat) ?>"><?= e(ucfirst($rowStat)) ?></span></td>
                <td data-label="Actions">
                    <div class="adm-actions">
                        <a class="act-btn" href="<?= e($editLink) ?>" title="Edit" aria-label="Edit <?= e((string) $row['institution']) ?>"><i class="bi bi-pencil" aria-hidden="true"></i></a>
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
                        <?= $btn('delete', $id, 'bi-trash3', 'Delete', ['class' => 'is-danger', 'confirm' => 'Delete “' . $row['institution'] . '”? It moves to the recycle bin and can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days.']) ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<p class="adm-note"><i class="bi bi-info-circle" aria-hidden="true"></i> Visitors see published entries only, in the order shown here. Certifications and training are managed under Achievements.</p>
    <?php
}

AdminLayout::end();