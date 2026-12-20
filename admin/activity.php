<?php
// admin/activity.php

declare(strict_types=1);

/**
 * Admin: activity log. Search, filter, select (page) and delete: selected entries, everything that matches
 * the filter, or entries older than 180 days. Every change is a POST with a CSRF token.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin = Auth::require();

const ACTIVITY_PER_PAGE  = 30;
const ACTIVITY_KEEP_DAYS = 180;

$q      = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$action = mb_substr(trim((string) ($_GET['action'] ?? '')), 0, 80);
$page   = max(1, (int) ($_GET['page'] ?? 1));

$params = array_filter(['q' => $q, 'action' => $action, 'page' => $page > 1 ? (string) $page : ''], static fn (string $v): bool => $v !== '');
$self   = 'admin/activity.php' . ($params !== [] ? '?' . http_build_query($params) : '');
$base   = 'admin/activity.php' . (($q !== '' || $action !== '') ? '?' . http_build_query(array_filter(['q' => $q, 'action' => $action], static fn (string $v): bool => $v !== '')) : '');

/** WHERE clause of the current filters; $p is the column prefix ("l." in the list, "" in DELETE). */
$filterSql = static function (string $p) use ($q, $action): array {
    $where = ['1 = 1'];
    $bind  = [];
    if ($action !== '') {
        $where[] = $p . 'action = ?';
        $bind[]  = $action;
    }
    if ($q !== '') {
        $like    = '%' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], $q) . '%';
        $where[] = "({$p}description LIKE ? ESCAPE '|' OR {$p}action LIKE ? ESCAPE '|' OR {$p}ip_address LIKE ? ESCAPE '|')";
        array_push($bind, $like, $like, $like);
    }
    return [implode(' AND ', $where), $bind];
};

// ---------- Actions ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Session::verifyCsrf(Session::requestCsrf())) {
        Session::flash('error', 'Your page expired. Please try again.');
        Auth::redirect($self);
    }

    $do = (string) ($_POST['action'] ?? '');

    try {
        if ($do === 'purge_old') {
            $deleted = Database::execute('DELETE FROM activity_logs WHERE created_at < (NOW() - INTERVAL ' . ACTIVITY_KEEP_DAYS . ' DAY)');
            Activity::log('activity_purge', null, null, 'Deleted ' . $deleted . ' activity entries older than ' . ACTIVITY_KEEP_DAYS . ' days');
            Session::flash('notice', $deleted . ' old entr' . ($deleted === 1 ? 'y was' : 'ies were') . ' deleted.');
        } elseif ($do === 'bulk') {
            $ids = [];
            foreach (array_slice(is_array($_POST['ids'] ?? null) ? $_POST['ids'] : [], 0, 200) as $value) {
                $number = (int) $value;
                if ($number > 0) {
                    $ids[$number] = $number;
                }
            }
            if ((string) ($_POST['bulk_action'] ?? '') !== 'delete') {
                Session::flash('error', 'Choose an action first.');
            } elseif ($ids === []) {
                Session::flash('error', 'Select at least one entry.');
            } else {
                $marks   = implode(',', array_fill(0, count($ids), '?'));   // only "?" characters
                $deleted = Database::execute("DELETE FROM activity_logs WHERE id IN ($marks)", array_values($ids));
                Activity::log('activity_deleted', null, null, 'Deleted ' . $deleted . ' selected activity entries');
                Session::flash('notice', $deleted . ' entr' . ($deleted === 1 ? 'y was' : 'ies were') . ' deleted.');
            }
        } elseif ($do === 'delete_filtered') {
            [$clause, $bind] = $filterSql('');
            $deleted = Database::execute("DELETE FROM activity_logs WHERE $clause", $bind);
            Activity::log('activity_deleted', null, null, 'Deleted ' . $deleted . ' activity entries' . (($q !== '' || $action !== '') ? ' (filtered)' : ' (all)'));
            Session::flash('notice', $deleted . ' entr' . ($deleted === 1 ? 'y was' : 'ies were') . ' deleted.');
        } else {
            Session::flash('error', 'Unknown action.');
        }
    } catch (Throwable $e) {
        error_log('admin/activity: ' . $e->getMessage());
        Session::flash('error', 'That action could not be completed.');
    }
    Auth::redirect($base);
}

// ---------- Data ----------
[$clause, $bind] = $filterSql('l.');

$total  = (int) Database::fetchValue("SELECT COUNT(*) FROM activity_logs l WHERE $clause", $bind);
$pages  = max(1, (int) ceil($total / ACTIVITY_PER_PAGE));
$page   = min($page, $pages);
$offset = ($page - 1) * ACTIVITY_PER_PAGE;

$rows = Database::fetchAll(
    "SELECT l.id, l.action, l.description, l.ip_address, l.created_at, a.display_name
       FROM activity_logs l LEFT JOIN admins a ON a.id = l.admin_id
      WHERE $clause ORDER BY l.id DESC LIMIT " . ACTIVITY_PER_PAGE . " OFFSET $offset",
    $bind
);
$actions = array_column(Database::fetchAll('SELECT DISTINCT action FROM activity_logs ORDER BY action'), 'action');
$old     = (int) Database::fetchValue('SELECT COUNT(*) FROM activity_logs WHERE created_at < (NOW() - INTERVAL ' . ACTIVITY_KEEP_DAYS . ' DAY)');

$pageUrl = static function (int $n) use ($q, $action): string {
    $p = array_filter(['q' => $q, 'action' => $action, 'page' => $n > 1 ? (string) $n : ''], static fn (string $v): bool => $v !== '');
    return url('admin/activity.php') . ($p !== [] ? '?' . http_build_query($p) : '');
};
$filtered = ($q !== '' || $action !== '');

AdminLayout::begin($admin, 'Activity log', 'activity.php');
AdminLayout::heading('System', 'Activity <em>log</em>');
?>

<form class="adm-toolbar" method="get" action="<?= e(url('admin/activity.php')) ?>">
    <div class="adm-toolbar__search">
        <label class="visually-hidden" for="lq">Search the log</label>
        <input class="input-pf" type="search" id="lq" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Search description, action or IP">
    </div>
    <div>
        <label class="visually-hidden" for="lact">Filter by action</label>
        <select class="input-pf" id="lact" name="action">
            <option value="">All actions</option>
            <?php foreach ($actions as $name): ?>
                <option value="<?= e((string) $name) ?>"<?= $name === $action ? ' selected' : '' ?>><?= e(Dashboard::describe((string) $name)[0]) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm"><i class="bi bi-search" aria-hidden="true"></i> Filter</button>
    <?php if ($filtered): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e(url('admin/activity.php')) ?>">Clear</a><?php endif; ?>
</form>

<?php if ($rows === []): ?>
    <div class="adm-emptybox card-pf"><i class="bi bi-clock-history" aria-hidden="true"></i><p class="lead">No activity matches.</p></div>
<?php else: ?>
    <form method="post" action="<?= e(url($self)) ?>" data-bulk>
        <?= Session::csrfField() ?>
        <input type="hidden" name="action" value="bulk">

        <div class="inbox-bulk">
            <label class="check-inline"><input type="checkbox" data-bulk-all> Select all on this page</label>
            <label class="visually-hidden" for="actBulk">Action for the selected entries</label>
            <select class="input-pf" id="actBulk" name="bulk_action" data-bulk-action>
                <option value="">Do this with the selected…</option>
                <option value="delete">Delete</option>
            </select>
            <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm" data-bulk-apply disabled>Apply</button>
            <span class="inbox-bulk__count" data-bulk-count aria-live="polite"></span>
        </div>

        <div class="adm-table-wrap card-pf">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th scope="col"><span class="visually-hidden">Select</span></th>
                        <th scope="col">When</th>
                        <th scope="col">Action</th>
                        <th scope="col">Details</th>
                        <th scope="col">IP address</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php [$label, $icon, $tone] = Dashboard::describe((string) $row['action']); $ts = strtotime((string) $row['created_at']); ?>
                    <tr>
                        <td data-label="Select" class="bin-check"><input type="checkbox" name="ids[]" value="<?= (int) $row['id'] ?>" data-bulk-row aria-label="Select this entry"></td>
                        <td data-label="When" class="adm-nowrap"><?= $ts ? e(date('M j, Y g:i A', $ts)) : '—' ?></td>
                        <td data-label="Action"><span class="act-tag<?= $tone === 'warn' ? ' is-warn' : '' ?>"><i class="bi <?= e($icon) ?>" aria-hidden="true"></i> <?= e($label) ?></span></td>
                        <td data-label="Details"><?= !empty($row['description']) ? e((string) $row['description']) : '<span class="text-muted-pf">—</span>' ?></td>
                        <td data-label="IP address" class="adm-nowrap"><?= !empty($row['ip_address']) ? e((string) $row['ip_address']) : '—' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>

    <p class="adm-note"><i class="bi bi-info-circle" aria-hidden="true"></i> <?= e($total) ?> entr<?= $total === 1 ? 'y' : 'ies' ?><?= $filtered ? ' match your filter' : '' ?>. Passwords and secrets are never written to this log.</p>

    <?php if ($pages > 1): ?>
        <nav class="adm-pager" aria-label="Pages">
            <?php if ($page > 1): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e($pageUrl($page - 1)) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Newer</a><?php endif; ?>
            <span class="adm-pager__info">Page <?= e($page) ?> of <?= e($pages) ?></span>
            <?php if ($page < $pages): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e($pageUrl($page + 1)) ?>">Older <i class="bi bi-arrow-right" aria-hidden="true"></i></a><?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<div class="act-purge-row">
    <form method="post" action="<?= e(url($self)) ?>" data-confirm="Delete all <?= e($total) ?> entr<?= $total === 1 ? 'y' : 'ies' ?><?= $filtered ? ' that match your filter' : ' in the log' ?>? This cannot be undone.">
        <?= Session::csrfField() ?>
        <input type="hidden" name="action" value="delete_filtered">
        <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm media-delete"<?= $total === 0 ? ' disabled' : '' ?>><i class="bi bi-x-octagon" aria-hidden="true"></i> Delete all <?= $filtered ? 'matching ' : '' ?>(<?= e($total) ?>)</button>
    </form>
    <form method="post" action="<?= e(url($self)) ?>" data-confirm="Delete all log entries older than <?= ACTIVITY_KEEP_DAYS ?> days? This cannot be undone.">
        <?= Session::csrfField() ?>
        <input type="hidden" name="action" value="purge_old">
        <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm media-delete"<?= $old === 0 ? ' disabled' : '' ?>><i class="bi bi-trash3" aria-hidden="true"></i> Delete older than <?= ACTIVITY_KEEP_DAYS ?> days (<?= e($old) ?>)</button>
    </form>
</div>

<?php
AdminLayout::end(['js/admin-bulk.js']);