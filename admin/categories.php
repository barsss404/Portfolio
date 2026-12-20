<?php
// admin/categories.php

declare(strict_types=1);

/**
 * Admin: categories. Project types, project origins and achievement categories.
 * (Skill categories are managed together with skills in the Skills module.)
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin = Auth::require();

$self = 'admin/categories.php';

// ---------- Actions ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Session::verifyCsrf(Session::requestCsrf())) {
        Session::flash('error', 'Your page expired. Please try again.');
        Auth::redirect($self);
    }

    $action = (string) ($_POST['action'] ?? '');
    $set    = (string) ($_POST['set'] ?? '');
    $id     = (int) ($_POST['id'] ?? 0);

    try {
        if (!in_array($set, ['project', 'achievement'], true)) {
            Session::flash('error', 'Unknown category list.');
        } elseif ($action === 'add') {
            $name    = (string) ($_POST['name'] ?? '');
            $problem = Taxonomy::add($set, $name, (string) ($_POST['kind'] ?? 'type'));
            if ($problem === null) {
                Session::flash('notice', 'Category added.');
                Activity::log('category_add', 'category', null, 'Added ' . $set . ' category “' . mb_substr(trim($name), 0, 80) . '”');
            } else {
                Session::flash('error', $problem);
            }
        } elseif ($action === 'rename') {
            $problem = Taxonomy::rename($set, $id, (string) ($_POST['name'] ?? ''));
            if ($problem === null) {
                Session::flash('notice', 'Category renamed. Its web address stays the same, so existing links keep working.');
                Activity::log('category_rename', 'category', $id, 'Renamed a ' . $set . ' category');
            } else {
                Session::flash('error', $problem);
            }
        } elseif ($action === 'toggle' && $set === 'project') {
            Taxonomy::toggleActive($id);
            Session::flash('notice', 'Category visibility changed.');
            Activity::log('category_toggle', 'category', $id, 'Toggled a project category');
        } elseif ($action === 'move_up' || $action === 'move_down') {
            if (!Taxonomy::move($set, $id, $action === 'move_up' ? 'up' : 'down')) {
                Session::flash('error', 'That category cannot be moved any further.');
            }
        } elseif ($action === 'delete') {
            $problem = Taxonomy::delete($set, $id);
            if ($problem === null) {
                Session::flash('notice', 'Category deleted.');
                Activity::log('category_delete', 'category', $id, 'Deleted a ' . $set . ' category');
            } else {
                Session::flash('error', $problem);
            }
        } else {
            Session::flash('error', 'Unknown action.');
        }
    } catch (Throwable $e) {
        error_log('admin/categories: ' . $e->getMessage());
        Session::flash('error', 'That action could not be completed.');
    }

    Auth::redirect($self);
}

// ---------- Data ----------
$projectRows = Taxonomy::rows('project');
$panels = [
    [
        'set' => 'project', 'kind' => 'type', 'title' => 'Project <em>types</em>',
        'help' => 'What kind of software it is (Web Application, Mobile Application…). Shown as filter buttons on the Projects section.',
        'rows' => array_values(array_filter($projectRows, static fn (array $r): bool => $r['kind'] === 'type')),
    ],
    [
        'set' => 'project', 'kind' => 'origin', 'title' => 'Project <em>origins</em>',
        'help' => 'Where the project came from (Client, Academic, Personal…). Shown in the Origin filter.',
        'rows' => array_values(array_filter($projectRows, static fn (array $r): bool => $r['kind'] === 'origin')),
    ],
    [
        'set' => 'achievement', 'kind' => '', 'title' => 'Achievement <em>categories</em>',
        'help' => 'Hackathon, Certification, Technical training… A lock means the website itself relies on that category, so it can be renamed but not deleted.',
        'rows' => Taxonomy::rows('achievement'),
    ],
];

/** One small POST form with an icon button. */
$btn = static function (string $set, int $id, string $action, string $icon, string $label, array $opts = []) use ($self): string {
    $confirm = (string) ($opts['confirm'] ?? '');
    return '<form method="post" action="' . e(url($self)) . '" class="act-form"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . Session::csrfField()
        . '<input type="hidden" name="set" value="' . e($set) . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="' . e($action) . '">'
        . '<button type="submit" class="act-btn ' . e((string) ($opts['class'] ?? '')) . '" title="' . e($label) . '" aria-label="' . e($label) . '"'
        . (!empty($opts['disabled']) ? ' disabled' : '') . '><i class="bi ' . e($icon) . '" aria-hidden="true"></i></button></form>';
};

AdminLayout::begin($admin, 'Categories', 'categories.php');
AdminLayout::heading('Content', '<em>Categories</em>');
?>

<div class="cat-grid">
<?php foreach ($panels as $panelIndex => $panel): ?>
    <section class="card-pf cat-panel" aria-labelledby="cat-h<?= $panelIndex ?>">
        <h2 id="cat-h<?= $panelIndex ?>" class="pe-card__title"><?= $panel['title'] ?></h2>
        <p class="field-help cat-panel__help"><?= e($panel['help']) ?></p>

        <?php if ($panel['rows'] === []): ?>
            <p class="adm-empty">No categories yet.</p>
        <?php else: ?>
            <ul class="cat-list">
                <?php $last = count($panel['rows']) - 1; ?>
                <?php foreach ($panel['rows'] as $position => $row): ?>
                    <?php
                    $rowId     = (int) $row['id'];
                    $used      = (int) $row['used_count'];
                    $protected = $panel['set'] === 'achievement' && Taxonomy::isProtected((string) $row['slug']);
                    $inactive  = $panel['set'] === 'project' && (int) $row['is_active'] === 0;
                    ?>
                    <li class="cat-row<?= $inactive ? ' is-inactive' : '' ?>">
                        <form method="post" action="<?= e(url($self)) ?>" class="cat-rename">
                            <?= Session::csrfField() ?>
                            <input type="hidden" name="set" value="<?= e($panel['set']) ?>">
                            <input type="hidden" name="id" value="<?= $rowId ?>">
                            <input type="hidden" name="action" value="rename">
                            <label class="visually-hidden" for="cn-<?= $panelIndex ?>-<?= $rowId ?>">Name of <?= e((string) $row['name']) ?></label>
                            <input class="input-pf" type="text" id="cn-<?= $panelIndex ?>-<?= $rowId ?>" name="name" value="<?= e((string) $row['name']) ?>" maxlength="100" required>
                            <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm">Save</button>
                        </form>

                        <div class="cat-row__meta">
                            <span class="cat-row__slug" title="Web address (does not change when renamed)"><?= e((string) $row['slug']) ?></span>
                            <span class="chip chip--sm"><?= e($used) ?> item<?= $used === 1 ? '' : 's' ?></span>
                            <?php if ($protected): ?><span class="chip chip--sm" title="Used by the website itself"><i class="bi bi-lock" aria-hidden="true"></i> Built in</span><?php endif; ?>
                            <?php if ($inactive): ?><span class="chip chip--sm">Hidden in forms</span><?php endif; ?>
                        </div>

                        <div class="adm-actions">
                            <?= $btn($panel['set'], $rowId, 'move_up', 'bi-arrow-up', 'Move up', ['disabled' => $position === 0]) ?>
                            <?= $btn($panel['set'], $rowId, 'move_down', 'bi-arrow-down', 'Move down', ['disabled' => $position === $last]) ?>
                            <?php if ($panel['set'] === 'project'): ?>
                                <?= $btn('project', $rowId, 'toggle', $inactive ? 'bi-eye-slash' : 'bi-eye', $inactive ? 'Show in the project form again' : 'Hide from the project form (existing projects keep it)') ?>
                            <?php endif; ?>
                            <?= $btn($panel['set'], $rowId, 'delete', 'bi-trash3', $protected ? 'Built in, cannot be deleted' : ($used > 0 ? 'In use, cannot be deleted' : 'Delete'), [
                                'class'    => 'is-danger',
                                'disabled' => $protected || $used > 0,
                                'confirm'  => 'Delete the category “' . $row['name'] . '”?',
                            ]) ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <form method="post" action="<?= e(url($self)) ?>" class="cat-add">
            <?= Session::csrfField() ?>
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="set" value="<?= e($panel['set']) ?>">
            <?php if ($panel['kind'] !== ''): ?><input type="hidden" name="kind" value="<?= e($panel['kind']) ?>"><?php endif; ?>
            <label class="visually-hidden" for="add-<?= $panelIndex ?>">New category name</label>
            <input class="input-pf" type="text" id="add-<?= $panelIndex ?>" name="name" maxlength="100" placeholder="New category name" required>
            <button type="submit" class="btn-pf btn-pf-primary btn-pf-sm"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add</button>
        </form>
    </section>
<?php endforeach; ?>
</div>

<?php
AdminLayout::end();