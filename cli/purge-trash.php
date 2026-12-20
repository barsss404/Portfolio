<?php
// cli/purge-trash.php

declare(strict_types=1);

/**
 * Command-line cleanup of the recycle bin. Run it from the project folder:
 *   D:\xampp\php\php.exe cli\purge-trash.php             delete items older than the retention period (30 days)
 *   D:\xampp\php\php.exe cli\purge-trash.php --dry-run   only list what WOULD be deleted
 *   D:\xampp\php\php.exe cli\purge-trash.php --quiet     no output (for Task Scheduler / cron)
 * Items that are still inside their retention period are never touched.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command line only.');
}

require dirname(__DIR__) . '/includes/bootstrap.php';

$args  = $argv ?? [];
$quiet = in_array('--quiet', $args, true);
$dry   = in_array('--dry-run', $args, true);

if (in_array('--help', $args, true) || in_array('-h', $args, true)) {
    echo "Usage:\n  php cli/purge-trash.php             delete expired recycle-bin items\n  php cli/purge-trash.php --dry-run   list what would be deleted\n  php cli/purge-trash.php --quiet     no output\n";
    exit(0);
}

$say = static function (string $line) use ($quiet): void {
    if (!$quiet) {
        echo $line . PHP_EOL;
    }
};

try {
    if ($dry) {
        $list = Trash::expiredList();
        $say('Dry run: ' . count($list) . ' item(s) are past their retention period.');
        foreach ($list as $item) {
            $say('  - ' . Trash::label((string) $item['entity_type']) . ' #' . (int) $item['entity_id']
                . ' "' . mb_substr((string) ($item['title'] ?? ''), 0, 60) . '" (expired ' . (string) $item['purge_after'] . ')');
        }
        $say('Nothing was deleted.');
        exit(0);
    }

    $run = Trash::purgeExpired(1000, 'scheduler');
} catch (Throwable $e) {
    error_log('purge-trash: ' . $e->getMessage());
    fwrite(STDERR, "ERROR: the cleanup failed. See storage/logs/php-error.log\n");
    exit(1);
}

if (!$run['ran']) {
    $say('Skipped: ' . ($run['errors'][0] ?? 'another cleanup is running.'));
    exit(0);
}

$say('Cleanup finished: ' . $run['purged'] . ' item(s) permanently deleted, ' . $run['skipped'] . ' kept.');
foreach ($run['errors'] as $problem) {
    $say('  ! ' . $problem);
}
exit(0);