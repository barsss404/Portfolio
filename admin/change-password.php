<?php
// admin/change-password.php

declare(strict_types=1);

/**
 * Change the password while signed in. Needs the current password.
 * Other devices are signed out; this session stays signed in.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin = Auth::require();

$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $current = substr((string) ($_POST['current_password'] ?? ''), 0, 1000);
    $new     = substr((string) ($_POST['new_password'] ?? ''), 0, 200);
    $confirm = substr((string) ($_POST['confirm_password'] ?? ''), 0, 200);

    if (!Session::verifyCsrf(Session::requestCsrf())) {
        $error = 'Your page expired. Please try again.';
    } elseif (!RateLimiter::allow('chgpw_admin', (string) $admin['id'], 5, 900)) {
        $error = 'Too many attempts. Please wait a few minutes and try again.';
    } else {
        $hash      = (string) Database::fetchValue('SELECT password_hash FROM admins WHERE id = ?', [(int) $admin['id']]);
        $emailName = (string) strstr((string) $admin['email'], '@', true);
        $problem   = PasswordPolicy::problem($new, (string) $admin['username'], $emailName);

        if (!password_verify($current, $hash)) {
            $error = 'Your current password is not correct.';
            Activity::log('password_change_failed', 'admin', (int) $admin['id'], 'Wrong current password entered');
        } elseif ($problem !== null) {
            $error = $problem;
        } elseif (!hash_equals($new, $confirm)) {
            $error = 'The two new passwords do not match.';
        } elseif (hash_equals($current, $new)) {
            $error = 'The new password must be different from the current one.';
        } else {
            $adminId = (int) $admin['id'];

            Database::transaction(static function () use ($adminId, $new): void {
                Database::execute(
                    'UPDATE admins SET password_hash = ?, password_changed_at = NOW(), session_version = session_version + 1 WHERE id = ?',
                    [password_hash($new, PASSWORD_DEFAULT), $adminId]
                );
                Database::execute('DELETE FROM password_resets WHERE admin_id = ?', [$adminId]);
            });

            // Keep THIS session signed in; every other device is now signed out
            $version = (int) Database::fetchValue('SELECT session_version FROM admins WHERE id = ?', [$adminId]);
            Session::regenerate();
            Session::set('admin_version', $version);

            Activity::log('password_change', 'admin', $adminId, 'Password changed while signed in');
            Notifier::notify(
                'security',
                'Your admin password was changed',
                'The admin password was changed from inside the dashboard. All other devices were signed out.',
                'admin/index.php',
                ['IP address' => FormApi::ip(), 'Time' => date('Y-m-d H:i:s')]
            );

            Session::flash('notice', 'Password changed. All other devices were signed out.');
            Auth::redirect('admin/change-password.php');
        }
    }
}

AdminLayout::begin($admin, 'Security', 'change-password.php');
AdminLayout::heading('Security', 'Change <em>password</em>');
?>

<div class="card-pf admin-narrow">
    <?php if ($error !== ''): ?><p class="alert-pf alert-pf--error" role="alert"><?= e($error) ?></p><?php endif; ?>

    <ul class="pw-rules">
        <li>At least <?= e(PasswordPolicy::MIN_LENGTH) ?> characters (up to <?= e(PasswordPolicy::MAX_BYTES) ?>)</li>
        <li>A mix of at least three: lowercase, UPPERCASE, numbers, symbols</li>
        <li>Must not contain your username or email name</li>
    </ul>

    <form method="post" action="<?= e(url('admin/change-password.php')) ?>" class="form">
        <?= Session::csrfField() ?>
        <div class="form-field">
            <label class="field-label" for="current_password">Current password</label>
            <input class="input-pf" type="password" id="current_password" name="current_password" required maxlength="1000" autocomplete="current-password">
        </div>
        <div class="form-field">
            <label class="field-label" for="new_password">New password</label>
            <input class="input-pf" type="password" id="new_password" name="new_password" required
                   minlength="<?= e(PasswordPolicy::MIN_LENGTH) ?>" maxlength="<?= e(PasswordPolicy::MAX_BYTES) ?>" autocomplete="new-password">
        </div>
        <div class="form-field">
            <label class="field-label" for="confirm_password">Repeat new password</label>
            <input class="input-pf" type="password" id="confirm_password" name="confirm_password" required
                   minlength="<?= e(PasswordPolicy::MIN_LENGTH) ?>" maxlength="<?= e(PasswordPolicy::MAX_BYTES) ?>" autocomplete="new-password">
        </div>
        <div>
            <button type="submit" class="btn-pf btn-pf-primary">Change password <i class="bi bi-check2" aria-hidden="true"></i></button>
        </div>
    </form>
</div>

<?php
AdminLayout::end();