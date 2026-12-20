<?php
// admin/skills.php

declare(strict_types=1);

/**
 * Admin: skills and skill categories (one page).
 *   skills.php            add form + list grouped by category
 *   skills.php?edit=5     the same form filled with skill 5
 * A skill can use a Devicon / Bootstrap icon class OR an uploaded icon image (the image wins).
 * Every change is a POST with a CSRF token; GET never changes anything.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin   = Auth::require();
$adminId = (int) $admin['id'];
$self    = 'admin/skills.php';

$defaults = ['name' => '', 'category_id' => 0, 'icon_class' => '', 'description' => '', 'proficiency_note' => '', 'status' => 'published', 'is_featured' => 0, 'in_marquee' => 1];
$form     = $defaults;
$errors   = [];
$editId   = max(0, (int) ($_GET['edit'] ?? 0));

if ($editId > 0) {
    $skill = SkillsAdmin::find($editId);
    if ($skill === null) {
        Session::flash('error', 'That skill was not found. It may have been deleted.');
        Auth::redirect($self);
    }
    foreach (array_keys($defaults) as $key) {
        $form[$key] = $skill[$key] ?? $defaults[$key];
    }
}

// ---------- Actions ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (Uploader::postTooLarge()) {
        Session::flash('error', 'The image is bigger than this server accepts in one go (limit ' . (string) ini_get('post_max_size') . ').');
        Auth::redirect($self);
    }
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
            if ($editing !== null && SkillsAdmin::find($editing) === null) {
                Session::flash('error', 'That skill no longer exists.');
                $redirect = $self;
            } else {
                $validated = SkillsAdmin::validate($_POST, $editing);
                $errors    = $validated['errors'];
                $form      = array_merge($form, $validated['fields']);
                $editId    = $editing ?? 0;
                $created   = null;

                $files = Uploader::normalize($_FILES['icon'] ?? null);
                if ($errors === [] && $files !== []) {
                    $result = Uploader::image($files[0], 'skills', $validated['fields']['name'] . ' icon', $adminId);
                    if ($result['ok']) {
                        $created = (int) $result['media_id'];
                    } else {
                        $errors['icon'] = $result['error'];
                    }
                }

                if ($errors === []) {
                    try {
                        $savedId = SkillsAdmin::save($editing, $validated['fields'], $created, !empty($_POST['remove_icon']));
                        Session::flash('notice', 'Skill “' . $validated['fields']['name'] . '” saved.');
                        Activity::log($editing === null ? 'skill_created' : 'skill_updated', 'skill', $savedId, ($editing === null ? 'Added' : 'Updated') . ' skill “' . $validated['fields']['name'] . '”');
                        $redirect = $self;
                    } catch (Throwable $e) {
                        error_log('admin/skills save: ' . $e->getMessage());
                        $errors['_form'] = 'The skill could not be saved, so nothing was changed. Please try again.';
                        if ($created !== null) {
                            try {
                                Uploader::discard($created);
                            } catch (Throwable) {
                                // best effort
                            }
                        }
                    }
                }
            }
        } elseif (isset($targets[$action])) {
            $name = SkillsAdmin::setStatus($id, $targets[$action]);
            if ($name !== null) {
                Session::flash('notice', '“' . $name . '” was ' . $verbs[$action] . '.');
                Activity::log('skill_' . $action, 'skill', $id, ucfirst($action) . ' skill “' . $name . '”');
            } else {
                Session::flash('error', 'That skill no longer exists.');
            }
            $redirect = $self;
        } elseif ($action === 'feature') {
            $result = SkillsAdmin::toggleFeatured($id);
            if ($result !== null) {
                Session::flash('notice', '“' . $result['name'] . '” is ' . ($result['featured'] ? 'now featured.' : 'no longer featured.'));
                Activity::log('skill_feature', 'skill', $id, ($result['featured'] ? 'Featured' : 'Unfeatured') . ' skill “' . $result['name'] . '”');
            } else {
                Session::flash('error', 'That skill no longer exists.');
            }
            $redirect = $self;
        } elseif ($action === 'move_up' || $action === 'move_down') {
            if (!SkillsAdmin::move($id, $action === 'move_up' ? 'up' : 'down')) {
                Session::flash('error', 'That skill cannot be moved any further.');
            }
            $redirect = $self;
        } elseif ($action === 'delete') {
            $name = SkillsAdmin::softDelete($id, $adminId);
            if ($name !== null) {
                Session::flash('notice', '“' . $name . '” was moved to the recycle bin. It can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days.');
                Activity::log('skill_delete', 'skill', $id, 'Deleted skill “' . $name . '” (recycle bin)');
            } else {
                Session::flash('error', 'That skill no longer exists.');
            }
            $redirect = $self;
        } elseif ($action === 'cat_add') {
            $problem = SkillsAdmin::addCategory((string) ($_POST['name'] ?? ''));
            if ($problem === null) {
                Session::flash('notice', 'Category added.');
                Activity::log('skill_category_add', 'skill_category', null, 'Added a skill category');
            } else {
                Session::flash('error', $problem);
            }
            $redirect = $self;
        } elseif ($action === 'cat_rename') {
            $problem = SkillsAdmin::renameCategory($id, (string) ($_POST['name'] ?? ''));
            if ($problem === null) {
                Session::flash('notice', 'Category renamed.');
                Activity::log('skill_category_rename', 'skill_category', $id, 'Renamed a skill category');
            } else {
                Session::flash('error', $problem);
            }
            $redirect = $self;
        } elseif ($action === 'cat_toggle') {
            SkillsAdmin::toggleCategory($id);
            Session::flash('notice', 'Category visibility changed.');
            Activity::log('skill_category_toggle', 'skill_category', $id, 'Toggled a skill category');
            $redirect = $self;
        } elseif ($action === 'cat_move_up' || $action === 'cat_move_down') {
            if (!SkillsAdmin::moveCategory($id, $action === 'cat_move_up' ? 'up' : 'down')) {
                Session::flash('error', 'That category cannot be moved any further.');
            }
            $redirect = $self;
        } elseif ($action === 'cat_delete') {
            $problem = SkillsAdmin::deleteCategory($id);
            if ($problem === null) {
                Session::flash('notice', 'Category deleted.');
                Activity::log('skill_category_delete', 'skill_category', $id, 'Deleted a skill category');
            } else {
                Session::flash('error', $problem);
            }
            $redirect = $self;
        } else {
            Session::flash('error', 'Unknown action.');
            $redirect = $self;
        }
    } catch (Throwable $e) {
        error_log('admin/skills: ' . $e->getMessage());
        Session::flash('error', 'That action could not be completed.');
        $redirect = $self;
    }

    if ($redirect !== null) {
        Auth::redirect($redirect);
    }
}

// ---------- Data ----------
$categories   = SkillsAdmin::categories();
$allSkills    = SkillsAdmin::skills();
$featured     = SkillsAdmin::featuredCount();
$editingSkill = $editId > 0 ? SkillsAdmin::find($editId) : null;
$hasUpload    = $editingSkill !== null && SkillIcon::url($editingSkill) !== null;

$groups = [];
foreach ($allSkills as $row) {
    $groups[(int) ($row['category_id'] ?? 0)][] = $row;
}
$catNames = [0 => 'No category'];
foreach ($categories as $cat) {
    $catNames[(int) $cat['id']] = (string) $cat['name'];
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

$val  = static fn (string $key): string => (string) ($form[$key] ?? '');
$err  = static fn (string $key): string => isset($errors[$key]) ? '<div class="field-error" id="err-' . e($key) . '" role="alert">' . e($errors[$key]) . '</div>' : '';
$aria = static fn (string $key): string => isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '';

AdminLayout::begin($admin, 'Skills', 'skills.php');
AdminLayout::heading('Content', 'Your <em>skills</em>');
?>

<div class="pe-layout">
    <div class="pe-main">

        <section class="card-pf pe-card" id="skillForm" aria-labelledby="sk-form-title">
            <h2 id="sk-form-title" class="pe-card__title"><?= $editId > 0 ? 'Edit <em>skill</em>' : 'Add a <em>skill</em>' ?></h2>

            <?php if (isset($errors['_form'])): ?><p class="alert-pf alert-pf--error" role="alert"><?= e($errors['_form']) ?></p>
            <?php elseif ($errors !== []): ?><p class="alert-pf alert-pf--error" role="alert">Please fix the highlighted fields.<?= isset($errors['icon']) ? ' The selected icon was not kept, so please choose it again.' : '' ?></p><?php endif; ?>

            <?php if ($categories === []): ?>
                <p class="alert-pf">Create a category first (on the right), then you can add skills to it.</p>
            <?php else: ?>
                <form method="post" enctype="multipart/form-data" action="<?= e(url($self . ($editId > 0 ? '?edit=' . $editId : ''))) ?>" class="form">
                    <?= Session::csrfField() ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" value="<?= $editId ?>">

                    <div class="form-grid">
                        <div class="form-field">
                            <label class="field-label" for="sk-name">Name <span class="field-req">required</span></label>
                            <input class="input-pf" type="text" id="sk-name" name="name" value="<?= e($val('name')) ?>" maxlength="100" required<?= $aria('name') ?>>
                            <?= $err('name') ?>
                        </div>
                        <div class="form-field">
                            <label class="field-label" for="sk-cat">Category <span class="field-req">required</span></label>
                            <select class="input-pf" id="sk-cat" name="category_id" required<?= $aria('category_id') ?>>
                                <option value="">Choose…</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= e($cat['id']) ?>"<?= (int) $val('category_id') === (int) $cat['id'] ? ' selected' : '' ?>><?= e((string) $cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= $err('category_id') ?>
                        </div>
                    </div>

                    <div class="form-field">
                        <span class="field-label">Icon</span>
                        <div class="icon-upload">
                            <?php if ($hasUpload): ?>
                                <span class="icon-upload__preview" title="Current uploaded icon"><?= SkillIcon::html($editingSkill) ?></span>
                            <?php endif; ?>
                            <div class="icon-upload__controls">
                                <label class="visually-hidden" for="sk-icon-file"><?= $hasUpload ? 'Replace the icon image' : 'Upload an icon image' ?></label>
                                <input class="input-pf" type="file" id="sk-icon-file" name="icon" accept="image/png,image/webp,image/jpeg"<?= $aria('icon') ?>>
                                <?php if ($hasUpload): ?>
                                    <label class="check-inline"><input type="checkbox" name="remove_icon" value="1"> Remove the uploaded icon</label>
                                <?php endif; ?>
                            </div>
                        </div>
                        <p class="field-help">Best: a square PNG with a transparent background, at least 128 × 128 px. It is shown at a fixed size everywhere, so any picture size works. An uploaded image is used instead of the icon class below.</p>
                        <?= $err('icon') ?>
                    </div>

                    <div class="form-grid">
                        <div class="form-field">
                            <label class="field-label" for="sk-icon">Icon class <span class="field-hint">(only used when no image is uploaded)</span></label>
                            <input class="input-pf" type="text" id="sk-icon" name="icon_class" value="<?= e($val('icon_class')) ?>" maxlength="100" placeholder="devicon-python-plain" autocomplete="off" spellcheck="false"<?= $aria('icon_class') ?>>
                            <p class="field-help">A Devicon class (<code>devicon-python-plain</code>) or a Bootstrap Icon (<code>bi bi-code-slash</code>). Not every tool has a Devicon, so upload an image for those.</p>
                            <?= $err('icon_class') ?>
                        </div>
                        <div class="form-field">
                            <label class="field-label" for="sk-note">Proficiency note <span class="field-hint">(optional, your own words)</span></label>
                            <input class="input-pf" type="text" id="sk-note" name="proficiency_note" value="<?= e($val('proficiency_note')) ?>" maxlength="120" placeholder="e.g. Basic"<?= $aria('proficiency_note') ?>>
                            <?= $err('proficiency_note') ?>
                        </div>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="sk-desc">Description <span class="field-hint">(optional, shown as a tooltip)</span></label>
                        <input class="input-pf" type="text" id="sk-desc" name="description" value="<?= e($val('description')) ?>" maxlength="500"<?= $aria('description') ?>>
                        <?= $err('description') ?>
                    </div>

                    <div class="form-grid">
                        <div class="form-field">
                            <label class="field-label" for="sk-status">Status</label>
                            <select class="input-pf" id="sk-status" name="status"<?= $aria('status') ?>>
                                <option value="published"<?= $val('status') === 'published' ? ' selected' : '' ?>>Published (visible)</option>
                                <option value="draft"<?= $val('status') === 'draft' ? ' selected' : '' ?>>Draft (hidden)</option>
                                <option value="archived"<?= $val('status') === 'archived' ? ' selected' : '' ?>>Archived (hidden)</option>
                            </select>
                            <?= $err('status') ?>
                        </div>
                        <div class="form-field">
                            <span class="field-label">Featured</span>
                            <label class="check-inline"><input type="checkbox" name="is_featured" value="1"<?= (int) $val('is_featured') === 1 ? ' checked' : '' ?>> Mark as featured</label>
                            <label class="check-inline"><input type="checkbox" name="in_marquee" value="1"<?= (int) $val('in_marquee') === 1 ? ' checked' : '' ?>> Show in the scrolling strip (home page)</label>
                        </div>
                    </div>

                    <div class="sk-form-actions">
                        <button type="submit" class="btn-pf btn-pf-primary"><i class="bi bi-check2" aria-hidden="true"></i> <?= $editId > 0 ? 'Save changes' : 'Add skill' ?></button>
                        <?php if ($editId > 0): ?><a class="btn-pf btn-pf-outline" href="<?= e(url($self)) ?>">Cancel</a><?php endif; ?>
                    </div>
                </form>
            <?php endif; ?>
        </section>

        <?php if ($allSkills === []): ?>
            <div class="adm-emptybox card-pf">
                <i class="bi bi-cpu" aria-hidden="true"></i>
                <p class="lead">No skills yet. Add your first one above.</p>
            </div>
        <?php endif; ?>

        <?php foreach ($groups as $catId => $items): ?>
            <section class="sk-group" aria-label="<?= e($catNames[$catId] ?? 'Skills') ?>">
                <div class="sk-group__head">
                    <h2><?= e($catNames[$catId] ?? 'No category') ?></h2>
                    <span class="chip chip--sm"><?= e(count($items)) ?> skill<?= count($items) === 1 ? '' : 's' ?></span>
                </div>

                <div class="adm-table-wrap card-pf">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th scope="col">Skill</th>
                                <th scope="col">Status</th>
                                <th scope="col">Projects</th>
                                <th scope="col"><span class="visually-hidden">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php $last = count($items) - 1; ?>
                        <?php foreach ($items as $position => $row): ?>
                            <?php
                            $id       = (int) $row['id'];
                            $isFeat   = (int) $row['is_featured'] === 1;
                            $rowStat  = (string) $row['status'];
                            $editLink = url($self) . '?edit=' . $id . '#skillForm';
                            ?>
                            <tr>
                                <td data-label="Skill">
                                    <span class="sk-name">
                                        <?= SkillIcon::html($row) ?>
                                        <span>
                                            <a href="<?= e($editLink) ?>"><?= e((string) $row['name']) ?></a>
                                            <?php if ($isFeat): ?><span class="chip chip--sm chip--solid"><i class="bi bi-star-fill" aria-hidden="true"></i> Featured</span><?php endif; ?>
                                            <?php if (!empty($row['proficiency_note'])): ?><small class="sk-note"><?= e((string) $row['proficiency_note']) ?></small><?php endif; ?>
                                        </span>
                                    </span>
                                </td>
                                <td data-label="Status"><span class="badge-status badge-status--<?= e($rowStat) ?>"><?= e(ucfirst($rowStat)) ?></span></td>
                                <td data-label="Projects" class="adm-nowrap"><?= e((int) $row['project_count']) ?></td>
                                <td data-label="Actions">
                                    <div class="adm-actions">
                                        <a class="act-btn" href="<?= e($editLink) ?>" title="Edit" aria-label="Edit <?= e((string) $row['name']) ?>"><i class="bi bi-pencil" aria-hidden="true"></i></a>
                                        <?= $btn('feature', $id, $isFeat ? 'bi-star-fill' : 'bi-star', $isFeat ? 'Remove from featured' : 'Feature this skill', ['class' => $isFeat ? 'is-on' : '']) ?>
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
                                        <?= $btn('delete', $id, 'bi-trash3', 'Delete', ['class' => 'is-danger', 'confirm' => 'Delete “' . $row['name'] . '”? It moves to the recycle bin and can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days.']) ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endforeach; ?>

        <p class="adm-note"><i class="bi bi-info-circle" aria-hidden="true"></i> Visitors see published skills in published categories, in the order shown here. Archived and draft skills stay hidden. Featured has no visual effect on the new home design; it is kept for your own use.</p>
    </div>

    <aside class="pe-aside">
        <section class="card-pf pe-card" aria-labelledby="sk-cats-title">
            <h2 id="sk-cats-title" class="pe-card__title">Skill <em>categories</em></h2>
            <p class="field-help cat-panel__help">The filter groups shown on the website (Frontend, Backend…). A hidden category hides all its skills.</p>

            <?php if ($categories === []): ?>
                <p class="adm-empty">No categories yet.</p>
            <?php else: ?>
                <ul class="cat-list">
                    <?php $lastCat = count($categories) - 1; ?>
                    <?php foreach ($categories as $position => $cat): ?>
                        <?php
                        $catRowId = (int) $cat['id'];
                        $hidden   = (int) $cat['is_published'] === 0;
                        $count    = (int) $cat['skill_count'];
                        ?>
                        <li class="cat-row<?= $hidden ? ' is-inactive' : '' ?>">
                            <form method="post" action="<?= e(url($self)) ?>" class="cat-rename">
                                <?= Session::csrfField() ?>
                                <input type="hidden" name="action" value="cat_rename">
                                <input type="hidden" name="id" value="<?= $catRowId ?>">
                                <label class="visually-hidden" for="catn-<?= $catRowId ?>">Name of <?= e((string) $cat['name']) ?></label>
                                <input class="input-pf" type="text" id="catn-<?= $catRowId ?>" name="name" value="<?= e((string) $cat['name']) ?>" maxlength="100" required>
                                <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm">Save</button>
                            </form>
                            <div class="cat-row__meta">
                                <span class="chip chip--sm"><?= e($count) ?> skill<?= $count === 1 ? '' : 's' ?></span>
                                <?php if ($hidden): ?><span class="chip chip--sm">Hidden on site</span><?php endif; ?>
                            </div>
                            <div class="adm-actions">
                                <?= $btn('cat_move_up', $catRowId, 'bi-arrow-up', 'Move up', ['disabled' => $position === 0]) ?>
                                <?= $btn('cat_move_down', $catRowId, 'bi-arrow-down', 'Move down', ['disabled' => $position === $lastCat]) ?>
                                <?= $btn('cat_toggle', $catRowId, $hidden ? 'bi-eye-slash' : 'bi-eye', $hidden ? 'Show on the website again' : 'Hide from the website') ?>
                                <?= $btn('cat_delete', $catRowId, 'bi-trash3', (int) $cat['all_count'] > 0 ? 'Has skills, cannot be deleted' : 'Delete', [
                                    'class'    => 'is-danger',
                                    'disabled' => (int) $cat['all_count'] > 0,
                                    'confirm'  => 'Delete the category “' . $cat['name'] . '”?',
                                ]) ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <form method="post" action="<?= e(url($self)) ?>" class="cat-add">
                <?= Session::csrfField() ?>
                <input type="hidden" name="action" value="cat_add">
                <label class="visually-hidden" for="cat-new">New category name</label>
                <input class="input-pf" type="text" id="cat-new" name="name" maxlength="100" placeholder="New category name" required>
                <button type="submit" class="btn-pf btn-pf-primary btn-pf-sm"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add</button>
            </form>
        </section>
    </aside>
</div>

<?php
AdminLayout::end();