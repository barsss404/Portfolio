<?php
// admin/index.php

declare(strict_types=1);

/**
 * Admin dashboard. Every number comes from the database.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin = Auth::require();

// ---------- POST: mark notifications as read (POST + CSRF only, then redirect) ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Session::verifyCsrf(Session::requestCsrf())) {
        Session::flash('error', 'Your page expired. Please try again.');
    } elseif (($_POST['action'] ?? '') === 'read_notifications') {
        try {
            $changed = Database::execute('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE is_read = 0');
            Activity::log('notifications_read', 'notification', null, $changed . ' notification(s) marked as read');
            Session::flash('notice', 'All notifications are marked as read.');
        } catch (Throwable $e) {
            error_log('dashboard read: ' . $e->getMessage());
            Session::flash('error', 'Could not update the notifications.');
        }
    }
    Auth::redirect('admin/index.php');
}

$data = Dashboard::collect();

$p = $data['projects'];
$m = $data['messages'];
$r = $data['reviews'];
$a = $data['achievements'];

// ---------- Stat tiles: label, value, icon, admin page, needs attention? ----------
$cards = [
    ['Total projects',        $p['total'],     'bi-kanban',               'projects.php',     false],
    ['Published projects',    $p['published'], 'bi-eye',                  'projects.php',     false],
    ['Draft projects',        $p['draft'],     'bi-pencil-square',        'projects.php',     false],
    ['Total messages',        $m['total'],     'bi-envelope',             'messages.php',     false],
    ['Unread messages',       $m['unread'],    'bi-envelope-exclamation', 'messages.php',     $m['unread'] > 0],
    ['Pending reviews',       $r['pending'],   'bi-hourglass-split',      'reviews.php',      $r['pending'] > 0],
    ['Approved reviews',      $r['approved'],  'bi-patch-check',          'reviews.php',      false],
    ['Average rating',        $r['avg'] !== null ? number_format($r['avg'], 1) . ' / 5' : '—', 'bi-star-half', 'reviews.php', false],
    ['Achievements',          $a['total'],     'bi-trophy',               'achievements.php', false],
    ['Resume & CV downloads', $data['downloads'], 'bi-download',          'documents.php',    false],
];

// ---------- Chart data (a chart is drawn only when it has real data) ----------
$ratingOrder  = [5, 4, 3, 2, 1];
$ratingValues = array_map(static fn (int $star): int => (int) $r['dist'][$star], $ratingOrder);
$ratingTotal  = array_sum($ratingValues);
$monthsTotal  = array_sum($data['months']['values']);
$projectTotal = $p['published'] + $p['draft'] + $p['archived'];

$chartData = [
    'rating'   => $ratingValues,
    'months'   => $data['months'],
    'projects' => ['labels' => ['Published', 'Draft', 'Archived'], 'values' => [$p['published'], $p['draft'], $p['archived']]],
];

$ratingSummary = 'Approved reviews by rating: ' . implode(', ', array_map(
    static fn (int $star, int $n): string => $star . ' stars: ' . $n,
    $ratingOrder,
    $ratingValues
));
$monthSummary = 'Messages received per month: ' . implode(', ', array_map(
    static fn (string $label, int $n): string => $label . ': ' . $n,
    $data['months']['labels'],
    $data['months']['values']
));
$projectSummary = 'Projects by status: published ' . $p['published'] . ', draft ' . $p['draft'] . ', archived ' . $p['archived'];

// ---------- Checklist progress ----------
$checkDone  = count(array_filter($data['checklist'], static fn (array $item): bool => $item['done']));
$checkTotal = count($data['checklist']);
$checkPct   = $checkTotal > 0 ? (int) round($checkDone / $checkTotal * 100) : 0;

// ---------- Session info ----------
$loginAt = (int) Session::get('login_at', 0);
$idleMin = (int) round((int) config('app.session.idle_timeout', 1800) / 60);
$isHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';

// ---------- Banner ----------
$display   = (string) ($admin['display_name'] ?? 'Admin');
$attention = [];
if ($m['unread'] > 0) {
    $attention[] = ['bi-envelope-exclamation', $m['unread'] . ' unread message' . ($m['unread'] === 1 ? '' : 's'), AdminLayout::pageUrl('messages.php')];
}
if ($r['pending'] > 0) {
    $attention[] = ['bi-hourglass-split', $r['pending'] . ' review' . ($r['pending'] === 1 ? '' : 's') . ' waiting for approval', AdminLayout::pageUrl('reviews.php')];
}
if ($data['unread_notes'] > 0) {
    $attention[] = ['bi-bell', $data['unread_notes'] . ' unread notification' . ($data['unread_notes'] === 1 ? '' : 's'), AdminLayout::pageUrl('notifications.php')];
}

$modelFile = BASE_PATH . '/Images/model-me.png';
$modelUrl  = is_file($modelFile) ? url('Images/model-me.png') . '?v=' . (int) @filemtime($modelFile) : null;

AdminLayout::begin($admin, 'Dashboard', 'index.php');
?>

<?php if (!$data['ok']): ?>
    <p class="alert-pf alert-pf--error" role="alert">Some numbers could not be loaded. Check the database connection and the PHP error log.</p>
<?php endif; ?>

<section class="card-pf dash-hero" aria-label="Welcome">
    <div class="bubbles" aria-hidden="true"><?= AuthPage::bubbles(8) ?></div>

    <div class="dash-hero__copy">
        <span class="eyebrow"><?= e(date('l, F j, Y')) ?></span>
        <h1>Hello, <em><?= e($display) ?></em></h1>

        <?php if ($attention): ?>
            <p class="dash-hero__label">Needs your attention:</p>
            <ul class="dash-attn">
                <?php foreach ($attention as [$attIcon, $attText, $attUrl]): ?>
                    <li><a href="<?= e($attUrl ?? url('admin/index.php')) ?>"><i class="bi <?= e($attIcon) ?>" aria-hidden="true"></i> <?= e($attText) ?></a></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="dash-hero__ok"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> Everything is up to date. Nothing is waiting for you.</p>
        <?php endif; ?>

        <div class="dash-hero__actions">
            <a class="btn-pf btn-pf-primary btn-pf-sm" href="<?= e(url('admin/project-edit.php')) ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i> New project</a>
            <a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e(AdminLayout::pageUrl('messages.php') ?? url('admin/index.php')) ?>"><i class="bi bi-envelope" aria-hidden="true"></i> Messages</a>
            <a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e(AdminLayout::pageUrl('reviews.php') ?? url('admin/index.php')) ?>"><i class="bi bi-star" aria-hidden="true"></i> Reviews</a>
            <a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e(url('/')) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> View website</a>
        </div>
    </div>

    <?php if ($modelUrl !== null): ?>
        <img class="dash-hero__img" src="<?= e($modelUrl) ?>" alt="" decoding="async">
    <?php endif; ?>
</section>

<section class="dash-stats" aria-label="Statistics">
    <?php foreach ($cards as [$label, $value, $icon, $file, $hot]): ?>
        <?php
        $cardUrl = AdminLayout::pageUrl($file);
        $tag     = $cardUrl !== null ? 'a' : 'div';
        ?>
        <<?= $tag ?> class="card-pf dstat<?= $hot ? ' is-hot' : '' ?><?= $cardUrl !== null ? ' dstat--link' : '' ?>"<?= $cardUrl !== null ? ' href="' . e($cardUrl) . '"' : '' ?>>
            <span class="dstat__icon" aria-hidden="true"><i class="bi <?= e($icon) ?>"></i></span>
            <span class="dstat__text">
                <span class="dstat__num"><?= e($value) ?></span>
                <span class="dstat__label"><?= e($label) ?></span>
            </span>
        </<?= $tag ?>>
    <?php endforeach; ?>
</section>

<section class="adm-grid" aria-label="Charts">
    <article class="card-pf adm-panel col-4">
        <h2 class="adm-panel__title">Rating <em>breakdown</em></h2>
        <?php if ($ratingTotal > 0): ?>
            <div class="adm-chart dash-chart"><canvas data-chart="rating" role="img" aria-label="<?= e($ratingSummary) ?>"></canvas></div>
        <?php else: ?>
            <p class="adm-empty"><i class="bi bi-star" aria-hidden="true"></i> No approved reviews yet.</p>
        <?php endif; ?>
    </article>

    <article class="card-pf adm-panel col-4">
        <h2 class="adm-panel__title">Messages <em>per month</em></h2>
        <?php if ($monthsTotal > 0): ?>
            <div class="adm-chart dash-chart"><canvas data-chart="months" role="img" aria-label="<?= e($monthSummary) ?>"></canvas></div>
        <?php else: ?>
            <p class="adm-empty"><i class="bi bi-envelope" aria-hidden="true"></i> No messages in the last 6 months.</p>
        <?php endif; ?>
    </article>

    <article class="card-pf adm-panel col-4">
        <h2 class="adm-panel__title">Projects by <em>status</em></h2>
        <?php if ($projectTotal > 0): ?>
            <div class="adm-chart dash-chart"><canvas data-chart="projects" role="img" aria-label="<?= e($projectSummary) ?>"></canvas></div>
        <?php else: ?>
            <p class="adm-empty"><i class="bi bi-kanban" aria-hidden="true"></i> No projects yet.</p>
        <?php endif; ?>
    </article>
</section>

<section class="adm-grid" aria-label="Activity and notifications">
    <article class="card-pf adm-panel col-7">
        <div class="adm-panel__head">
            <h2 class="adm-panel__title">Recent <em>activity</em></h2>
            <?php $actUrl = AdminLayout::pageUrl('activity.php'); ?>
            <?php if ($actUrl !== null): ?><a class="dash-panel-link" href="<?= e($actUrl) ?>">View all <i class="bi bi-arrow-right" aria-hidden="true"></i></a><?php endif; ?>
        </div>
        <?php if ($data['activity']): ?>
            <div class="scroll-area scroll-area--short">
                <ul class="adm-feed">
                    <?php foreach ($data['activity'] as $item): ?>
                        <?php [$actLabel, $actIcon, $actTone] = Dashboard::describe((string) $item['action']); ?>
                        <li class="<?= $actTone === 'warn' ? 'is-warn' : '' ?>">
                            <span class="adm-feed__icon" aria-hidden="true"><i class="bi <?= e($actIcon) ?>"></i></span>
                            <div class="adm-feed__body">
                                <strong><?= e($actLabel) ?></strong>
                                <?php if (!empty($item['description']) && $item['description'] !== $actLabel): ?>
                                    <small><?= e((string) $item['description']) ?></small>
                                <?php endif; ?>
                            </div>
                            <time class="adm-feed__time"><?= e(Dashboard::ago((int) $item['age'])) ?></time>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php else: ?>
            <p class="adm-empty"><i class="bi bi-clock-history" aria-hidden="true"></i> No activity recorded yet.</p>
        <?php endif; ?>
    </article>

    <article class="card-pf adm-panel col-5" id="notifications">
        <div class="adm-panel__head">
            <h2 class="adm-panel__title">Latest <em>notifications</em></h2>
            <div class="dash-panel-tools">
                <?php if ($data['unread_notes'] > 0): ?>
                    <form method="post" action="<?= e(url('admin/index.php')) ?>">
                        <?= Session::csrfField() ?>
                        <input type="hidden" name="action" value="read_notifications">
                        <button type="submit" class="btn-pf btn-pf-outline btn-pf-sm">Mark all read</button>
                    </form>
                <?php endif; ?>
                <?php $noteListUrl = AdminLayout::pageUrl('notifications.php'); ?>
                <?php if ($noteListUrl !== null): ?><a class="dash-panel-link" href="<?= e($noteListUrl) ?>">View all <i class="bi bi-arrow-right" aria-hidden="true"></i></a><?php endif; ?>
            </div>
        </div>

        <?php if ($data['notifications']): ?>
            <div class="scroll-area scroll-area--short">
                <ul class="adm-feed">
                    <?php foreach ($data['notifications'] as $note): ?>
                        <?php $noteUrl = Dashboard::adminLink((string) $note['link_url']); ?>
                        <li class="<?= (int) $note['is_read'] === 0 ? 'is-unread' : '' ?>">
                            <span class="adm-feed__icon" aria-hidden="true"><i class="bi <?= e(Dashboard::noteIcon((string) $note['type'])) ?>"></i></span>
                            <div class="adm-feed__body">
                                <?php if ($noteUrl !== null): ?>
                                    <a href="<?= e($noteUrl) ?>"><strong><?= e((string) $note['title']) ?></strong></a>
                                <?php else: ?>
                                    <strong><?= e((string) $note['title']) ?></strong>
                                <?php endif; ?>
                                <?php if (!empty($note['body'])): ?><small><?= e((string) $note['body']) ?></small><?php endif; ?>
                            </div>
                            <time class="adm-feed__time"><?= e(Dashboard::ago((int) $note['age'])) ?></time>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php else: ?>
            <p class="adm-empty"><i class="bi bi-bell" aria-hidden="true"></i> No notifications yet.</p>
        <?php endif; ?>
    </article>
</section>

<section class="adm-grid" aria-label="Checklist and session">
    <article class="card-pf adm-panel col-7">
        <div class="adm-panel__head">
            <h2 class="adm-panel__title">Site <em>checklist</em></h2>
            <?php if ($checkTotal > 0): ?><span class="chip"><?= e($checkDone) ?> of <?= e($checkTotal) ?> done</span><?php endif; ?>
        </div>
        <?php if ($data['checklist']): ?>
            <div class="dash-progress" role="img" aria-label="<?= e($checkPct) ?> percent complete"><span style="width:<?= e($checkPct) ?>%"></span></div>
            <div class="scroll-area scroll-area--short">
                <ul class="adm-check">
                    <?php foreach ($data['checklist'] as $item): ?>
                        <?php $itemUrl = $item['page'] !== null ? AdminLayout::pageUrl((string) $item['page']) : null; ?>
                        <li class="<?= $item['done'] ? 'is-done' : '' ?>">
                            <i class="bi <?= $item['done'] ? 'bi-check-circle-fill' : 'bi-circle' ?>" aria-hidden="true"></i>
                            <span>
                                <?php if ($itemUrl !== null && !$item['done']): ?>
                                    <a href="<?= e($itemUrl) ?>"><?= e((string) $item['text']) ?></a>
                                <?php else: ?>
                                    <?= e((string) $item['text']) ?>
                                <?php endif; ?>
                            </span>
                            <span class="visually-hidden"><?= $item['done'] ? '(done)' : '(to do)' ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php else: ?>
            <p class="adm-empty">The checklist could not be loaded.</p>
        <?php endif; ?>
    </article>

    <article class="card-pf adm-panel col-5">
        <h2 class="adm-panel__title">Your <em>session</em></h2>
        <ul class="admin-list">
            <li><span>Signed in at</span><strong><?= $loginAt > 0 ? e(date('M j, Y g:i A', $loginAt)) : '—' ?></strong></li>
            <li><span>Auto sign-out after</span><strong><?= e($idleMin) ?> minutes idle</strong></li>
            <li><span>Connection</span><strong><?= $isHttps ? 'HTTPS (secure cookie)' : 'HTTP (local development)' ?></strong></li>
            <li><span>Email delivery</span><strong><?= Mailer::isConfigured() ? 'Configured' : 'Not configured yet' ?></strong></li>
        </ul>
        <p class="mb-0"><a class="btn-pf btn-pf-outline btn-pf-sm" href="<?= e(url('admin/change-password.php')) ?>"><i class="bi bi-key" aria-hidden="true"></i> Change password</a></p>
    </article>
</section>

<script type="application/json" id="dashData"><?= json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>

<?php
AdminLayout::end(['js/admin-dashboard.js'], ['https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js']);