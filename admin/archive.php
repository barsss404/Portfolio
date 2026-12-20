<?php
// admin/archive.php

declare(strict_types=1);

/**
 * Admin: recycle bin. Restore items, delete them permanently, or run the cleanup of expired items.
 * Items stay restorable for the retention period (30 days). Every change is a POST with a CSRF token.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin = Auth::require();

// ---------- Filters ----------
$type = (string) ($_GET['type'] ?? '');
if ($type !== '' && !in_array($type, Trash::types(), true)) {
    $type = '';
}
$q    = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$page = max(1, (int) ($_GET['page'] ?? 1));

$params = array_filter(
    ['type' => $type, 'q' => $q, 'page' => $page > 1 ? (string) $page : ''],
    static fn (string $value): bool => $value !== ''
);
$self = 'admin/archive.php' . ($params !== [] ? '?' . http_build_query($params) : '');

$retention = max(1, (int) config('app.trash_retention_days', 30));

// ---------- Actions ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Session::verifyCsrf(Session::requestCsrf())) {
        Session::flash('error', 'Your page expired. Please try again.');
        Auth::redirect($self);
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'purge_expired') {
            $run = Trash::purgeExpired(200, 'admin');
            if (!$run['ran']) {
                Session::flash('error', $run['errors'][0] ?? 'The cleanup could not start.');
            } else {
                Session::flash('notice', $run['purged'] . ' expired item' . ($run['purged'] === 1 ? ' was' : 's were') . ' permanently deleted.');
                if ($run['errors'] !== []) {
                    Session::flash('error', implode(' · ', $run['errors']));
                }
            }
        } elseif ($action === 'bulk') {
            $what = '';
            $ids  = [];

            $row = (string) ($_POST['row'] ?? '');
            if ($row !== '' && preg_match('/^(restore|delete):(\d+)$/', $row, $m) === 1) {
                $what = $m[1];
                $ids  = [(int) $m[2]];
            } else {
                $what = (string) ($_POST['bulk_action'] ?? '');
                $ids  = is_array($_POST['ids'] ?? null) ? $_POST['ids'] : [];
            }

            $clean = [];
            foreach (array_slice($ids, 0, 100) as $value) {
                $number = (int) $value;
                if ($number > 0) {
                    $clean[$number] = $number;
                }
            }

            if (!in_array($what, ['restore', 'delete'], true)) {
                Session::flash('error', 'Choose an action first.');
            } elseif ($clean === []) {
                Session::flash('error', 'Select at least one item.');
            } else {
                $done       = 0;
                $firstError = '';
                foreach ($clean as $binId) {
                    $result = $what === 'restore' ? Trash::restore($binId) : Trash::purge($binId, false);
                    if ($result['ok']) {
                        $done++;
                        Activity::log(
                            $what === 'restore' ? 'trash_restore' : 'trash_delete_forever',
                            $result['type'] !== '' ? $result['type'] : null,
                            $result['entity_id'] > 0 ? $result['entity_id'] : null,
                            ($what === 'restore' ? 'Restored a ' : 'Permanently deleted a ') . strtolower(Trash::label($result['type'])) . ($what === 'restore' ? ' from the recycle bin' : '')
                        );
                    } elseif ($firstError === '') {
                        $firstError = $result['error'];
                    }
                }

                if ($done > 0) {
                    Session::flash('notice', $done . ' item' . ($done === 1 ? '' : 's') . ' ' . ($what === 'restore' ? 'restored.' : 'permanently deleted.'));
                }
                if ($firstError !== '') {
                    Session::flash('error', $firstError);
                }
            }
        } else {
            Session::flash('error', 'Unknown action.');
        }
    } catch (Throwable $e) {
        error_log('admin/archive: ' . $e->getMessage());
        Session::flash('error', 'That action could not be completed.');
    }

    Auth::redirect($self);
}

// ---------- Data ----------
$counts = Trash::counts();
$result = Trash::search($type, $q, $page);
$rows   = $result['rows'];

$last = null;
try {
    $last = Trash::lastRun();
} catch (Throwable) {
    $last = null;
}
$lastStale = $last !== null && (time() - (int) strtotime($last['at'])) > 172800;

$tabs = ['' => ['All', $counts['total']]];
foreach (Trash::types() as $kind) {
    $n = $counts['by_type'][$kind] ?? 0;
    if ($n > 0 || $kind === $type) {
        $tabs[$kind] = [Trash::label($kind, true), $n];
    }
}

$tabUrl = static function (string $kind) use ($q): string {
    $p = array_filter(['type' => $kind, 'q' => $q], static fn (string $value): bool => $value !== '');
    return url('admin/archive.php') . ($p !== [] ? '?' . http_build_query($p) : '');
};
$pageUrl = static function (int $number) use ($type, $q): string {
    $p = array_filter(['type' => $type, 'q' => $q, 'page' => $number > 1 ? (string) $number : ''], static fn (string $value): bool => $value !== '');
    return url('admin/archive.php') . ($p !== [] ? '?' . http_build_query($p) : '');
};

$fmt = static function (?string $value): string {
    $time = strtotime((string) $value);
    return $time ? date('M j, Y g:i A', $time) : '—';
};

AdminLayout::begin($admin, 'Recycle bin', 'archive.php');
AdminLayout::heading('System', 'Recycle <em>bin</em>');
?>

<section class="card-pf bin-panel" aria-labelledby="bin-info">
    <h2 id="bin-info" class="pe-card__title">Retention <em>status</em></h2>
    <p class="field-help bin-panel__help">Deleted items stay here for <?= e($retention) ?> days and can be restored. After that, the scheduled cleanup deletes them permanently. Nothing is removed earlier unless you delete it permanently yourself.</p>

    <ul class="admin-list">
        <li><span>Items in the bin</span><strong><?= e($counts['total']) ?></strong></li>
        <li><span>Past <?= e($retention) ?> days (ready for cleanup)</span><strong><?= e($counts['expired']) ?></strong></li>
        <li>
            <span>Last cleanup</span>
            <strong>
                <?php if ($last === null): ?>
                    Not yet (runs automatically the first time you open the admin each day)
                <?php else: ?>
                    <?= e($fmt($last['at'])) ?> · <?= e($last['purged']) ?> deleted<?= $last['source'] !== '' ? ' · ' . e($last['source']) : '' ?>
                <?php endif; ?>
            </strong>
        </li>
    </ul>

        <p class="field-help bin-panel__warn"><i class="bi bi-info-circle" aria-hidden="true"></i> 
            Cleanup runs automatically: the first time you open the admin each day, items older than <?= e($retention) ?> days are deleted. You don't need to set up anything.
        </p>

    <form method="post" action="<?= e(url($self)) ?>" data-confirm="Permanently delete every item that is past <?= e($retention) ?> days? This cannot be undone.">
        <?= Session::csrfField() ?>
        <input type="hidden" name="action" value="purge_expired">
        <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm media-delete"<?= $counts['expired'] === 0 ? ' disabled' : '' ?>>
            <i class="bi bi-trash3" aria-hidden="true"></i> Run cleanup now (<?= e($counts['expired']) ?>)
        </button>
    </form>
</section>

<nav class="adm-tabs" aria-label="Item types">
    <?php foreach ($tabs as $kind => [$label, $n]): ?>
        <a class="adm-tab<?= $type === $kind ? ' is-active' : '' ?>" href="<?= e($tabUrl((string) $kind)) ?>"<?= $type === $kind ? ' aria-current="page"' : '' ?>>
            <?= e($label) ?> <span class="adm-tab__n"><?= e($n) ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<form class="adm-toolbar" method="get" action="<?= e(url('admin/archive.php')) ?>">
    <?php if ($type !== ''): ?><input type="hidden" name="type" value="<?= e($type) ?>"><?php endif; ?>
    <div class="adm-toolbar__search">
        <label class="visually-hidden" for="bq">Search the recycle bin</label>
        <input class="input-pf" type="search" id="bq" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Search by title or name">
    </div>
    <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm"><i class="bi bi-search" aria-hidden="true"></i> Search</button>
    <?php if ($q !== ''): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e($tabUrl($type)) ?>">Clear</a><?php endif; ?>
</form>

<?php if ($rows === []): ?>
    <div class="adm-emptybox card-pf">
        <i class="bi bi-trash3" aria-hidden="true"></i>
        <p class="lead"><?= $q !== '' ? 'Nothing matches your search.' : 'The recycle bin is empty.' ?></p>
    </div>
<?php else: ?>
    <form method="post" action="<?= e(url($self)) ?>" class="inbox-form" id="binForm">
        <?= Session::csrfField() ?>
        <input type="hidden" name="action" value="bulk">

        <div class="inbox-bulk">
            <label class="check-inline"><input type="checkbox" id="selectAll"> Select all</label>
            <label class="visually-hidden" for="bulkAction">Action for the selected items</label>
            <select class="input-pf" id="bulkAction" name="bulk_action">
                <option value="">Do this with the selected…</option>
                <option value="restore">Restore</option>
                <option value="delete">Delete permanently</option>
            </select>
            <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm" id="bulkApply" disabled>Apply</button>
            <span class="inbox-bulk__count" id="bulkCount" aria-live="polite"></span>
        </div>

        <div class="adm-table-wrap card-pf">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th scope="col"><span class="visually-hidden">Select</span></th>
                        <th scope="col">Item</th>
                        <th scope="col">Type</th>
                        <th scope="col">Deleted</th>
                        <th scope="col">Time left</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $rowId    = (int) $row['id'];
                    $rowType  = (string) $row['entity_type'];
                    $title    = trim((string) ($row['title'] ?? '')) !== '' ? (string) $row['title'] : 'Untitled';
                    $expired  = (int) $row['is_expired'] === 1;
                    $daysLeft = (int) $row['days_left'];
                    ?>
                    <tr>
                        <td data-label="Select" class="bin-check">
                            <input type="checkbox" name="ids[]" value="<?= $rowId ?>" data-row-check aria-label="Select <?= e($title) ?>">
                        </td>
                        <td data-label="Item"><span class="bin-title"><?= e($title) ?></span></td>
                        <td data-label="Type"><span class="chip chip--sm"><i class="bi <?= e(Trash::icon($rowType)) ?>" aria-hidden="true"></i> <?= e(Trash::label($rowType)) ?></span></td>
                        <td data-label="Deleted" class="adm-nowrap">
                            <?= e($fmt((string) $row['deleted_at'])) ?>
                            <?php if (!empty($row['deleted_by_name'])): ?><br><small class="text-muted-pf">by <?= e((string) $row['deleted_by_name']) ?></small><?php endif; ?>
                        </td>
                        <td data-label="Time left" class="adm-nowrap">
                            <?php if ($expired): ?>
                                <span class="chip chip--sm chip--warn">Expired</span>
                            <?php else: ?>
                                <span class="chip chip--sm"><?= e($daysLeft) ?> day<?= $daysLeft === 1 ? '' : 's' ?> left</span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Actions">
                            <div class="adm-actions">
                                <button type="submit" class="act-btn" name="row" value="restore:<?= $rowId ?>" title="Restore" aria-label="Restore <?= e($title) ?>">
                                    <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                                </button>
                                <button type="submit" class="act-btn is-danger" name="row" value="delete:<?= $rowId ?>"
                                        data-confirm="Permanently delete “<?= e($title) ?>”? This cannot be undone."
                                        title="Delete permanently" aria-label="Delete <?= e($title) ?> permanently">
                                    <i class="bi bi-x-octagon" aria-hidden="true"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>

    <p class="adm-note"><i class="bi bi-info-circle" aria-hidden="true"></i> <?= e($result['total']) ?> item<?= $result['total'] === 1 ? '' : 's' ?> in this view. Restoring brings an item back exactly as it was. A media file that is still used somewhere is never deleted.</p>

    <?php if ($result['pages'] > 1): ?>
        <nav class="adm-pager" aria-label="Pages">
            <?php if ($result['page'] > 1): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e($pageUrl($result['page'] - 1)) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Newer</a><?php endif; ?>
            <span class="adm-pager__info">Page <?= e($result['page']) ?> of <?= e($result['pages']) ?></span>
            <?php if ($result['page'] < $result['pages']): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e($pageUrl($result['page'] + 1)) ?>">Older <i class="bi bi-arrow-right" aria-hidden="true"></i></a><?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php
AdminLayout::end(['js/admin-archive.js']);