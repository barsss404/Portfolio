<?php
// cli/create-admin.php

declare(strict_types=1);

/**
 * Command-line tool. Run it from the project folder:
 *   D:\xampp\php\php.exe cli\create-admin.php                  create YOUR admin account (only works while none exists)
 *   D:\xampp\php\php.exe cli\create-admin.php --reset-password reset the password, sign out all devices, unlock logins
 * NOTE: what you type is visible in this window. Run "cls" afterwards.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command line only.');
}

require dirname(__DIR__) . '/includes/bootstrap.php';

function ask(string $label, string $default = ''): string
{
    echo $label . ($default !== '' ? " [$default]" : '') . ': ';
    $line = fgets(STDIN);
    if ($line === false) {
        exit(1);
    }
    $line = trim($line);
    return $line === '' ? $default : $line;
}

function fail(string $message): never
{
    fwrite(STDERR, "\nERROR: $message\n");
    exit(1);
}

/** @return string|null a problem description, or null if the password is acceptable */
function passwordProblem(string $password, string $username): ?string
{
    if (strlen($password) < 12) {
        return 'Use at least 12 characters.';
    }
    if ($username !== '' && stripos($password, $username) !== false) {
        return 'The password must not contain your username.';
    }

    $classes = (preg_match('/[a-z]/', $password) ? 1 : 0)
        + (preg_match('/[A-Z]/', $password) ? 1 : 0)
        + (preg_match('/\d/', $password) ? 1 : 0)
        + (preg_match('/[^a-zA-Z\d]/', $password) ? 1 : 0);
    if ($classes < 3) {
        return 'Mix at least three of: lowercase, UPPERCASE, numbers, symbols.';
    }

    $common = ['password1234', 'password12345', '123456789012', 'qwerty123456', 'administrator', 'welcome12345'];
    if (in_array(strtolower($password), $common, true)) {
        return 'That password is too common.';
    }
    return null;
}

function askPassword(string $username): string
{
    echo "\n(Your typing is visible. Run \"cls\" when finished.)\n";
    while (true) {
        $first = ask('New password');
        $problem = passwordProblem($first, $username);
        if ($problem !== null) {
            echo "  -> $problem\n";
            continue;
        }
        $second = ask('Repeat password');
        if ($first !== $second) {
            echo "  -> The two passwords do not match.\n";
            continue;
        }
        return $first;
    }
}

$reset = in_array('--reset-password', $argv ?? [], true);

if (in_array('--help', $argv ?? [], true) || in_array('-h', $argv ?? [], true)) {
    echo "Usage:\n  php cli/create-admin.php                   create your admin account\n  php cli/create-admin.php --reset-password  reset the password and unlock logins\n";
    exit(0);
}

try {
    $existing = (int) Database::fetchValue('SELECT COUNT(*) FROM admins');
} catch (Throwable $e) {
    fail('Cannot read the database: ' . $e->getMessage());
}

/* ===================== RESET ===================== */
if ($reset) {
    if ($existing === 0) {
        fail('There is no admin account yet. Run this script without --reset-password first.');
    }

    $login = mb_strtolower(ask('Username or email of the admin'));
    $admin = Database::fetchOne('SELECT id, username FROM admins WHERE username = ? OR email = ? LIMIT 1', [$login, $login]);
    if ($admin === null) {
        fail('No admin found with that username or email.');
    }

    $password = askPassword((string) $admin['username']);

    Database::transaction(static function () use ($admin, $password): void {
        Database::execute(
            'UPDATE admins SET password_hash = ?, password_changed_at = NOW(), session_version = session_version + 1 WHERE id = ?',
            [password_hash($password, PASSWORD_DEFAULT), (int) $admin['id']]
        );
        Database::execute('DELETE FROM password_resets WHERE admin_id = ?', [(int) $admin['id']]);
        Database::execute('DELETE FROM login_attempts WHERE was_successful = 0');
    });

    Activity::log('password_reset_cli', 'admin', (int) $admin['id'], 'Password reset from the command line', (int) $admin['id']);

    echo "\nDone. The password was changed, all devices were signed out and failed-login locks were cleared.\n";
    exit(0);
}

/* ===================== CREATE ===================== */
if ($existing > 0) {
    fail('An admin account already exists. This portfolio has exactly one admin. To change the password run: php cli/create-admin.php --reset-password');
}

echo "Create the admin account for " . Site::setting('full_name', 'this portfolio') . "\n\n";

$username = mb_strtolower(ask('Username (3-40 letters, numbers, . _ -)'));
if (preg_match('/^[a-z0-9._-]{3,40}$/', $username) !== 1) {
    fail('The username may use only letters, numbers, dots, underscores and hyphens (3 to 40 characters).');
}

$email = mb_strtolower(ask('Email address', (string) Env::get('ADMIN_NOTIFY_EMAIL', '')));
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fail('That email address is not valid.');
}

$displayName = ask('Display name', Site::setting('full_name', ''));
if ($displayName === '' || mb_strlen($displayName) > 120) {
    fail('The display name is required (up to 120 characters).');
}

$password = askPassword($username);

try {
    $id = Database::transaction(static function () use ($username, $email, $displayName, $password): int {
        $newId = Database::insert(
            'INSERT INTO admins (username, email, display_name, password_hash, password_changed_at) VALUES (?, ?, ?, ?, NOW())',
            [$username, $email, $displayName, password_hash($password, PASSWORD_DEFAULT)]
        );
        foreach (['message', 'review', 'security'] as $eventType) {
            Database::execute(
                'INSERT INTO notification_preferences (admin_id, event_type, email_enabled, push_enabled) VALUES (?, ?, 1, 1)',
                [$newId, $eventType]
            );
        }
        return $newId;
    });
} catch (Throwable $e) {
    fail('Could not create the account: ' . $e->getMessage());
}

Activity::log('admin_created', 'admin', $id, 'Admin account created from the command line', $id);

echo "\nDone! Admin account created.\nSign in at: " . url('admin/login.php') . "\n";