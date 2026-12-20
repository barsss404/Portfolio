<?php
// admin/logout.php

declare(strict_types=1);

/**
 * Signs out. Only a POST with a valid CSRF token works, so another site
 * can't log you out by embedding this URL in an image.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

Auth::boot();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !Session::verifyCsrf(Session::requestCsrf())) {
    Auth::redirect(Auth::user() !== null ? 'admin/index.php' : 'admin/login.php');
}

Auth::logout();
Auth::redirect('admin/login.php?msg=out');