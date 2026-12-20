<?php
// includes/bootstrap.php

declare(strict_types=1);

/**
 * Every page (index.php, admin/*.php, api/*.php) must start with:
 *   require __DIR__ . '/includes/bootstrap.php';          (from the root)
 *   require dirname(__DIR__) . '/includes/bootstrap.php'; (from admin/ or api/)
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('PHP 8.1 or newer is required.');
}

mb_internal_encoding('UTF-8');

// Autoloader: class Database => includes/Database.php
spl_autoload_register(static function (string $class): void {
    $file = BASE_PATH . '/includes/' . basename(str_replace('\\', '/', $class)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require BASE_PATH . '/includes/functions.php';

// Environment
try {
    Env::load(BASE_PATH . '/.env');
} catch (RuntimeException $e) {
    http_response_code(500);
    exit($e->getMessage());
}

date_default_timezone_set((string) config('app.timezone', 'Asia/Manila'));

// Error handling
error_reporting(E_ALL);
ini_set('log_errors', '1');

$logDir = (string) config('app.paths.logs');
if (is_dir($logDir) && is_writable($logDir)) {
    ini_set('error_log', $logDir . '/php-error.log');
}

ini_set('display_errors', is_debug() ? '1' : '0');

set_exception_handler(static function (Throwable $e): void {
    error_log(get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }

    if (is_debug()) {
        echo '<pre style="white-space:pre-wrap;font:14px/1.5 monospace;padding:1rem">'
            . e(get_class($e) . ': ' . $e->getMessage() . "\n\n" . $e->getTraceAsString())
            . '</pre>';
    } else {
        echo 'Something went wrong. Please try again later.';
    }
});