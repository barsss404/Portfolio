<?php
// admin/media-file.php

declare(strict_types=1);

/**
 * Streams a media file to the signed-in admin (used to preview PRIVATE files).
 *   media-file.php?id=5              shows it in the browser
 *   media-file.php?id=5&download=1   saves it
 * Visitors never reach this: Auth::require() sends them to the sign-in page.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

Auth::require();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'HEAD') {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit('Method not allowed.');
}

$notFound = static function (): never {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('File not found.');
};

$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    $notFound();
}

try {
    $row = Database::fetchOne('SELECT * FROM media WHERE id = ? AND deleted_at IS NULL', [$id]);
} catch (Throwable) {
    $row = null;
}
if ($row === null || !in_array((string) $row['mime_type'], ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) {
    $notFound();
}

$path = Uploader::path($row);
if ($path === null) {
    $notFound();
}

$download = (($_GET['download'] ?? '') === '1');
$name     = preg_replace('/[^A-Za-z0-9._-]+/', '-', Uploader::cleanName((string) $row['original_name'])) ?: 'file';

header('Content-Type: ' . $row['mime_type']);
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $name . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');

if ($method === 'GET') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    readfile($path);
}