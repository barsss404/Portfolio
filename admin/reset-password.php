<?php
// admin/reset-password.php

declare(strict_types=1);

/**
 * Choose a new password using the emailed link.
 * The link's token is moved into the session and removed from the address bar.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

Auth::boot();
header('Referrer-Policy: no-referrer');

if (Auth::user() !== null) {
    Auth::redirect('admin/change-password.php');
}

// ---------- Arriving from the email: check the token, then hide it ----------
$urlToken = (string) ($_GET['token'] ?? '');
if ($urlToken !== '') {
    if (PasswordReset::find($urlToken) !== null) {
        Session::set('reset_token', $urlToken);
    } else {
        Session::forget('reset_token');
        Session::flash('notice', 'This reset link is invalid or has expired. Please request a new one.');
    }
    Auth::redirect('admin/reset-password.php');
}

$token  = (string) Session::get('reset_token', '');
$reset  = $token !== '' ? PasswordReset::find($token) : null;
$notice = Session::pullFlash('notice');
$error  = '';

// ---------- Invalid / expired ----------
if ($reset === null) {
    Session::forget('reset_token');
    AuthPage::begin('Reset password', 'Account recovery', 'Link not <em>valid</em>');
    AuthPage::alert('error', $notice !== '' ? $notice : 'This reset link is invalid or has expired. Please request a new one.');
    echo '<a class="btn-pf btn-pf-primary login__submit" href="' . e(url('admin/forgot-password.php')) . '">Request a new link</a>';
    AuthPage::end('Back to sign in', url('admin/login.php'));
    exit;
}

// ---------- Submit the new password ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $new     = substr((string) ($_POST['new_password'] ?? ''), 0, 200);
    $confirm = substr((string) ($_POST['confirm_password'] ?? ''), 0, 200);

    if (!Session::verifyCsrf(Session::requestCsrf())) {
        $error = 'Your page expired. Please try again.';
    } else {
        $emailName = (string) strstr((string) $reset['email'], '@', true);
        $problem   = PasswordPolicy::problem($new, (string) $reset['username'], $emailName);

        if ($problem !== null) {
            $error = $problem;
        } elseif (!hash_equals($new, $confirm)) {
            $error = 'The two passwords do not match.';
        } else {
            $adminId = PasswordReset::complete($token, $new);

            if ($adminId === null) {
                Session::forget('reset_token');
                Session::flash('notice', 'This reset link was already used or has expired. Please request a new one.');
                Auth::redirect('admin/reset-password.php');
            }

            Session::forget('reset_token');
            Activity::log('password_reset', 'admin', $adminId, 'Password changed with an email reset link', $adminId);
            Notifier::notify(
                'security',
                'Your admin password was changed',
                'The admin password was changed with an email reset link. All devices were signed out.',
                'admin/index.php',
                ['IP address' => FormApi::ip(), 'Time' => date('Y-m-d H:i:s')]
            );

            Session::regenerate();
            Session::flash('notice', 'Your password was changed. Please sign in with the new password.');
            Auth::redirect('admin/login.php');
        }
    }
}

AuthPage::begin('Choose a new password', 'Account recovery', 'New <em>password</em>');
AuthPage::alert('error', $error);
?>
        <ul class="pw-rules">
            <li>At least <?= e(PasswordPolicy::MIN_LENGTH) ?> characters (up to <?= e(PasswordPolicy::MAX_BYTES) ?>)</li>
            <li>A mix of at least three: lowercase, UPPERCASE, numbers, symbols</li>
            <li>Must not contain your username or email name</li>
        </ul>
        <form method="post" action="<?= e(url('admin/reset-password.php')) ?>" class="form">
            <?= Session::csrfField() ?>
            <div class="form-field">
                <label class="field-label" for="new_password">New password</label>
                <input class="input-pf" type="password" id="new_password" name="new_password" required
                       minlength="<?= e(PasswordPolicy::MIN_LENGTH) ?>" maxlength="<?= e(PasswordPolicy::MAX_BYTES) ?>" autocomplete="new-password" autofocus>
            </div>
            <div class="form-field">
                <label class="field-label" for="confirm_password">Repeat new password</label>
                <input class="input-pf" type="password" id="confirm_password" name="confirm_password" required
                       minlength="<?= e(PasswordPolicy::MIN_LENGTH) ?>" maxlength="<?= e(PasswordPolicy::MAX_BYTES) ?>" autocomplete="new-password">
            </div>
            <button type="submit" class="btn-pf btn-pf-primary login__submit">Change password <i class="bi bi-check2" aria-hidden="true"></i></button>
        </form>
<?php
AuthPage::end('Back to sign in', url('admin/login.php'));