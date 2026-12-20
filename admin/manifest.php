<?php
// admin/manifest.php

declare(strict_types=1);

/**
 * Web App Manifest of the admin app. Public on purpose (browsers fetch it without cookies);
 * it contains only the site name and icon addresses.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$name = Site::setting('full_name', 'Portfolio');

echo json_encode([
    'name'             => $name . ' Admin',
    'short_name'       => 'Admin',
    'id'               => url('admin/'),
    'start_url'        => url('admin/index.php'),
    'scope'            => url('admin/'),
    'display'          => 'standalone',
    'background_color' => '#faf8f4',
    'theme_color'      => '#4f46e5',
    'icons'            => [
        ['src' => url('admin/pwa-icon.php?size=192'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => url('admin/pwa-icon.php?size=512'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);