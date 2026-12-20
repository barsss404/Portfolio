<?php
// admin/reviews.php

declare(strict_types=1);

/**
 * Admin: reviews moderation.
 *   reviews.php            the list (status tabs, search, star filter, bulk actions)
 *   reviews.php?id=7       one review with moderation buttons and the public response form
 * Every change is a POST with a CSRF token. Opening a review only clears its dashboard notification.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin   = Auth::require();
$adminId = (int) $admin['id'];

// ---------- Where we are ----------
$tab = (string) ($_GET['tab'] ?? 'pending');
if (!in_array($tab, ReviewsAdmin::tabs(), true)) {
    $tab = 'pending';
}
$q      = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$stars  = (int) ($_GET['stars'] ?? 0);
if ($stars < 1 || $stars > 5) {
    $stars = 0;
}
$page   = max(1, (int) ($_GET['page'] ?? 1));
$viewId = max(0, (int) ($_GET['id'] ?? 0));

$keep = static fn (array $params): array => array_filter($params, static fn ($value): bool => $value !== '');

$baseParams = [
    'tab'   => $tab !== 'pending' ? $tab : '',
    'q'     => $q,
    'stars' => $stars > 0 ? (string) $stars : '',
];
$backParams = $keep($baseParams);
$listParams = $keep($baseParams + ['page' => $page > 1 ? (string) $page : '']);

$listPath   = 'admin/reviews.php' . ($listParams !== [] ? '?' . http_build_query($listParams) : '');
$detailPath = static fn (int $id): string => 'admin/reviews.php?' . http_build_query(['id' => $id] + $backParams);

// ---------- Actions ----------
$responseForm  = '';
$responseError = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $stay = $viewId > 0 ? $detailPath($viewId) : $listPath;

    if (!Session::verifyCsrf(Session::requestCsrf())) {
        Session::flash('error', 'Your page expired. Please try again.');
        Auth::redirect($stay);
    }

    $action   = (string) ($_POST['action'] ?? '');
    $id       = (int) ($_POST['id'] ?? $viewId);
    $verbs    = ['approve' => 'approved', 'reject' => 'rejected', 'archive' => 'archived'];
    $redirect = null;

    try {
        if (isset(ReviewsAdmin::STATUS_ACTIONS[$action])) {
            $result = ReviewsAdmin::setStatus($id, ReviewsAdmin::STATUS_ACTIONS[$action]);
            if ($result['ok']) {
                Session::flash('notice', 'Review from ' . $result['name'] . ' was ' . $verbs[$action] . '.');
                Activity::log('review_' . $verbs[$action], 'review', $id, 'Review ' . $verbs[$action]);
            } else {
                Session::flash('error', $result['error']);
            }
            $redirect = $stay;
        } elseif ($action === 'restore') {
            if (ReviewsAdmin::restore($id)) {
                Session::flash('notice', 'Review moved back to pending.');
                Activity::log('review_restored', 'review', $id, 'Review moved back to pending');
            } else {
                Session::flash('error', 'That review cannot be moved back.');
            }
            $redirect = $stay;
        } elseif ($action === 'respond' && $viewId > 0) {
            $responseForm = (string) ($_POST['response'] ?? '');
            $result       = ReviewsAdmin::respond($viewId, $responseForm);
            if ($result['ok']) {
                Session::flash('notice', 'Your response was saved.');
                Activity::log('review_responded', 'review', $viewId, 'Responded to a review');
                $redirect = $stay;
            } else {
                $responseError = $result['error'];   // show the form again with what was typed
            }
        } elseif ($action === 'remove_response') {
            if (ReviewsAdmin::removeResponse($id)) {
                Session::flash('notice', 'Your response was removed.');
                Activity::log('review_response_removed', 'review', $id, 'Removed a review response');
            } else {
                Session::flash('error', 'That review no longer exists.');
            }
            $redirect = $stay;
        } elseif ($action === 'delete') {
            if (ReviewsAdmin::softDelete($id, $adminId) !== null) {
                Session::flash('notice', 'Review deleted. It can be restored from the recycle bin for ' . (int) config('app.trash_retention_days', 30) . ' days.');
                Activity::log('review_deleted', 'review', $id, 'Deleted a review (recycle bin)');
            } else {
                Session::flash('error', 'That review no longer exists.');
            }
            $redirect = $listPath;
        } elseif ($action === 'bulk') {
            $bulk = (string) ($_POST['bulk_action'] ?? '');
            $ids  = is_array($_POST['ids'] ?? null) ? $_POST['ids'] : [];
            if (!isset(ReviewsAdmin::STATUS_ACTIONS[$bulk]) && $bulk !== 'delete') {
                Session::flash('error', 'Choose an action first.');
            } elseif ($ids === []) {
                Session::flash('error', 'Select at least one review.');
            } else {
                $done = ReviewsAdmin::bulk($bulk, $ids, $adminId);
                $word = $bulk === 'delete' ? 'deleted' : $verbs[$bulk];
                Session::flash('notice', $done . ' review' . ($done === 1 ? '' : 's') . ' ' . $word . '.');
                Activity::log('review_bulk_' . $bulk, 'review', null, $done . ' review(s) ' . $word);
            }
            $redirect = $listPath;
        } else {
            Session::flash('error', 'Unknown action.');
            $redirect = $stay;
        }
    } catch (Throwable $e) {
        error_log('admin/reviews: ' . $e->getMessage());
        Session::flash('error', 'That action could not be completed.');
        $redirect = $stay;
    }

    if ($redirect !== null) {
        Auth::redirect($redirect);
    }
}

// =====================================================================
// One review
// =====================================================================
if ($viewId > 0) {
    $review = ReviewsAdmin::find($viewId);
    if ($review === null) {
        Session::flash('error', 'That review was not found. It may have been deleted.');
        Auth::redirect($listPath);
    }

    ReviewsAdmin::markNotificationRead($viewId);

    $backUrl = url('admin/reviews.php' . ($backParams !== [] ? '?' . http_build_query($backParams) : ''));
    $formUrl = url($detailPath($viewId));

    if ($responseForm === '') {
        $responseForm = (string) ($review['admin_response'] ?? '');
    }

    AdminLayout::begin($admin, 'Review', 'reviews.php');
    AdminLayout::heading(
        'Reviews',
        'Review from <em>' . e((string) $review['reviewer_name']) . '</em>',
        '<a class="btn-pf btn-pf-outline btn-pf-sm" href="' . e($backUrl) . '"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to reviews</a>'
    );

    require BASE_PATH . '/includes/review-detail.php';

    AdminLayout::end(['js/admin-reviews.js']);
    return;
}

// =====================================================================
// The list
// =====================================================================
$counts = ReviewsAdmin::counts();
$stats  = ReviewsAdmin::stats();
$result = ReviewsAdmin::search($tab, $q, $stars, $page);
$rows   = $result['rows'];

$tabUrl = static function (string $name) use ($q, $stars): string {
    $params = array_filter(
        ['tab' => $name !== 'pending' ? $name : '', 'q' => $q, 'stars' => $stars > 0 ? (string) $stars : ''],
        static fn ($value): bool => $value !== ''
    );
    return url('admin/reviews.php') . ($params !== [] ? '?' . http_build_query($params) : '');
};
$pageUrl = static function (int $number) use ($baseParams): string {
    $params = array_filter($baseParams + ['page' => $number > 1 ? (string) $number : ''], static fn ($value): bool => $value !== '');
    return url('admin/reviews.php') . ($params !== [] ? '?' . http_build_query($params) : '');
};

$tabLabels = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'archived' => 'Archived', 'unverified' => 'Unverified'];
$emptyText = [
    'pending'    => 'Nothing is waiting for moderation.',
    'approved'   => 'No approved reviews yet.',
    'rejected'   => 'No rejected reviews.',
    'archived'   => 'No archived reviews.',
    'unverified' => 'No reviews are waiting for email confirmation.',
];
$filtered = ($q !== '' || $stars > 0);

AdminLayout::begin($admin, 'Reviews', 'reviews.php');
AdminLayout::heading('Engagement', '<em>Reviews</em>');
?>

<section class="adm-stats" aria-label="Review statistics">
    <div class="card-pf adm-stat">
        <span class="adm-stat__icon" aria-hidden="true"><i class="bi bi-star-half"></i></span>
        <span class="adm-stat__num"><?= $stats['avg'] !== null ? e(number_format($stats['avg'], 1)) . ' / 5' : '—' ?></span>
        <span class="adm-stat__label">Average rating (approved)</span>
    </div>
    <div class="card-pf adm-stat">
        <span class="adm-stat__icon" aria-hidden="true"><i class="bi bi-patch-check"></i></span>
        <span class="adm-stat__num"><?= e($stats['approved']) ?></span>
        <span class="adm-stat__label">Visible on the website</span>
    </div>
    <div class="card-pf adm-stat<?= $counts['pending'] > 0 ? ' is-hot' : '' ?>">
        <span class="adm-stat__icon" aria-hidden="true"><i class="bi bi-hourglass-split"></i></span>
        <span class="adm-stat__num"><?= e($counts['pending']) ?></span>
        <span class="adm-stat__label">Awaiting moderation</span>
    </div>
</section>

<nav class="adm-tabs" aria-label="Review status">
    <?php foreach ($tabLabels as $name => $label): ?>
        <a class="adm-tab<?= $tab === $name ? ' is-active' : '' ?>" href="<?= e($tabUrl($name)) ?>"<?= $tab === $name ? ' aria-current="page"' : '' ?>>
            <?= e($label) ?> <span class="adm-tab__n"><?= e($counts[$name]) ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<form class="adm-toolbar" method="get" action="<?= e(url('admin/reviews.php')) ?>">
    <?php if ($tab !== 'pending'): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
    <div class="adm-toolbar__search">
        <label class="visually-hidden" for="rq">Search reviews</label>
        <input class="input-pf" type="search" id="rq" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Search name, email or feedback">
    </div>
    <div>
        <label class="visually-hidden" for="rstars">Filter by rating</label>
        <select class="input-pf" id="rstars" name="stars">
            <option value="0">All ratings</option>
            <?php for ($n = 5; $n >= 1; $n--): ?>
                <option value="<?= $n ?>"<?= $stars === $n ? ' selected' : '' ?>><?= $n ?> star<?= $n === 1 ? '' : 's' ?></option>
            <?php endfor; ?>
        </select>
    </div>
    <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm"><i class="bi bi-search" aria-hidden="true"></i> Filter</button>
    <?php if ($filtered): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e($tabUrl($tab) === url('admin/reviews.php') ? url('admin/reviews.php') : url('admin/reviews.php') . ($tab !== 'pending' ? '?tab=' . rawurlencode($tab) : '')) ?>">Clear</a><?php endif; ?>
</form>

<?php if ($rows === []): ?>
    <div class="adm-emptybox card-pf">
        <i class="bi bi-chat-heart" aria-hidden="true"></i>
        <p class="lead"><?= $filtered ? 'No reviews match your filters.' : e($emptyText[$tab]) ?></p>
    </div>
<?php else: ?>
    <form method="post" action="<?= e(url($listPath)) ?>" class="inbox-form" id="bulkForm">
        <?= Session::csrfField() ?>
        <input type="hidden" name="action" value="bulk">

        <div class="inbox-bulk">
            <label class="check-inline"><input type="checkbox" id="selectAll"> Select all</label>
            <label class="visually-hidden" for="bulkAction">Action for the selected reviews</label>
            <select class="input-pf" id="bulkAction" name="bulk_action">
                <option value="">Do this with the selected…</option>
                <?php if ($tab !== 'unverified'): ?>
                    <option value="approve">Approve &amp; publish</option>
                    <option value="reject">Reject</option>
                    <option value="archive">Archive</option>
                <?php endif; ?>
                <option value="delete">Delete</option>
            </select>
            <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm" id="bulkApply" disabled>Apply</button>
            <span class="inbox-bulk__count" id="bulkCount" aria-live="polite"></span>
        </div>

        <ul class="inbox-list card-pf">
            <?php foreach ($rows as $row): ?>
                <?php
                $rowId   = (int) $row['id'];
                $openUrl = url($detailPath($rowId));
                $ts      = strtotime((string) $row['created_at']);
                ?>
                <li class="inbox-row<?= $row['status'] === 'pending' ? ' is-unread' : '' ?>">
                    <label class="inbox-row__check">
                        <input type="checkbox" name="ids[]" value="<?= $rowId ?>" data-row-check>
                        <span class="visually-hidden">Select review from <?= e((string) $row['reviewer_name']) ?></span>
                    </label>
                    <a class="inbox-row__main" href="<?= e($openUrl) ?>">
                        <span class="inbox-row__top">
                            <strong class="inbox-row__name"><?= e((string) $row['reviewer_name']) ?></strong>
                            <span class="inbox-row__email"><?= e((string) $row['reviewer_email']) ?></span>
                        </span>
                        <span class="inbox-row__subject"><?= ReviewsAdmin::stars((int) $row['rating']) ?></span>
                        <span class="inbox-row__snippet"><?= e((string) $row['snippet']) ?></span>
                    </a>
                    <div class="inbox-row__side">
                        <span class="inbox-row__date"><?= $ts ? e(date('M j, g:i A', $ts)) : '' ?></span>
                        <span class="badge-status badge-status--<?= e((string) $row['status']) ?>"><?= e(ucfirst((string) $row['status'])) ?></span>
                        <?php if ((int) $row['has_response'] === 1): ?>
                            <span class="inbox-row__replies" title="You responded"><i class="bi bi-reply-fill" aria-hidden="true"></i> Responded</span>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </form>

    <p class="adm-note"><?= e($result['total']) ?> review<?= $result['total'] === 1 ? '' : 's' ?> in this view. Only approved reviews appear on the website.</p>

    <?php if ($result['pages'] > 1): ?>
        <nav class="adm-pager" aria-label="Pages">
            <?php if ($result['page'] > 1): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e($pageUrl($result['page'] - 1)) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Newer</a><?php endif; ?>
            <span class="adm-pager__info">Page <?= e($result['page']) ?> of <?= e($result['pages']) ?></span>
            <?php if ($result['page'] < $result['pages']): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e($pageUrl($result['page'] + 1)) ?>">Older <i class="bi bi-arrow-right" aria-hidden="true"></i></a><?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php
AdminLayout::end(['js/admin-reviews.js']);