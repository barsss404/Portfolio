<?php
// admin/forgot-password.php

declare(strict_types=1);

/**
 * "Forgot password?" page. The answer is the same whether or not the account exists.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

Auth::boot();

if (Auth::user() !== null) {
    Auth::redirect('admin/change-password.php');
}

$sent  = (($_GET['sent'] ?? '') === '1');
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $login = mb_strtolower(mb_substr(trim((string) ($_POST['login'] ?? '')), 0, 190));

    if (!Session::verifyCsrf(Session::requestCsrf())) {
        $error = 'Your page expired. Please try again.';
    } elseif ($login === '') {
        $error = 'Please enter your username or email.';
    } else {
        $ip = FormApi::ip();

        // Redirect immediately; everything below runs after the browser has its answer
        PasswordReset::respondAndContinue('admin/forgot-password.php?sent=1');

        try {
            if (RateLimiter::allow('reset_ip', $ip, 5, 3600) && RateLimiter::allow('reset_login', $login, 3, 3600)) {
                $issued = PasswordReset::issue($login, $ip);
                if ($issued !== null) {
                    PasswordReset::sendEmail($issued['admin'], $issued['token'], $ip);
                    Activity::log('password_reset_requested', 'admin', (int) $issued['admin']['id'], 'Password reset link requested', (int) $issued['admin']['id']);
                }
            }
        } catch (Throwable $e) {
            error_log('forgot-password: ' . $e->getMessage());
        }
        exit;
    }
}

AuthPage::begin('Forgot password', 'Account recovery', 'Forgot <em>password</em>');

if ($sent) {
    AuthPage::alert('info', 'If that matches the admin account, a reset link is on its way to the email address on file. It works for ' . PasswordReset::ttlMinutes() . ' minutes and only once. Please check your spam folder too.');
    echo '<p class="text-muted-pf">You can close this page.</p>';
} else {
    AuthPage::alert('error', $error);
    ?>
        <p class="text-muted-pf">Enter your admin username or email. If it matches, a link to choose a new password is sent to the email address on file.</p>
        <form method="post" action="<?= e(url('admin/forgot-password.php')) ?>" class="form">
            <?= Session::csrfField() ?>
            <div class="form-field">
                <label class="field-label" for="login">Username or email</label>
                <input class="input-pf" type="text" id="login" name="login" required maxlength="190"
                       autocomplete="username" autocapitalize="none" spellcheck="false" autofocus>
            </div>
            <button type="submit" class="btn-pf btn-pf-primary login__submit">Send reset link <i class="bi bi-send" aria-hidden="true"></i></button>
        </form>
    <?php
}

AuthPage::end('Back to sign in', url('admin/login.php'));