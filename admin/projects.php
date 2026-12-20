<?php
// admin/projects.php

declare(strict_types=1);

/**
 * Admin: project list with search, status tabs, type filter, quick actions
 * (publish / unpublish / archive / restore / feature / reorder / delete).
 * Every change is a POST with a CSRF token; GET never changes anything.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin   = Auth::require();
$adminId = (int) $admin['id'];

// ---------- Filters (kept in the address when an action redirects back) ----------
$q      = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$status = (string) ($_GET['status'] ?? 'all');
if (!in_array($status, ['all', 'published', 'draft', 'archived'], true)) {
    $status = 'all';
}
$typeId = max(0, (int) ($_GET['type'] ?? 0));

$query = array_filter(
    ['q' => $q, 'status' => $status !== 'all' ? $status : '', 'type' => $typeId > 0 ? (string) $typeId : ''],
    static fn (string $value): bool => $value !== ''
);
$self = 'admin/projects.php' . ($query !== [] ? '?' . http_build_query($query) : '');

// ---------- Actions ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Session::verifyCsrf(Session::requestCsrf())) {
        Session::flash('error', 'Your page expired. Please try again.');
        Auth::redirect($self);
    }

    $id     = (int) ($_POST['id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');

    $targets = ['publish' => 'published', 'unpublish' => 'draft', 'archive' => 'archived', 'restore' => 'draft'];
    $verbs   = ['publish' => 'published', 'unpublish' => 'unpublished (it is a draft now)', 'archive' => 'archived', 'restore' => 'restored as a draft'];

    try {
        if (isset($targets[$action])) {
            $result = ProjectsAdmin::setStatus($id, $targets[$action]);
            if ($result['ok']) {
                Session::flash('notice', '“' . $result['title'] . '” was ' . $verbs[$action] . '.');
                Activity::log('project_' . $action, 'project', $id, ucfirst($action) . ' project “' . $result['title'] . '”');
            } else {
                Session::flash('error', $result['error']);
            }
        } elseif ($action === 'feature') {
            $result = ProjectsAdmin::toggleFeatured($id);
            if ($result !== null) {
                Session::flash('notice', '“' . $result['title'] . '” is ' . ($result['featured'] ? 'now featured.' : 'no longer featured.'));
                Activity::log('project_feature', 'project', $id, ($result['featured'] ? 'Featured' : 'Unfeatured') . ' project “' . $result['title'] . '”');
            } else {
                Session::flash('error', 'That project no longer exists.');
            }
        } elseif ($action === 'move_up' || $action === 'move_down') {
            if (!ProjectsAdmin::move($id, $action === 'move_up' ? 'up' : 'down')) {
                Session::flash('error', 'That project could not be moved any further.');
            }
        } elseif ($action === 'delete') {
            $title = ProjectsAdmin::softDelete($id, $adminId);
            if ($title !== null) {
                Session::flash('notice', '“' . $title . '” was moved to the recycle bin. It can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days.');
                Activity::log('project_delete', 'project', $id, 'Deleted project “' . $title . '” (recycle bin)');
            } else {
                Session::flash('error', 'That project no longer exists.');
            }
        } else {
            Session::flash('error', 'Unknown action.');
        }
    } catch (Throwable $e) {
        error_log('admin/projects: ' . $e->getMessage());
        Session::flash('error', 'That action could not be completed.');
    }

    Auth::redirect($self);
}

// ---------- Data ----------
$counts     = ProjectsAdmin::counts();
$types      = ProjectsAdmin::categories('type', $typeId);
$rows       = ProjectsAdmin::list($q, $status, $typeId);
$canReorder = ($q === '' && $typeId === 0);

// First / last row of each (status, featured) group: those arrows are disabled
$groups = [];
foreach ($rows as $row) {
    $groups[$row['status'] . '|' . (int) $row['is_featured']][] = (int) $row['id'];
}
$edge = static function (array $row) use ($groups): array {
    $ids = $groups[$row['status'] . '|' . (int) $row['is_featured']] ?? [];
    return ['first' => ($ids[0] ?? 0) === (int) $row['id'], 'last' => ($ids !== [] ? end($ids) : 0) === (int) $row['id']];
};

$tabUrl = static function (string $tab) use ($q, $typeId): string {
    $params = array_filter(
        ['q' => $q, 'status' => $tab !== 'all' ? $tab : '', 'type' => $typeId > 0 ? (string) $typeId : ''],
        static fn (string $value): bool => $value !== ''
    );
    return url('admin/projects.php') . ($params !== [] ? '?' . http_build_query($params) : '');
};

/** One small POST form with an icon button. */
$btn = static function (string $name, int $id, string $icon, string $label, array $opts = []) use ($self): string {
    $confirm = (string) ($opts['confirm'] ?? '');
    return '<form method="post" action="' . e(url($self)) . '" class="act-form"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . Session::csrfField()
        . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="' . e($name) . '">'
        . '<button type="submit" class="act-btn ' . e((string) ($opts['class'] ?? '')) . '" title="' . e($label) . '" aria-label="' . e($label) . '"'
        . (!empty($opts['disabled']) ? ' disabled' : '') . '><i class="bi ' . e($icon) . '" aria-hidden="true"></i></button></form>';
};

AdminLayout::begin($admin, 'Projects', 'projects.php');
AdminLayout::heading(
    'Content',
    'Your <em>projects</em>',
    '<a class="btn-pf btn-pf-primary" href="' . e(url('admin/project-edit.php')) . '"><i class="bi bi-plus-lg" aria-hidden="true"></i> New project</a>'
);
?>

<nav class="adm-tabs" aria-label="Project status">
    <?php foreach (['all' => 'All', 'published' => 'Published', 'draft' => 'Drafts', 'archived' => 'Archived'] as $tab => $label): ?>
        <?php $count = $tab === 'all' ? $counts['total'] : $counts[$tab]; ?>
        <a class="adm-tab<?= $status === $tab ? ' is-active' : '' ?>" href="<?= e($tabUrl($tab)) ?>"<?= $status === $tab ? ' aria-current="page"' : '' ?>>
            <?= e($label) ?> <span class="adm-tab__n"><?= e($count) ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<form class="adm-toolbar" method="get" action="<?= e(url('admin/projects.php')) ?>">
    <?php if ($status !== 'all'): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <div class="adm-toolbar__search">
        <label class="visually-hidden" for="pq">Search projects</label>
        <input class="input-pf" type="search" id="pq" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Search title, summary or slug">
    </div>
    <div>
        <label class="visually-hidden" for="ptype">Filter by type</label>
        <select class="input-pf" id="ptype" name="type">
            <option value="0">All types</option>
            <?php foreach ($types as $type): ?>
                <option value="<?= e($type['id']) ?>"<?= (int) $type['id'] === $typeId ? ' selected' : '' ?>><?= e((string) $type['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm"><i class="bi bi-search" aria-hidden="true"></i> Search</button>
    <?php if ($q !== '' || $typeId > 0): ?>
        <a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e(url('admin/projects.php') . ($status !== 'all' ? '?status=' . rawurlencode($status) : '')) ?>">Clear</a>
    <?php endif; ?>
</form>

<?php if (!$canReorder && $rows !== []): ?>
    <p class="adm-note"><i class="bi bi-info-circle" aria-hidden="true"></i> Reordering is available when no search or type filter is active.</p>
<?php endif; ?>

<?php if ($rows === []): ?>
    <div class="adm-emptybox card-pf">
        <i class="bi bi-kanban" aria-hidden="true"></i>
        <?php if ($counts['total'] === 0): ?>
            <p class="lead">You have no projects yet.</p>
            <a class="btn-pf btn-pf-primary" href="<?= e(url('admin/project-edit.php')) ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i> Create your first project</a>
        <?php else: ?>
            <p class="lead">No projects match these filters.</p>
            <a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e(url('admin/projects.php')) ?>">Show all projects</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="adm-table-wrap card-pf">
        <table class="adm-table">
            <thead>
                <tr>
                    <th scope="col">Project</th>
                    <th scope="col">Type</th>
                    <th scope="col">Status</th>
                    <th scope="col">Content</th>
                    <th scope="col">Updated</th>
                    <th scope="col"><span class="visually-hidden">Actions</span></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <?php
                $id        = (int) $row['id'];
                $editUrl   = url('admin/project-edit.php') . '?id=' . $id;
                $thumbUrl  = !empty($row['thumb_name'])
                    ? Media::url(['stored_name' => $row['thumb_name'], 'folder' => $row['thumb_folder'], 'visibility' => $row['thumb_visibility']])
                    : null;
                $featured  = (int) $row['is_featured'] === 1;
                $e         = $edge($row);
                $updatedTs = strtotime((string) $row['updated_at']);
                ?>
                <tr>
                    <td data-label="Project">
                        <div class="proj-cell">
                            <span class="proj-thumb" aria-hidden="true">
                                <?php if ($thumbUrl !== null): ?>
                                    <img src="<?= e($thumbUrl) ?>" alt="" loading="lazy">
                                <?php else: ?>
                                    <span><?= e(mb_strtoupper(mb_substr(trim((string) $row['title']), 0, 1))) ?></span>
                                <?php endif; ?>
                            </span>
                            <div class="proj-cell__text">
                                <a class="proj-cell__title" href="<?= e($editUrl) ?>"><?= e((string) $row['title']) ?></a>
                                <?php if ($featured): ?><span class="chip chip--sm chip--solid"><i class="bi bi-star-fill" aria-hidden="true"></i> Featured</span><?php endif; ?>
                                <small class="proj-cell__slug"><?= e((string) $row['slug']) ?></small>
                            </div>
                        </div>
                    </td>
                    <td data-label="Type"><?= $row['type_name'] !== null ? e((string) $row['type_name']) : '<span class="text-muted-pf">—</span>' ?></td>
                    <td data-label="Status">
                        <span class="badge-status badge-status--<?= e((string) $row['status']) ?>"><?= e(ucfirst((string) $row['status'])) ?></span>
                    </td>
                    <td data-label="Content" class="adm-nowrap">
                        <span title="Technologies"><i class="bi bi-cpu" aria-hidden="true"></i> <?= e((int) $row['skill_count']) ?></span>
                        <span title="Screenshots"><i class="bi bi-images" aria-hidden="true"></i> <?= e((int) $row['image_count']) ?></span>
                    </td>
                    <td data-label="Updated" class="adm-nowrap"><?= $updatedTs ? e(date('M j, Y', $updatedTs)) : '—' ?></td>
                    <td data-label="Actions">
                        <div class="adm-actions">
                            <a class="act-btn" href="<?= e($editUrl) ?>" title="Edit" aria-label="Edit <?= e((string) $row['title']) ?>"><i class="bi bi-pencil" aria-hidden="true"></i></a>
                            <?php if ($row['status'] === 'published'): ?>
                                <a class="act-btn" href="<?= e(project_url((string) $row['slug'])) ?>" target="_blank" rel="noopener" title="View on the site" aria-label="View <?= e((string) $row['title']) ?> on the site"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
                            <?php endif; ?>

                            <?= $btn('feature', $id, $featured ? 'bi-star-fill' : 'bi-star', $featured ? 'Remove from featured' : 'Feature this project', ['class' => $featured ? 'is-on' : '']) ?>

                            <?php if ($canReorder): ?>
                                <?= $btn('move_up', $id, 'bi-arrow-up', 'Move up', ['disabled' => $e['first']]) ?>
                                <?= $btn('move_down', $id, 'bi-arrow-down', 'Move down', ['disabled' => $e['last']]) ?>
                            <?php endif; ?>

                            <?php if ($row['status'] === 'draft'): ?>
                                <?= $btn('publish', $id, 'bi-eye', 'Publish') ?>
                            <?php elseif ($row['status'] === 'published'): ?>
                                <?= $btn('unpublish', $id, 'bi-eye-slash', 'Unpublish (make a draft)') ?>
                            <?php else: ?>
                                <?= $btn('restore', $id, 'bi-arrow-counterclockwise', 'Restore as a draft') ?>
                            <?php endif; ?>

                            <?php if ($row['status'] !== 'archived'): ?>
                                <?= $btn('archive', $id, 'bi-archive', 'Archive') ?>
                            <?php endif; ?>

                            <?= $btn('delete', $id, 'bi-trash3', 'Delete', ['class' => 'is-danger', 'confirm' => 'Delete “' . $row['title'] . '”? It moves to the recycle bin and can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days.']) ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="adm-note"><?= e(count($rows)) ?> project<?= count($rows) === 1 ? '' : 's' ?> shown. Visitors see published projects only: featured first, then in the order shown here.</p>
<?php endif; ?>

<?php
AdminLayout::end();
