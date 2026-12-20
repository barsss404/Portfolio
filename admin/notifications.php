<?php
// admin/notifications.php

declare(strict_types=1);

/**
 * Admin: notification history, preferences and phone (Web Push) setup.
 * Every change is a POST with a CSRF token; GET never changes anything.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin   = Auth::require();
$adminId = (int) $admin['id'];

$filter = (string) ($_GET['filter'] ?? 'all') === 'unread' ? 'unread' : 'all';
$page   = max(1, (int) ($_GET['page'] ?? 1));

$params = array_filter(['filter' => $filter !== 'all' ? $filter : '', 'page' => $page > 1 ? (string) $page : ''], static fn (string $v): bool => $v !== '');
$self   = 'admin/notifications.php' . ($params !== [] ? '?' . http_build_query($params) : '');

$newKeys = null;   // set only when keys were just generated (shown once, on this response only)

// ---------- Actions ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Session::verifyCsrf(Session::requestCsrf())) {
        Session::flash('error', 'Your page expired. Please try again.');
        Auth::redirect($self);
    }

    $action   = (string) ($_POST['action'] ?? '');
    $id       = (int) ($_POST['id'] ?? 0);
    $redirect = $self;

    try {
        if ($action === 'mark_read') {
            NotificationsAdmin::markRead($id);
        } elseif ($action === 'mark_all') {
            Session::flash('notice', NotificationsAdmin::markAllRead() . ' notification(s) marked as read.');
        } elseif ($action === 'delete') {
            NotificationsAdmin::delete($id);
            Session::flash('notice', 'Notification deleted.');
        } elseif ($action === 'bulk') {
            $what = '';
            $ids  = [];
            $row  = (string) ($_POST['row'] ?? '');
            if ($row !== '' && preg_match('/^(read|delete):(\d+)$/', $row, $m) === 1) {
                $what = $m[1];
                $ids  = [(int) $m[2]];
            } else {
                $what = (string) ($_POST['bulk_action'] ?? '');
                $ids  = is_array($_POST['ids'] ?? null) ? $_POST['ids'] : [];
            }

            if (!in_array($what, ['read', 'delete'], true)) {
                Session::flash('error', 'Choose an action first.');
            } elseif ($ids === []) {
                Session::flash('error', 'Select at least one notification.');
            } else {
                $n = NotificationsAdmin::bulk($what, $ids);
                Session::flash('notice', $n . ' notification(s) ' . ($what === 'read' ? 'marked as read.' : 'deleted.'));
                if ($what === 'delete') {
                    Activity::log('notifications_deleted', 'notification', null, $n . ' notification(s) deleted');
                }
            }
        } elseif ($action === 'delete_all') {
            $n = NotificationsAdmin::deleteAll();
            Activity::log('notifications_deleted', 'notification', null, 'All notifications deleted (' . $n . ')');
            Session::flash('notice', $n . ' notification(s) deleted.');
        } elseif ($action === 'delete_read') {
            $n = NotificationsAdmin::deleteRead();
            Activity::log('notifications_deleted', 'notification', null, $n . ' read notification(s) deleted');
            Session::flash('notice', $n . ' read notification(s) deleted.');
        } elseif ($action === 'save_prefs') {
            NotificationsAdmin::savePreferences($adminId, $_POST);
            Activity::log('notification_prefs', 'notification', null, 'Changed notification preferences');
            Session::flash('notice', 'Notification preferences saved.');
        } elseif ($action === 'remove_device') {
            if (Push::removeDevice($id)) {
                Activity::log('push_device_removed', 'push', $id, 'Removed a device from phone notifications');
                Session::flash('notice', 'Device removed.');
            } else {
                Session::flash('error', 'That device no longer exists.');
            }
        } elseif ($action === 'generate_keys') {
            if (Push::isConfigured()) {
                Session::flash('error', 'Phone keys are already set up. Replacing them would disconnect every registered device.');
            } else {
                $newKeys = Push::generateKeys();
                if ($newKeys === null) {
                    Session::flash('error', 'The keys could not be generated. Check that the PHP openssl extension is enabled (and OPENSSL_CONF on Windows).');
                } else {
                    Activity::log('push_keys_generated', 'push', null, 'Generated VAPID keys');
                    $redirect = null;   // show the keys on this response; they are never stored by the app
                }
            }
        } elseif ($action === 'push_test') {
            if (!Push::isConfigured()) {
                Session::flash('error', 'Phone notifications are not set up yet.');
            } else {
                $nid  = Database::insert(
                    "INSERT INTO notifications (type, title, body, link_url) VALUES ('system', ?, ?, ?)",
                    ['Test notification', 'If you can read this on your phone, notifications work.', 'admin/notifications.php']
                );
                $sent = Push::sendToAll($nid, 'Test notification', 'If you can read this on your phone, notifications work.', url('admin/notifications.php'));
                Session::flash($sent > 0 ? 'notice' : 'error', $sent > 0
                    ? 'Test sent to ' . $sent . ' device' . ($sent === 1 ? '' : 's') . '.'
                    : 'No device accepted the test. See “Recent deliveries” below for the reason.');
            }
        } else {
            Session::flash('error', 'Unknown action.');
        }
    } catch (Throwable $e) {
        error_log('admin/notifications: ' . $e->getMessage());
        Session::flash('error', 'That action could not be completed.');
        $redirect = $self;
    }

    if ($redirect !== null) {
        Auth::redirect($redirect);
    }
}

// ---------- Data ----------
$counts     = NotificationsAdmin::counts();
$result     = NotificationsAdmin::search($filter, $page);
$prefs      = NotificationsAdmin::preferences($adminId);
$supported  = Push::isSupported();
$configured = Push::isConfigured();
$devices    = $configured || $supported ? Push::devices() : [];
$deliveries = $supported ? Push::recentDeliveries(10) : [];
$mailReady  = Mailer::isConfigured();

$filterUrl = static fn (string $f): string => url('admin/notifications.php') . ($f !== 'all' ? '?filter=' . $f : '');
$pageUrl   = static function (int $n) use ($filter): string {
    $p = array_filter(['filter' => $filter !== 'all' ? $filter : '', 'page' => $n > 1 ? (string) $n : ''], static fn (string $v): bool => $v !== '');
    return url('admin/notifications.php') . ($p !== [] ? '?' . http_build_query($p) : '');
};
$fmt = static function (?string $value): string {
    $time = strtotime((string) $value);
    return $time ? date('M j, Y g:i A', $time) : '—';
};

AdminLayout::begin($admin, 'Notifications', 'notifications.php');
AdminLayout::heading('Engagement', '<em>Notifications</em>');
?>

<?php if ($newKeys !== null): ?>
    <section class="card-pf pe-card nf-keys" aria-labelledby="nf-keys-title">
        <h2 id="nf-keys-title" class="pe-card__title">Your new <em>phone keys</em></h2>
        <p class="alert-pf"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> These are shown <strong>once</strong>. Copy both lines into your <code>.env</code> file (replace the empty <code>VAPID_PUBLIC_KEY=</code> and <code>VAPID_PRIVATE_KEY=</code> lines), save, then reload this page. Keep the private key secret.</p>
        <pre class="nf-keybox" tabindex="0">VAPID_PUBLIC_KEY=<?= e($newKeys['public']) ?>

VAPID_PRIVATE_KEY=<?= e($newKeys['private']) ?></pre>
        <p class="field-help">Use the same two lines on your online host. Changing them later disconnects every registered phone.</p>
    </section>
<?php endif; ?>

<section class="adm-stats" aria-label="Notification statistics">
    <div class="card-pf adm-stat<?= $counts['unread'] > 0 ? ' is-hot' : '' ?>">
        <span class="adm-stat__icon" aria-hidden="true"><i class="bi bi-bell"></i></span>
        <span class="adm-stat__num"><?= e($counts['unread']) ?></span>
        <span class="adm-stat__label">Unread</span>
    </div>
    <div class="card-pf adm-stat">
        <span class="adm-stat__icon" aria-hidden="true"><i class="bi bi-clock-history"></i></span>
        <span class="adm-stat__num"><?= e($counts['total']) ?></span>
        <span class="adm-stat__label">In the history</span>
    </div>
    <div class="card-pf adm-stat">
        <span class="adm-stat__icon" aria-hidden="true"><i class="bi bi-phone"></i></span>
        <span class="adm-stat__num"><?= e(count(array_filter($devices, static fn (array $d): bool => $d['expired_at'] === null))) ?></span>
        <span class="adm-stat__label">Phones / devices</span>
    </div>
</section>

<nav class="adm-tabs" aria-label="Filter">
    <a class="adm-tab<?= $filter === 'all' ? ' is-active' : '' ?>" href="<?= e($filterUrl('all')) ?>"<?= $filter === 'all' ? ' aria-current="page"' : '' ?>>All <span class="adm-tab__n"><?= e($counts['total']) ?></span></a>
    <a class="adm-tab<?= $filter === 'unread' ? ' is-active' : '' ?>" href="<?= e($filterUrl('unread')) ?>"<?= $filter === 'unread' ? ' aria-current="page"' : '' ?>>Unread <span class="adm-tab__n"><?= e($counts['unread']) ?></span></a>
</nav>

<section class="card-pf nf-list-card" aria-label="Notification history">
    <?php if ($result['rows'] === []): ?>
        <p class="adm-empty"><i class="bi bi-bell-slash" aria-hidden="true"></i> <?= $filter === 'unread' ? 'You have no unread notifications.' : 'No notifications yet.' ?></p>
    <?php else: ?>
        <form method="post" action="<?= e(url($self)) ?>" data-bulk>
            <?= Session::csrfField() ?>
            <input type="hidden" name="action" value="bulk">

            <div class="inbox-bulk">
                <label class="check-inline"><input type="checkbox" data-bulk-all> Select all</label>
                <label class="visually-hidden" for="nfBulk">Action for the selected notifications</label>
                <select class="input-pf" id="nfBulk" name="bulk_action" data-bulk-action>
                    <option value="">Do this with the selected…</option>
                    <option value="read">Mark as read</option>
                    <option value="delete">Delete</option>
                </select>
                <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm" data-bulk-apply disabled>Apply</button>
                <span class="inbox-bulk__count" data-bulk-count aria-live="polite"></span>
            </div>

            <div class="scroll-area">
                <ul class="adm-feed adm-feed--select">
                    <?php foreach ($result['rows'] as $note): ?>
                        <?php $noteUrl = Dashboard::adminLink((string) $note['link_url']); $nid = (int) $note['id']; ?>
                        <li class="<?= (int) $note['is_read'] === 0 ? 'is-unread' : '' ?>">
                            <label class="inbox-row__check">
                                <input type="checkbox" name="ids[]" value="<?= $nid ?>" data-bulk-row>
                                <span class="visually-hidden">Select “<?= e((string) $note['title']) ?>”</span>
                            </label>
                            <span class="adm-feed__icon" aria-hidden="true"><i class="bi <?= e(Dashboard::noteIcon((string) $note['type'])) ?>"></i></span>
                            <div class="adm-feed__body">
                                <?php if ($noteUrl !== null): ?><a href="<?= e($noteUrl) ?>"><strong><?= e((string) $note['title']) ?></strong></a>
                                <?php else: ?><strong><?= e((string) $note['title']) ?></strong><?php endif; ?>
                                <?php if (!empty($note['body'])): ?><small><?= e((string) $note['body']) ?></small><?php endif; ?>
                                <small><?= e(Dashboard::ago((int) $note['age'])) ?> · <?= e($fmt((string) $note['created_at'])) ?></small>
                            </div>
                            <div class="adm-actions nf-actions">
                                <?php if ((int) $note['is_read'] === 0): ?>
                                    <button type="submit" class="act-btn" name="row" value="read:<?= $nid ?>" title="Mark as read" aria-label="Mark as read"><i class="bi bi-check2" aria-hidden="true"></i></button>
                                <?php endif; ?>
                                <button type="submit" class="act-btn is-danger" name="row" value="delete:<?= $nid ?>" data-confirm="Delete this notification?" title="Delete" aria-label="Delete this notification"><i class="bi bi-trash3" aria-hidden="true"></i></button>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </form>

        <div class="nf-bulk">
            <form method="post" action="<?= e(url($self)) ?>">
                <?= Session::csrfField() ?><input type="hidden" name="action" value="mark_all">
                <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm"<?= $counts['unread'] === 0 ? ' disabled' : '' ?>><i class="bi bi-check2-all" aria-hidden="true"></i> Mark all as read</button>
            </form>
            <form method="post" action="<?= e(url($self)) ?>" data-confirm="Delete every notification you have already read?">
                <?= Session::csrfField() ?><input type="hidden" name="action" value="delete_read">
                <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm media-delete"><i class="bi bi-trash3" aria-hidden="true"></i> Delete read ones</button>
            </form>
            <form method="post" action="<?= e(url($self)) ?>" data-confirm="Delete ALL <?= e($counts['total']) ?> notifications? This cannot be undone.">
                <?= Session::csrfField() ?><input type="hidden" name="action" value="delete_all">
                <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm media-delete"><i class="bi bi-x-octagon" aria-hidden="true"></i> Delete all</button>
            </form>
        </div>

        <?php if ($result['pages'] > 1): ?>
            <nav class="adm-pager" aria-label="Pages">
                <?php if ($result['page'] > 1): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e($pageUrl($result['page'] - 1)) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Newer</a><?php endif; ?>
                <span class="adm-pager__info">Page <?= e($result['page']) ?> of <?= e($result['pages']) ?></span>
                <?php if ($result['page'] < $result['pages']): ?><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e($pageUrl($result['page'] + 1)) ?>">Older <i class="bi bi-arrow-right" aria-hidden="true"></i></a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>

<div class="adm-grid nf-grid">
    <section class="card-pf adm-panel col-5" aria-labelledby="nf-pref-title">
        <h2 id="nf-pref-title" class="adm-panel__title">How you are <em>notified</em></h2>
        <form method="post" action="<?= e(url($self)) ?>" class="form">
            <?= Session::csrfField() ?>
            <input type="hidden" name="action" value="save_prefs">
            <table class="pref-table">
                <thead><tr><th scope="col">Event</th><th scope="col">Email</th><th scope="col">Phone</th></tr></thead>
                <tbody>
                <?php foreach (NotificationsAdmin::TYPES as $type => $label): ?>
                    <tr>
                        <th scope="row"><?= e($label) ?></th>
                        <td><label class="visually-hidden" for="pe-<?= e($type) ?>">Email for <?= e($label) ?></label><input type="checkbox" id="pe-<?= e($type) ?>" name="pref[<?= e($type) ?>][email]" value="1"<?= $prefs[$type]['email'] ? ' checked' : '' ?>></td>
                        <td><label class="visually-hidden" for="pp-<?= e($type) ?>">Phone for <?= e($label) ?></label><input type="checkbox" id="pp-<?= e($type) ?>" name="pref[<?= e($type) ?>][push]" value="1"<?= $prefs[$type]['push'] ? ' checked' : '' ?>></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="field-help">Every event is always saved in the history above, whatever you choose here.<?= $mailReady ? '' : ' Email is not configured yet (the MAIL_* values in .env), so no emails are sent.' ?></p>
            <div><button type="submit" class="btn-pf btn-pf-primary btn-pf-sm"><i class="bi bi-check2" aria-hidden="true"></i> Save preferences</button></div>
        </form>
    </section>

    <section class="card-pf adm-panel col-7" aria-labelledby="nf-phone-title">
        <h2 id="nf-phone-title" class="adm-panel__title">Phone <em>notifications</em></h2>

        <?php if (!$supported): ?>
                        <p class="alert-pf alert-pf--error"><strong>Phone notifications cannot start because:</strong> <?= e(implode('; ', Push::missing())) ?>.<br>Apache is reading this php.ini file: <code><?= e((string) (php_ini_loaded_file() ?: 'none found')) ?></code></p>
        <?php elseif (!$configured): ?>
            <p>Phone notifications need a one-time pair of keys. Press the button, copy the two lines into your <code>.env</code>, and reload.</p>
            <form method="post" action="<?= e(url($self)) ?>">
                <?= Session::csrfField() ?><input type="hidden" name="action" value="generate_keys">
                <button type="submit" class="btn-pf btn-pf-primary btn-pf-sm"><i class="bi bi-key" aria-hidden="true"></i> Generate my keys</button>
            </form>
        <?php else: ?>
            <div id="pushBox" class="push-box"
                 data-key="<?= e(Push::publicKey()) ?>"
                 data-sw="<?= e(url('admin/sw.js')) ?>"
                 data-scope="<?= e(url('admin/')) ?>"
                 data-api="<?= e(url('admin/push-api.php')) ?>"
                 data-csrf="<?= e(Session::csrfToken()) ?>">
                <p class="push-box__status" id="pushStatus" role="status" aria-live="polite">Checking this device…</p>
                <p class="field-help" id="pushHint" hidden></p>
                <div class="push-box__buttons">
                    <button type="button" class="btn-pf btn-pf-primary btn-pf-sm" id="pushOn" hidden><i class="bi bi-bell" aria-hidden="true"></i> Enable on this device</button>
                    <button type="button" class="btn-pf btn-pf-outline btn-pf-sm" id="pushOff" hidden><i class="bi bi-bell-slash" aria-hidden="true"></i> Disable on this device</button>
                    <form method="post" action="<?= e(url($self)) ?>" class="push-box__test">
                        <?= Session::csrfField() ?><input type="hidden" name="action" value="push_test">
                        <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm"><i class="bi bi-send" aria-hidden="true"></i> Send a test</button>
                    </form>
                </div>
            </div>

            <?php if ($devices !== []): ?>
                <p class="footer-heading nf-sub">Registered devices</p>
                <ul class="msg-history">
                    <?php foreach ($devices as $device): ?>
                        <li class="nf-device">
                            <span>
                                <strong><?= e(Push::deviceLabel((string) $device['user_agent'])) ?></strong>
                                <small>Added <?= e($fmt((string) $device['created_at'])) ?><?= $device['last_used_at'] !== null ? ' · last used ' . e($fmt((string) $device['last_used_at'])) : '' ?></small>
                                <?php if ($device['expired_at'] !== null): ?><small class="text-danger-pf">Expired: the phone unsubscribed</small><?php endif; ?>
                            </span>
                            <form method="post" action="<?= e(url($self)) ?>" class="act-form" data-confirm="Remove this device?">
                                <?= Session::csrfField() ?><input type="hidden" name="action" value="remove_device"><input type="hidden" name="id" value="<?= (int) $device['id'] ?>">
                                <button type="submit" class="act-btn is-danger" title="Remove" aria-label="Remove this device"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        <?php endif; ?>

        <details class="nf-help">
            <summary>Requirements and phone setup</summary>
            <ul>
                <li><strong>HTTPS:</strong> browsers only allow push on HTTPS sites. <code>localhost</code> counts as secure, so you can test on your PC. Your online site needs its SSL certificate active.</li>
                <li><strong>Phone testing on XAMPP:</strong> a phone cannot reach <code>localhost</code> without HTTPS, so enable it on the phone after the site is online.</li>
                <li><strong>Android (Chrome, Edge, Firefox):</strong> open the admin, press “Enable on this device”, and allow notifications.</li>
                <li><strong>iPhone / iPad (iOS 16.4+):</strong> open the admin in Safari, tap Share → <em>Add to Home Screen</em>, open the app from the Home Screen, then press “Enable on this device”. Notifications do not work from a normal Safari tab.</li>
                <li>Delivery goes through Google, Mozilla or Apple push servers. It is free, but a notification can occasionally arrive late. Email stays your backup.</li>
            </ul>
        </details>
    </section>
</div>

<?php if ($supported && $configured && $deliveries !== []): ?>
    <section class="card-pf pe-card" aria-labelledby="nf-del-title">
        <h2 id="nf-del-title" class="pe-card__title">Recent <em>deliveries</em></h2>
        <div class="adm-table-wrap">
            <table class="adm-table">
                <thead><tr><th scope="col">When</th><th scope="col">Notification</th><th scope="col">Result</th></tr></thead>
                <tbody>
                <?php foreach ($deliveries as $d): ?>
                    <tr>
                        <td data-label="When" class="adm-nowrap"><?= e($fmt((string) $d['created_at'])) ?></td>
                        <td data-label="Notification"><?= e((string) $d['title']) ?></td>
                        <td data-label="Result">
                            <span class="badge-status badge-status--<?= $d['status'] === 'sent' ? 'sent' : ($d['status'] === 'expired' ? 'read' : 'spam') ?>"><?= e(ucfirst((string) $d['status'])) ?></span>
                            <?php if (!empty($d['error'])): ?><small class="sk-note"><?= e((string) $d['error']) ?></small><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php
AdminLayout::end(['js/admin-bulk.js', 'js/admin-push.js']);