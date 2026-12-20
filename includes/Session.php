<?php
// includes/Session.php

declare(strict_types=1);

/**
 * Secure session handling for the admin area (and CSRF tokens).
 * Sessions are started ONLY on admin pages, never on the public site.
 */
final class Session
{
    private static bool $expired = false;

    private function __construct() {}

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';

        // Cookie only travels to this app's folder (e.g. /portfolio/), not to other projects on localhost
        $path = '/' . trim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');
        $path = $path === '/' ? '/' : $path . '/';

        $idle     = (int) config('app.session.idle_timeout', 1800);
        $absolute = (int) config('app.session.absolute_timeout', 28800);

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', (string) max($idle, $absolute));
        session_cache_limiter('');   // our own no-store headers are sent by Auth::boot()

        session_name((string) config('app.session.name', 'portfolio_session'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => $path,
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
        session_start();

        $now = time();
        if (!isset($_SESSION['_created'], $_SESSION['_last'])) {
            $_SESSION['_created'] = $now;
            $_SESSION['_last']    = $now;
            return;
        }

        $tooIdle = ($now - (int) $_SESSION['_last']) > $idle;
        $tooOld  = ($now - (int) $_SESSION['_created']) > $absolute;

        if ($tooIdle || $tooOld) {
            self::$expired = isset($_SESSION['admin_id']);
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['_created'] = $now;
            $_SESSION['_last']    = $now;
            return;
        }

        $_SESSION['_last'] = $now;
    }

    /** True if THIS request found a signed-in session that had just timed out. */
    public static function wasExpired(): bool
    {
        return self::$expired;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::start();
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        self::start();
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        self::start();
        unset($_SESSION[$key]);
    }

    /** New session ID (call after login so a pre-login ID can't be reused). */
    public static function regenerate(): void
    {
        self::start();
        session_regenerate_id(true);
    }

    public static function destroy(): void
    {
        self::start();
        $_SESSION = [];

        if ((bool) ini_get('session.use_cookies') && !headers_sent()) {
            $p = session_get_cookie_params();
            setcookie((string) session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $p['path'],
                'domain'   => $p['domain'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => 'Lax'
            ]);
        }
        session_destroy();
    }

    /* ---------- One-time messages ---------- */

    public static function flash(string $key, string $message): void
    {
        self::start();
        $_SESSION['_flash'][$key] = $message;
    }

    public static function pullFlash(string $key): string
    {
        self::start();
        $message = (string) ($_SESSION['_flash'][$key] ?? '');
        unset($_SESSION['_flash'][$key]);
        return $message;
    }

    /* ---------- CSRF ---------- */

    public static function csrfToken(): string
    {
        self::start();
        if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::csrfToken()) . '">';
    }

    public static function verifyCsrf(?string $token): bool
    {
        self::start();
        $expected = $_SESSION['_csrf'] ?? '';
        return is_string($expected) && $expected !== '' && is_string($token) && hash_equals($expected, $token);
    }

    /** Token from a form field or the X-CSRF-Token header (for AJAX). */
    public static function requestCsrf(): ?string
    {
        $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        return is_string($token) ? $token : null;
    }
}