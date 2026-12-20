<?php
// admin/login.php

declare(strict_types=1);

/**
 * Admin sign-in page. There is no registration: the account is created with cli/create-admin.php.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

Auth::boot();

if (Auth::user() !== null) {
    Auth::redirect('admin/index.php');
}

$error  = '';
$notice = Session::pullFlash('notice');
$login  = '';
$next   = Auth::safeNext((string) ($_POST['next'] ?? $_GET['next'] ?? ''));

if (($_GET['msg'] ?? '') === 'out') {
    $notice = 'You have been signed out.';
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $login    = mb_substr(trim((string) ($_POST['login'] ?? '')), 0, 190);
    $password = substr((string) ($_POST['password'] ?? ''), 0, 1000);

    if (!Session::verifyCsrf(Session::requestCsrf())) {
        $error = 'Your page expired. Please try again.';
    } elseif ($login === '' || $password === '') {
        $error = 'Please enter your username and password.';
    } else {
        $result = Auth::attempt($login, $password);
        if ($result['ok']) {
            Auth::redirect('admin/' . $next);
        }
        $error = $result['error'];
        usleep(random_int(250000, 500000));   // small delay slows down guessing
    }
}

AuthPage::begin('Admin sign in', 'Private area', 'Admin <em>sign in</em>');
AuthPage::alert('info', $notice);
AuthPage::alert('error', $error);
?>
            <form method="post" action="<?= e(url('admin/login.php')) ?>" class="auth-form" autocomplete="on">
                <?= Session::csrfField() ?>
                <input type="hidden" name="next" value="<?= e($next) ?>">

                <div class="auth-field">
                    <label class="field-label" for="login">Username or email</label>
                    <div class="auth-input">
                        <i class="bi bi-person" aria-hidden="true"></i>
                        <input class="input-pf" type="text" id="login" name="login" value="<?= e($login) ?>"
                               required maxlength="190" autocomplete="username" autocapitalize="none" spellcheck="false" autofocus>
                    </div>
                </div>

                <div class="auth-field">
                    <label class="field-label" for="password">Password</label>
                    <div class="auth-input">
                        <i class="bi bi-lock" aria-hidden="true"></i>
                        <input class="input-pf" type="password" id="password" name="password"
                               required maxlength="1000" autocomplete="current-password">
                        <button type="button" class="auth-eye" data-toggle-password aria-label="Show password"><i class="bi bi-eye" aria-hidden="true"></i></button>
                    </div>
                </div>

                <p class="login__forgot"><a href="<?= e(url('admin/forgot-password.php')) ?>">Forgot password?</a></p>

                <button type="submit" class="btn-pf btn-pf-primary login__submit"><span data-label>Sign in</span> <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
            </form>
<?php
AuthPage::end('Back to the website', url('/'));