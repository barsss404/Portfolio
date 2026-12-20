<?php
// includes/PasswordReset.php

declare(strict_types=1);

/**
 * Password-reset tokens. Only the SHA-256 hash of a token is stored (password_resets table).
 * A token is valid for 30 minutes and can be used once.
 */
final class PasswordReset
{
    private const TTL_MINUTES = 30;

    private function __construct() {}

    public static function ttlMinutes(): int
    {
        return self::TTL_MINUTES;
    }

    private static function validFormat(string $token): bool
    {
        return preg_match('/^[a-f0-9]{64}$/', $token) === 1;
    }

    /**
     * Creates a fresh token for the admin matching $login (username or email).
     * Older unused tokens are deleted. Returns null when no such account exists.
     * @return array{admin:array<string,mixed>,token:string}|null
     */
    public static function issue(string $login, string $ip): ?array
    {
        $admin = Database::fetchOne(
            'SELECT id, username, email, display_name FROM admins WHERE username = ? OR email = ? LIMIT 1',
            [$login, $login]
        );
        if ($admin === null) {
            return null;
        }

        $token = bin2hex(random_bytes(32));

        Database::transaction(static function () use ($admin, $token, $ip): void {
            Database::execute('DELETE FROM password_resets WHERE admin_id = ? AND used_at IS NULL', [(int) $admin['id']]);
            Database::execute(
                'INSERT INTO password_resets (admin_id, token_hash, expires_at, requested_ip)
                 VALUES (?, ?, NOW() + INTERVAL ' . self::TTL_MINUTES . ' MINUTE, ?)',
                [(int) $admin['id'], hash('sha256', $token), $ip]
            );
        });

        return ['admin' => $admin, 'token' => $token];
    }

    /**
     * A token that exists, is unused and has not expired. Opening a link never uses it up.
     * @return array<string,mixed>|null id, admin_id, username, email
     */
    public static function find(string $token): ?array
    {
        if (!self::validFormat($token)) {
            return null;
        }

        try {
            return Database::fetchOne(
                'SELECT r.id, r.admin_id, a.username, a.email
                   FROM password_resets r
                   JOIN admins a ON a.id = r.admin_id
                  WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > NOW()
                  LIMIT 1',
                [hash('sha256', $token)]
            );
        } catch (Throwable $e) {
            error_log('PasswordReset::find: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Uses the token and sets the new password in ONE transaction.
     * Signs out every device, deletes all other reset tokens and clears failed-login locks.
     * Returns the admin id, or null if the token is no longer valid.
     */
    public static function complete(string $token, string $newPassword): ?int
    {
        if (!self::validFormat($token)) {
            return null;
        }
        $hash = hash('sha256', $token);

        $adminId = Database::transaction(static function () use ($hash, $newPassword): ?int {
            // Atomic "use once": only one request can flip used_at
            $claimed = Database::execute(
                'UPDATE password_resets SET used_at = NOW()
                  WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()',
                [$hash]
            );
            if ($claimed !== 1) {
                return null;
            }

            $id = (int) Database::fetchValue('SELECT admin_id FROM password_resets WHERE token_hash = ?', [$hash]);
            if ($id < 1) {
                return null;
            }

            Database::execute(
                'UPDATE admins SET password_hash = ?, password_changed_at = NOW(), session_version = session_version + 1 WHERE id = ?',
                [password_hash($newPassword, PASSWORD_DEFAULT), $id]
            );
            Database::execute('DELETE FROM password_resets WHERE admin_id = ?', [$id]);
            Database::execute('DELETE FROM login_attempts WHERE was_successful = 0');

            return $id;
        });

        return $adminId === null ? null : (int) $adminId;
    }

    /** Emails the reset link. Never throws. In debug mode without email set up, the link goes to the PHP error log. */
    public static function sendEmail(array $admin, string $token, string $ip): void
    {
        try {
            $link = url('admin/reset-password.php') . '?token=' . $token;

            if (!Mailer::isConfigured()) {
                if (is_debug()) {
                    error_log('Password reset link (debug, email not configured): ' . $link);
                }
                return;
            }

            $minutes = self::TTL_MINUTES;
            $inner = '<p style="margin:0 0 14px;font-size:15px;line-height:1.6">Someone asked to reset the password of your portfolio admin account. '
                . 'Press the button to choose a new one. The link works for ' . $minutes . ' minutes and can be used once.</p>'
                . Mailer::table(['Requested from' => $ip, 'Time' => date('Y-m-d H:i:s')])
                . '<p style="margin:18px 0 0;font-size:13px;color:#6b7090;line-height:1.6">If this was not you, ignore this email. Your password stays the same.</p>';

            Mailer::send(
                (string) $admin['email'],
                'Reset your admin password',
                Mailer::layout('Reset your password', $inner, $link, 'Choose a new password'),
                "Someone asked to reset your portfolio admin password.\n\nOpen this link within {$minutes} minutes (single use):\n{$link}\n\nIf this was not you, ignore this email.",
                ['type' => 'password_reset', 'related_type' => 'admin', 'related_id' => (int) $admin['id']]
            );
        } catch (Throwable $e) {
            error_log('PasswordReset::sendEmail: ' . $e->getMessage());
        }
    }

    /**
     * Sends the browser a redirect right away and closes the connection, so the slow work
     * that follows (creating a token, sending mail) cannot be timed by the visitor.
     * The script keeps running afterwards; the caller must finish with exit.
     */
    public static function respondAndContinue(string $path): void
    {
        ignore_user_abort(true);
        @set_time_limit(60);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();   // do not hold the session lock while the work runs
        }

        header('Location: ' . url($path), true, 303);
        header('Content-Length: 0');
        header('Connection: close');

        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        flush();

        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
    }
}