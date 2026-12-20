<?php
// includes/Auth.php

declare(strict_types=1);

/**
 * Admin authentication.
 *   Every admin page starts with:   $admin = Auth::require();
 */
final class Auth
{
    private const WINDOW_SECONDS    = 900;   // 15 minutes
    private const MAX_FAILS_IP      = 8;
    private const MAX_FAILS_ACCOUNT = 20;

    private static bool $loaded = false;

    /** @var array<string,mixed>|null */
    private static ?array $admin = null;

    private function __construct() {}

    /** Starts the session and sends the admin security headers. Safe to call many times. */
    public static function boot(): void
    {
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('X-Robots-Tag: noindex, nofollow, noarchive');
            header('X-Frame-Options: DENY');
            header('Referrer-Policy: same-origin');
        }
        Session::start();
    }

    /** @return array<string,mixed>|null the signed-in admin, or null */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$admin;
        }
        self::$loaded = true;
        self::boot();

        $id = Session::get('admin_id');
        if (!is_int($id) || $id < 1) {
            return null;
        }

        try {
            $row = Database::fetchOne(
                'SELECT id, username, email, display_name, session_version, last_login_at, last_login_ip
                   FROM admins WHERE id = ?',
                [$id]
            );
        } catch (Throwable $e) {
            error_log('Auth::user: ' . $e->getMessage());
            return null;
        }

        // Account gone, or the password was changed elsewhere: this session is no longer valid
        if ($row === null || (int) $row['session_version'] !== (int) Session::get('admin_version', 0)) {
            Session::forget('admin_id');
            Session::forget('admin_version');
            return null;
        }

        return self::$admin = $row;
    }

    /** Guard for admin pages. Sends visitors to the login page (or a JSON 401). */
    public static function require(bool $json = false): array
    {
        $admin = self::user();
        if ($admin !== null) {
            return $admin;
        }

        if ($json) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Please sign in again.']);
            exit;
        }

        if (Session::wasExpired()) {
            Session::flash('notice', 'Your session expired. Please sign in again.');
        }

        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
        $query  = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && (string) ($_SERVER['QUERY_STRING'] ?? '') !== '')
            ? '?' . $_SERVER['QUERY_STRING']
            : '';

        $target = 'admin/login.php';
        if ($script !== 'login.php' && $script !== 'logout.php') {
            $target .= '?next=' . rawurlencode($script . $query);
        }
        self::redirect($target);
    }

    public static function redirect(string $path): never
    {
        header('Location: ' . url($path));
        exit;
    }

    /** Only plain admin page names (with an optional short query) are allowed as redirect targets. */
    public static function safeNext(string $next): string
    {
        return preg_match('/^[a-z0-9-]{1,40}\.php(\?[A-Za-z0-9=&_%.-]{0,120})?$/', $next) === 1 ? $next : 'index.php';
    }

    /**
     * @return array{ok:bool,error:string,wait:int}
     */
    public static function attempt(string $login, string $password): array
    {
        self::boot();

        $login    = mb_strtolower(trim($login));
        $ip       = FormApi::ip();
        $loginKey = hash('sha256', $login);   // typed usernames are never stored

        try {
            $wait = self::lockedFor($ip, $loginKey);
            if ($wait > 0) {
                return [
                    'ok'    => false,
                    'error' => 'Too many failed attempts. Please try again in ' . (int) ceil($wait / 60) . ' minute(s).',
                    'wait'  => $wait,
                ];
            }

            $row = Database::fetchOne(
                'SELECT id, password_hash, session_version, last_login_ip
                   FROM admins WHERE username = ? OR email = ? LIMIT 1',
                [$login, $login]
            );
        } catch (Throwable $e) {
            error_log('Auth::attempt: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Sign-in is temporarily unavailable.', 'wait' => 0];
        }

        $valid = false;
        if ($row !== null) {
            $valid = password_verify($password, (string) $row['password_hash']);
        } else {
            password_hash($password, PASSWORD_DEFAULT);   // spend the same time so timing doesn't reveal if the account exists
        }

        if (!$valid || $row === null) {
            self::record($ip, $loginKey, false);
            Activity::log('login_failed', null, null, 'Failed sign-in attempt');
            return ['ok' => false, 'error' => 'Invalid username or password.', 'wait' => 0];
        }

        // ---------- Success ----------
        $adminId = (int) $row['id'];
        $prevIp  = (string) ($row['last_login_ip'] ?? '');

        if (password_needs_rehash((string) $row['password_hash'], PASSWORD_DEFAULT)) {
            Database::execute('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $adminId]);
        }

        Database::execute('DELETE FROM login_attempts WHERE was_successful = 0 AND (ip_address = ? OR username = ?)', [$ip, $loginKey]);
        self::record($ip, $loginKey, true);
        Database::execute('UPDATE admins SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?', [$ip, $adminId]);

        Session::regenerate();
        Session::set('admin_id', $adminId);
        Session::set('admin_version', (int) $row['session_version']);
        Session::set('login_at', time());
        Session::forget('_csrf');   // fresh CSRF token for the signed-in session

        self::$loaded = false;
        self::$admin  = null;

        Activity::log('login', 'admin', $adminId, 'Signed in', $adminId);

        if ($prevIp !== '' && $prevIp !== $ip) {
            Notifier::notify(
                'security',
                'New sign-in to your admin',
                'Your admin account was signed in from a different IP address than last time.',
                'admin/index.php',
                ['IP address' => $ip, 'Previous IP' => $prevIp, 'Time' => date('Y-m-d H:i:s')]
            );
        }

        return ['ok' => true, 'error' => '', 'wait' => 0];
    }

    public static function logout(): void
    {
        Activity::log('logout', 'admin', null, 'Signed out');
        Session::destroy();
        self::$loaded = false;
        self::$admin  = null;
    }

    /** Seconds the visitor must still wait (0 = allowed). */
    private static function lockedFor(string $ip, string $loginKey): int
    {
        $wait = 0;

        $checks = [
            ['ip_address', $ip, self::MAX_FAILS_IP],
            ['username', $loginKey, self::MAX_FAILS_ACCOUNT],
        ];

        foreach ($checks as [$column, $value, $max]) {
            // $column comes from the fixed list above, never from user input
            $row = Database::fetchOne(
                "SELECT COUNT(*) AS n, TIMESTAMPDIFF(SECOND, MIN(attempted_at), NOW()) AS age
                   FROM login_attempts
                  WHERE $column = ? AND was_successful = 0
                    AND attempted_at > (NOW() - INTERVAL " . self::WINDOW_SECONDS . ' SECOND)',
                [$value]
            );
            if ((int) ($row['n'] ?? 0) >= $max) {
                $wait = max($wait, max(1, self::WINDOW_SECONDS - (int) ($row['age'] ?? 0)));
            }
        }

        return $wait;
    }

    private static function record(string $ip, string $loginKey, bool $success): void
    {
        try {
            Database::execute(
                'INSERT INTO login_attempts (ip_address, username, was_successful) VALUES (?, ?, ?)',
                [$ip, $loginKey, $success ? 1 : 0]
            );
            if (random_int(1, 50) === 1) {
                Database::execute('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 30 DAY)');
            }
        } catch (Throwable $e) {
            error_log('login_attempts: ' . $e->getMessage());
        }
    }
}