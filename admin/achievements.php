<?php
// admin/achievements.php

declare(strict_types=1);

/**
 * Admin: achievements list with search, status tabs and quick actions
 * (publish / unpublish / archive / restore / feature / reorder / delete).
 * Creating and editing happens in achievement-edit.php.
 * Every change is a POST with a CSRF token; GET never changes anything.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin   = Auth::require();
$adminId = (int) $admin['id'];

// ---------- Filters ----------
$q      = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$status = (string) ($_GET['status'] ?? 'all');
if (!in_array($status, ['all', 'published', 'draft', 'archived'], true)) {
    $status = 'all';
}

$query = array_filter(['q' => $q, 'status' => $status !== 'all' ? $status : ''], static fn (string $value): bool => $value !== '');
$self  = 'admin/achievements.php' . ($query !== [] ? '?' . http_build_query($query) : '');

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
            $title = AchievementsAdmin::setStatus($id, $targets[$action]);
            if ($title !== null) {
                Session::flash('notice', '“' . $title . '” was ' . $verbs[$action] . '.');
                Activity::log('achievement_' . $action, 'achievement', $id, ucfirst($action) . ' achievement “' . $title . '”');
            } else {
                Session::flash('error', 'That achievement no longer exists.');
            }
        } elseif ($action === 'feature') {
            $result = AchievementsAdmin::toggleFeatured($id);
            if ($result !== null) {
                Session::flash('notice', '“' . $result['title'] . '” is ' . ($result['featured'] ? 'now featured.' : 'no longer featured.'));
                Activity::log('achievement_feature', 'achievement', $id, ($result['featured'] ? 'Featured' : 'Unfeatured') . ' achievement “' . $result['title'] . '”');
            } else {
                Session::flash('error', 'That achievement no longer exists.');
            }
        } elseif ($action === 'move_up' || $action === 'move_down') {
            if (!AchievementsAdmin::move($id, $action === 'move_up' ? 'up' : 'down')) {
                Session::flash('error', 'That achievement cannot be moved any further.');
            }
        } elseif ($action === 'delete') {
            $title = AchievementsAdmin::softDelete($id, $adminId);
            if ($title !== null) {
                Session::flash('notice', '“' . $title . '” was moved to the recycle bin. It can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days.');
                Activity::log('achievement_delete', 'achievement', $id, 'Deleted achievement “' . $title . '” (recycle bin)');
            } else {
                Session::flash('error', 'That achievement no longer exists.');
            }
        } else {
            Session::flash('error', 'Unknown action.');
        }
    } catch (Throwable $e) {
        error_log('admin/achievements: ' . $e->getMessage());
        Session::flash('error', 'That action could not be completed.');
    }

    Auth::redirect($self);
}

// ---------- Data ----------
$counts = AchievementsAdmin::counts();
$rows   = AchievementsAdmin::list($q, $status);

// First / last row of each (status, featured) group: those arrows are disabled
$groups = [];
foreach ($rows as $row) {
    $groups[$row['status'] . '|' . (int) $row['is_featured']][] = (int) $row['id'];
}
$edge = static function (array $row) use ($groups): array {
    $ids = $groups[$row['status'] . '|' . (int) $row['is_featured']] ?? [];
    return ['first' => ($ids[0] ?? 0) === (int) $row['id'], 'last' => ($ids !== [] ? end($ids) : 0) === (int) $row['id']];
};

$tabUrl = static function (string $tab) use ($q): string {
    $params = array_filter(['q' => $q, 'status' => $tab !== 'all' ? $tab : ''], static fn (string $value): bool => $value !== '');
    return url('admin/achievements.php') . ($params !== [] ? '?' . http_build_query($params) : '');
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

AdminLayout::begin($admin, 'Achievements', 'achievements.php');
AdminLayout::heading(
    'Content',
    'Your <em>achievements</em>',
    '<a class="btn-pf btn-pf-primary" href="' . e(url('admin/achievement-edit.php')) . '"><i class="bi bi-plus-lg" aria-hidden="true"></i> New achievement</a>'
);
?>

<nav class="adm-tabs" aria-label="Achievement status">
    <?php foreach (['all' => 'All', 'published' => 'Published', 'draft' => 'Drafts', 'archived' => 'Archived'] as $tab => $label): ?>
        <?php $count = $tab === 'all' ? $counts['total'] : $counts[$tab]; ?>
        <a class="adm-tab<?= $status === $tab ? ' is-active' : '' ?>" href="<?= e($tabUrl($tab)) ?>"<?= $status === $tab ? ' aria-current="page"' : '' ?>>
            <?= e($label) ?> <span class="adm-tab__n"><?= e($count) ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<form class="adm-toolbar" method="get" action="<?= e(url('admin/achievements.php')) ?>">
    <?php if ($status !== 'all'): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <div class="adm-toolbar__search">
        <label class="visually-hidden" for="aq">Search achievements</label>
        <input class="input-pf" type="search" id="aq" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Search title, organizer or event">
    </div>
    <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm"><i class="bi bi-search" aria-hidden="true"></i> Search</button>
    <?php if ($q !== ''): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e($tabUrl($status)) ?>">Clear</a><?php endif; ?>
</form>

<?php if ($rows === []): ?>
    <div class="adm-emptybox card-pf">
        <i class="bi bi-trophy" aria-hidden="true"></i>
        <?php if ($counts['total'] === 0): ?>
            <p class="lead">You have no achievements yet.</p>
            <a class="btn-pf btn-pf-primary" href="<?= e(url('admin/achievement-edit.php')) ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add your first achievement</a>
        <?php else: ?>
            <p class="lead">No achievements match these filters.</p>
            <a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e(url('admin/achievements.php')) ?>">Show all</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="adm-table-wrap card-pf">
        <table class="adm-table">
            <thead>
                <tr>
                    <th scope="col">Achievement</th>
                    <th scope="col">Organizer</th>
                    <th scope="col">Date</th>
                    <th scope="col">Status</th>
                    <th scope="col">Files</th>
                    <th scope="col"><span class="visually-hidden">Actions</span></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <?php
                $id       = (int) $row['id'];
                $editUrl  = url('admin/achievement-edit.php') . '?id=' . $id;
                $featured = (int) $row['is_featured'] === 1;
                $rowStat  = (string) $row['status'];
                $e        = $edge($row);
                $dateText = (string) ($row['date_label'] ?? '');
                if ($dateText === '' && !empty($row['date_received'])) {
                    $ts       = strtotime((string) $row['date_received']);
                    $dateText = $ts ? date('M j, Y', $ts) : '';
                }
                ?>
                <tr>
                    <td data-label="Achievement">
                        <a class="proj-cell__title" href="<?= e($editUrl) ?>"><?= e((string) $row['title']) ?></a>
                        <?php if ($featured): ?><span class="chip chip--sm chip--solid"><i class="bi bi-star-fill" aria-hidden="true"></i> Featured</span><?php endif; ?>
                        <small class="sk-note"><?= !empty($row['category_name']) ? e((string) $row['category_name']) : 'No category' ?><?= !empty($row['award_label']) ? ' · ' . e((string) $row['award_label']) : '' ?></small>
                    </td>
                    <td data-label="Organizer"><?= !empty($row['organizer']) ? e((string) $row['organizer']) : '<span class="text-muted-pf">Not added</span>' ?></td>
                    <td data-label="Date" class="adm-nowrap"><?= $dateText !== '' ? e($dateText) : '<span class="text-muted-pf">Not added</span>' ?></td>
                    <td data-label="Status"><span class="badge-status badge-status--<?= e($rowStat) ?>"><?= e(ucfirst($rowStat)) ?></span></td>
                    <td data-label="Files" class="adm-nowrap"><i class="bi bi-paperclip" aria-hidden="true"></i> <?= e((int) $row['attachment_count']) ?></td>
                    <td data-label="Actions">
                        <div class="adm-actions">
                            <a class="act-btn" href="<?= e($editUrl) ?>" title="Edit" aria-label="Edit <?= e((string) $row['title']) ?>"><i class="bi bi-pencil" aria-hidden="true"></i></a>
                            <?= $btn('feature', $id, $featured ? 'bi-star-fill' : 'bi-star', $featured ? 'Remove from featured' : 'Feature this achievement', ['class' => $featured ? 'is-on' : '']) ?>
                            <?= $btn('move_up', $id, 'bi-arrow-up', 'Move up', ['disabled' => $e['first']]) ?>
                            <?= $btn('move_down', $id, 'bi-arrow-down', 'Move down', ['disabled' => $e['last']]) ?>
                            <?php if ($rowStat === 'draft'): ?>
                                <?= $btn('publish', $id, 'bi-eye', 'Publish') ?>
                            <?php elseif ($rowStat === 'published'): ?>
                                <?= $btn('unpublish', $id, 'bi-eye-slash', 'Unpublish (make a draft)') ?>
                            <?php else: ?>
                                <?= $btn('restore', $id, 'bi-arrow-counterclockwise', 'Restore as a draft') ?>
                            <?php endif; ?>
                            <?php if ($rowStat !== 'archived'): ?><?= $btn('archive', $id, 'bi-archive', 'Archive') ?><?php endif; ?>
                            <?= $btn('delete', $id, 'bi-trash3', 'Delete', ['class' => 'is-danger', 'confirm' => 'Delete “' . $row['title'] . '”? It moves to the recycle bin and can be restored for ' . (int) config('app.trash_retention_days', 30) . ' days.']) ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="adm-note"><i class="bi bi-info-circle" aria-hidden="true"></i> <?= e(count($rows)) ?> achievement<?= count($rows) === 1 ? '' : 's' ?> shown. Visitors see published ones only: featured first, then in the order shown here. Categories are managed under Categories.</p>
<?php endif; ?>

<?php
AdminLayout::end();