<?php
// includes/functions.php

declare(strict_types=1);

/**
 * Global helper functions. Loaded by includes/bootstrap.php.
 */

if (!function_exists('e')) {
    /** Escape a value for safe HTML output (XSS prevention). */
    function e(null|string|int|float $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('config')) {
    /** Read a setting with dot notation: config('database.host'). */
    function config(string $key, mixed $default = null): mixed
    {
        static $config = null;

        if ($config === null) {
            $config = require BASE_PATH . '/includes/config.php';
        }

        $value = $config;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }

        return $value;
    }
}

if (!function_exists('is_debug')) {
    function is_debug(): bool
    {
        return (bool) config('app.debug', false);
    }
}

if (!function_exists('url')) {
    /**
     * Absolute URL for a site path. The ".php" of a file name is hidden:
     * url('admin/messages.php?id=3') gives .../admin/messages?id=3 and url('admin/index.php') gives .../admin/
     * (.htaccess maps the clean address back to the real file).
     */
    function url(string $path = ''): string
    {
        $path = ltrim($path, '/');

        if (preg_match('/^([^?#]*)\.php([?#].*)?$/', $path, $m) === 1) {
            $path = $m[1] . ($m[2] ?? '');
        }
        $path = (string) preg_replace('~(^|/)index(?=$|[?#])~', '$1', $path);

        return rtrim((string) config('app.url'), '/') . '/' . $path;
    }
}

if (!function_exists('project_url')) {
    /** Public address of a project page: project_url('my-app') gives .../project/my-app */
    function project_url(string $slug): string
    {
        return url('project/' . rawurlencode($slug));
    }
}

if (!function_exists('asset')) {
    /** URL for a file inside assets/: asset('css/style.css') */
    function asset(string $path): string
    {
        return url('assets/' . ltrim($path, '/'));
    }
}

if (!function_exists('logo_text')) {
    /** The text logo (styled in assets/css/style.css). */
    function logo_text(string $text): string
    {
        return '<span class="logo-text">' . e($text) . '</span>';
    }
}