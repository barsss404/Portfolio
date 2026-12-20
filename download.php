<?php
// download.php

declare(strict_types=1);

/**
 * Streams a PUBLISHED resume/CV PDF from storage/private/documents/.
 *   download.php?id=3                 -> opens in the browser (view)
 *   download.php?id=3&download=1      -> saves the file (counted)
 * Unpublished, archived, deleted or missing documents return 404.
 */

require __DIR__ . '/includes/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'HEAD') {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit('Method not allowed.');
}

$notFound = static function (): never {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Document not found.');
};

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    $notFound();
}

try {
    $row = Database::fetchOne(
        "SELECT d.id, d.title, m.stored_name
           FROM documents d
           JOIN media m ON m.id = d.media_id
          WHERE d.id = ? AND d.status = 'published' AND d.deleted_at IS NULL AND m.deleted_at IS NULL",
        [$id]
    );
} catch (Throwable) {
    $row = null;
}
if ($row === null) {
    $notFound();
}

// The stored name must be a plain file name that really lives inside the documents folder
$name = basename((string) $row['stored_name']);
if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,118}$/', $name) !== 1) {
    $notFound();
}

$dir  = realpath(BASE_PATH . '/storage/private/documents');
$path = $dir !== false ? realpath($dir . DIRECTORY_SEPARATOR . $name) : false;
if ($dir === false || $path === false || !str_starts_with($path, $dir . DIRECTORY_SEPARATOR) || !is_file($path)) {
    $notFound();
}

// Only real PDFs are ever served
$handle = @fopen($path, 'rb');
if ($handle === false) {
    $notFound();
}
if ((string) fread($handle, 5) !== '%PDF-') {
    fclose($handle);
    $notFound();
}
rewind($handle);

$base = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', (string) $row['title']), '-'));
$filename = ($base !== '' ? $base : 'document') . '.pdf';
$download = (($_GET['download'] ?? '') === '1');

header('Content-Type: application/pdf');
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-cache, must-revalidate');

if ($method === 'GET') {
    if ($download) {
        try {
            Database::execute('UPDATE documents SET download_count = download_count + 1 WHERE id = ?', [$id]);
        } catch (Throwable) {
            // A counting problem must never block the download.
        }
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    fpassthru($handle);
}

fclose($handle);