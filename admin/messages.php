<?php
// admin/messages.php

declare(strict_types=1);

/**
 * Admin: messages inbox.
 *   messages.php             the list (tabs, search, bulk actions)
 *   messages.php?id=12       one message with its conversation and the reply form
 * Every change is a POST with a CSRF token. The one deliberate exception: opening a message
 * marks it as read (harmless and reversible, like any mail program).
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin   = Auth::require();
$adminId = (int) $admin['id'];

// ---------- Where we are ----------
$tab = (string) ($_GET['tab'] ?? 'inbox');
if (!in_array($tab, Inbox::tabs(), true)) {
    $tab = 'inbox';
}
$q      = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$page   = max(1, (int) ($_GET['page'] ?? 1));
$viewId = max(0, (int) ($_GET['id'] ?? 0));

$listParams = array_filter(
    ['tab' => $tab !== 'inbox' ? $tab : '', 'q' => $q, 'page' => $page > 1 ? (string) $page : ''],
    static fn (string $value): bool => $value !== ''
);
$backParams = array_filter(['tab' => $tab !== 'inbox' ? $tab : '', 'q' => $q], static fn (string $value): bool => $value !== '');

$listPath   = 'admin/messages.php' . ($listParams !== [] ? '?' . http_build_query($listParams) : '');
$detailPath = static fn (int $id): string => 'admin/messages.php?' . http_build_query(['id' => $id] + $backParams);

// ---------- Actions ----------
$replyErrors = [];
$replyForm   = ['subject' => '', 'body' => ''];
$replyNote   = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Session::verifyCsrf(Session::requestCsrf())) {
        Session::flash('error', 'Your page expired. Please try again.');
        Auth::redirect($viewId > 0 ? $detailPath($viewId) : $listPath);
    }

    $action = (string) ($_POST['action'] ?? '');
    $id     = (int) ($_POST['id'] ?? $viewId);

    $verbs = [
        'mark_read' => 'marked as read', 'mark_unread' => 'marked as unread',
        'archive' => 'archived', 'spam' => 'marked as spam',
    ];

    $redirect = null;

    try {
        if (isset(Inbox::STATUS_ACTIONS[$action])) {
            if (Inbox::setStatus($id, Inbox::STATUS_ACTIONS[$action])) {
                Session::flash('notice', 'Message ' . $verbs[$action] . '.');
                Activity::log('message_' . $action, 'message', $id, 'Message ' . $verbs[$action]);
            } else {
                Session::flash('error', 'That message no longer exists.');
            }
            $redirect = $listPath;
        } elseif ($action === 'restore') {
            if (Inbox::restore($id)) {
                Session::flash('notice', 'Message moved back to the inbox.');
                Activity::log('message_restore', 'message', $id, 'Message restored to the inbox');
            } else {
                Session::flash('error', 'That message cannot be restored.');
            }
            $redirect = $viewId > 0 ? $detailPath($id) : $listPath;
        } elseif ($action === 'delete') {
            $subject = Inbox::softDelete($id, $adminId);
            if ($subject !== null) {
                Session::flash('notice', 'Message deleted. It can be restored from the recycle bin for ' . (int) config('app.trash_retention_days', 30) . ' days.');
                Activity::log('message_delete', 'message', $id, 'Deleted a message (recycle bin)');
            } else {
                Session::flash('error', 'That message no longer exists.');
            }
            $redirect = $listPath;
        } elseif ($action === 'bulk') {
            $bulk = (string) ($_POST['bulk_action'] ?? '');
            $ids  = is_array($_POST['ids'] ?? null) ? $_POST['ids'] : [];
            if (!isset(Inbox::STATUS_ACTIONS[$bulk]) && $bulk !== 'delete') {
                Session::flash('error', 'Choose an action first.');
            } elseif ($ids === []) {
                Session::flash('error', 'Select at least one message.');
            } else {
                $done = Inbox::bulk($bulk, $ids, $adminId);
                $word = $bulk === 'delete' ? 'deleted' : ($verbs[$bulk] ?? '');
                Session::flash('notice', $done . ' message' . ($done === 1 ? '' : 's') . ' ' . $word . '.');
                Activity::log('message_bulk_' . $bulk, 'message', null, $done . ' message(s) ' . $word);
            }
            $redirect = $listPath;
        } elseif ($action === 'reply' && $viewId > 0) {
            $replyForm = ['subject' => (string) ($_POST['subject'] ?? ''), 'body' => (string) ($_POST['body'] ?? '')];

            if (!RateLimiter::allow('reply_admin', (string) $adminId, 20, 3600)) {
                $replyNote = 'You have sent many replies in the last hour. Please wait a little before sending more.';
            } else {
                @set_time_limit(60);
                $result = Inbox::reply($viewId, $adminId, $replyForm['subject'], $replyForm['body']);
                if ($result['reply_id'] === null) {
                    $replyErrors = $result['errors'];
                    $replyNote   = $result['error'];
                } else {
                    Activity::log($result['ok'] ? 'message_reply' : 'message_reply_failed', 'message', $viewId, $result['ok'] ? 'Replied to a message' : 'Reply saved but not delivered');
                    Session::flash($result['ok'] ? 'notice' : 'error', $result['ok']
                        ? 'Reply sent.'
                        : 'The reply was saved but could not be delivered: ' . $result['error'] . ' You can press Resend below.');
                    $redirect = $detailPath($viewId);
                }
            }
            // Validation problem: fall through and show the form again with what was typed
        } elseif ($action === 'resend' && $viewId > 0) {
            $result = Inbox::resend((int) ($_POST['reply_id'] ?? 0));
            Session::flash($result['ok'] ? 'notice' : 'error', $result['ok'] ? 'Reply sent.' : 'Still could not deliver it: ' . $result['error']);
            Activity::log($result['ok'] ? 'message_resend' : 'message_resend_failed', 'message', $viewId, $result['ok'] ? 'Resent a reply' : 'Resend failed');
            $redirect = $detailPath($viewId);
        } else {
            Session::flash('error', 'Unknown action.');
            $redirect = $viewId > 0 ? $detailPath($viewId) : $listPath;
        }
    } catch (Throwable $e) {
        error_log('admin/messages: ' . $e->getMessage());
        Session::flash('error', 'That action could not be completed.');
        $redirect = $viewId > 0 ? $detailPath($viewId) : $listPath;
    }

    if ($redirect !== null) {
        Auth::redirect($redirect);
    }
}

// =====================================================================
// One message
// =====================================================================
if ($viewId > 0) {
    $message = Inbox::find($viewId);
    if ($message === null) {
        Session::flash('error', 'That message was not found. It may have been deleted.');
        Auth::redirect($listPath);
    }

    if ($message['status'] === 'unread') {
        Inbox::markRead($viewId);
        $message['status'] = 'read';
    } else {
        Inbox::markRead($viewId);   // also clears the dashboard notification if it is still unread
    }

    $history   = Inbox::history((string) $message['email'], $viewId);
    $mailReady = Mailer::isConfigured();
    $backUrl   = url('admin/messages.php' . ($backParams !== [] ? '?' . http_build_query($backParams) : ''));
    $formUrl   = url($detailPath($viewId));

    if ($replyForm['subject'] === '' && $replyForm['body'] === '') {
        $base = (string) $message['subject'];
        $replyForm['subject'] = preg_match('/^re:\s/i', $base) === 1 ? $base : 'Re: ' . $base;
    }

    AdminLayout::begin($admin, 'Message', 'messages.php');
    AdminLayout::heading(
        'Inbox',
        'Message from <em>' . e((string) $message['full_name']) . '</em>',
        '<a class="btn-pf btn-pf-outline btn-pf-sm" href="' . e($backUrl) . '"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to the inbox</a>'
    );

    require BASE_PATH . '/includes/inbox-detail.php';

    AdminLayout::end(['js/admin-messages.js']);
    return;   // the list below is only for the no-id view
}

// =====================================================================
// The list
// =====================================================================
$counts = Inbox::counts();
$result = Inbox::search($tab, $q, $page);
$rows   = $result['rows'];

$tabUrl = static function (string $name) use ($q): string {
    $params = array_filter(['tab' => $name !== 'inbox' ? $name : '', 'q' => $q], static fn (string $value): bool => $value !== '');
    return url('admin/messages.php') . ($params !== [] ? '?' . http_build_query($params) : '');
};
$pageUrl = static function (int $number) use ($tab, $q): string {
    $params = array_filter(['tab' => $tab !== 'inbox' ? $tab : '', 'q' => $q, 'page' => $number > 1 ? (string) $number : ''], static fn (string $value): bool => $value !== '');
    return url('admin/messages.php') . ($params !== [] ? '?' . http_build_query($params) : '');
};

AdminLayout::begin($admin, 'Messages', 'messages.php');
AdminLayout::heading('Engagement', '<em>Messages</em>');
?>

<nav class="adm-tabs" aria-label="Message folders">
    <?php foreach (['inbox' => 'Inbox', 'unread' => 'Unread', 'replied' => 'Replied', 'archived' => 'Archived', 'spam' => 'Spam'] as $name => $label): ?>
        <a class="adm-tab<?= $tab === $name ? ' is-active' : '' ?>" href="<?= e($tabUrl($name)) ?>"<?= $tab === $name ? ' aria-current="page"' : '' ?>>
            <?= e($label) ?> <span class="adm-tab__n"><?= e($counts[$name]) ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<form class="adm-toolbar" method="get" action="<?= e(url('admin/messages.php')) ?>">
    <?php if ($tab !== 'inbox'): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
    <div class="adm-toolbar__search">
        <label class="visually-hidden" for="mq">Search messages</label>
        <input class="input-pf" type="search" id="mq" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Search name, email, subject or text">
    </div>
    <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm"><i class="bi bi-search" aria-hidden="true"></i> Search</button>
    <?php if ($q !== ''): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e($tabUrl($tab)) ?>">Clear</a><?php endif; ?>
</form>

<?php if ($rows === []): ?>
    <div class="adm-emptybox card-pf">
        <i class="bi bi-envelope-open" aria-hidden="true"></i>
        <p class="lead"><?= $q !== '' ? 'No messages match your search.' : ($tab === 'spam' ? 'No spam. Nice and clean.' : 'No messages here yet.') ?></p>
    </div>
<?php else: ?>
    <form method="post" action="<?= e(url($listPath)) ?>" class="inbox-form" id="bulkForm">
        <?= Session::csrfField() ?>
        <input type="hidden" name="action" value="bulk">

        <div class="inbox-bulk">
            <label class="check-inline"><input type="checkbox" id="selectAll"> Select all</label>
            <label class="visually-hidden" for="bulkAction">Action for the selected messages</label>
            <select class="input-pf" id="bulkAction" name="bulk_action">
                <option value="">Do this with the selected…</option>
                <option value="mark_read">Mark as read</option>
                <option value="mark_unread">Mark as unread</option>
                <option value="archive">Archive</option>
                <option value="spam">Mark as spam</option>
                <option value="delete">Delete</option>
            </select>
            <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm" id="bulkApply" disabled>Apply</button>
            <span class="inbox-bulk__count" id="bulkCount" aria-live="polite"></span>
        </div>

        <ul class="inbox-list card-pf">
            <?php foreach ($rows as $row): ?>
                <?php
                $rowId   = (int) $row['id'];
                $unread  = $row['status'] === 'unread';
                $openUrl = url($detailPath($rowId));
                $ts      = strtotime((string) $row['created_at']);
                ?>
                <li class="inbox-row<?= $unread ? ' is-unread' : '' ?>">
                    <label class="inbox-row__check">
                        <input type="checkbox" name="ids[]" value="<?= $rowId ?>" data-row-check>
                        <span class="visually-hidden">Select message from <?= e((string) $row['full_name']) ?></span>
                    </label>
                    <a class="inbox-row__main" href="<?= e($openUrl) ?>">
                        <span class="inbox-row__top">
                            <strong class="inbox-row__name"><?= e((string) $row['full_name']) ?></strong>
                            <span class="inbox-row__email"><?= e((string) $row['email']) ?></span>
                        </span>
                        <span class="inbox-row__subject"><?= e((string) $row['subject']) ?></span>
                        <span class="inbox-row__snippet"><?= e((string) $row['snippet']) ?></span>
                    </a>
                    <div class="inbox-row__side">
                        <span class="inbox-row__date"><?= $ts ? e(date('M j, g:i A', $ts)) : '' ?></span>
                        <span class="badge-status badge-status--<?= e((string) $row['status']) ?>"><?= e(ucfirst((string) $row['status'])) ?></span>
                        <?php if ((int) $row['reply_count'] > 0): ?>
                            <span class="inbox-row__replies" title="Replies sent"><i class="bi bi-reply" aria-hidden="true"></i> <?= e((int) $row['reply_count']) ?></span>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </form>

    <p class="adm-note"><?= e($result['total']) ?> message<?= $result['total'] === 1 ? '' : 's' ?> in this view. Opening a message marks it as read.</p>

    <?php if ($result['pages'] > 1): ?>
        <nav class="adm-pager" aria-label="Pages">
            <?php if ($result['page'] > 1): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e($pageUrl($result['page'] - 1)) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Newer</a><?php endif; ?>
            <span class="adm-pager__info">Page <?= e($result['page']) ?> of <?= e($result['pages']) ?></span>
            <?php if ($result['page'] < $result['pages']): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e($pageUrl($result['page'] + 1)) ?>">Older <i class="bi bi-arrow-right" aria-hidden="true"></i></a><?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php
AdminLayout::end(['js/admin-messages.js']);