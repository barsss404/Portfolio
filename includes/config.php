<?php
// includes/config.php

declare(strict_types=1);

/**
 * All settings in one place. Values come from .env.
 * Read them anywhere with config('app.name'), config('database.host'), etc.
 */
return [
    'app' => [
        'name'     => Env::get('APP_NAME', 'Portfolio'),
        'env'      => Env::get('APP_ENV', 'production'),
        'debug'    => Env::bool('APP_DEBUG', false),
        'url'      => rtrim((string) Env::get('APP_URL', 'http://localhost'), '/'),
        'timezone' => Env::get('TIMEZONE', 'Asia/Manila'),

        'session'  => [
            'name'             => Env::get('SESSION_NAME', 'portfolio_session'),
            'idle_timeout'     => Env::int('SESSION_IDLE_TIMEOUT', 1800),
            'absolute_timeout' => Env::int('SESSION_ABSOLUTE_TIMEOUT', 28800),
        ],

        // Recycle Bin: deleted records stay restorable this many days.
        'trash_retention_days' => 30,

        'paths' => [
            'logs'            => BASE_PATH . '/storage/logs',
            'private_uploads' => BASE_PATH . '/storage/private',
            'public_uploads'  => BASE_PATH . '/uploads',
            'phpmailer'       => BASE_PATH . '/PHPMailer/src',
            'portrait'        => BASE_PATH . '/Images/me.png',
        ],
    ],

    'database' => [
        'host'    => Env::get('DB_HOST', '127.0.0.1'),
        'port'    => Env::int('DB_PORT', 3306),
        'name'    => Env::get('DB_NAME', 'portfolio_db'),
        'user'    => Env::get('DB_USER', ''),
        'pass'    => Env::get('DB_PASS', ''),
        'charset' => Env::get('DB_CHARSET', 'utf8mb4'),
    ],
];