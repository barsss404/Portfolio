<?php
// includes/RateLimiter.php

declare(strict_types=1);

/**
 * Fixed-window attempt limiter backed by the rate_limits table.
 *   if (!RateLimiter::allow('contact_ip', $ip, 5, 3600)) { ...too many... }
 * Each call counts as one attempt.
 */
final class RateLimiter
{
    private function __construct() {}

    public static function allow(string $bucket, string $identifier, int $limit, int $windowSeconds): bool
    {
        $bucket = substr($bucket, 0, 80);
        $hash   = hash('sha256', strtolower(trim($identifier)));
        $window = max(1, $windowSeconds);   // an int, so safe to place inside the SQL text

        // Start a new window when the old one has expired, otherwise add one hit.
        Database::execute(
            'INSERT INTO rate_limits (bucket, identifier_hash, hits, window_start)
             VALUES (?, ?, 1, NOW())
             ON DUPLICATE KEY UPDATE
               hits = IF(window_start < (NOW() - INTERVAL ' . $window . ' SECOND), 1, hits + 1),
               window_start = IF(window_start < (NOW() - INTERVAL ' . $window . ' SECOND), NOW(), window_start)',
            [$bucket, $hash]
        );

        $hits = (int) Database::fetchValue(
            'SELECT hits FROM rate_limits WHERE bucket = ? AND identifier_hash = ?',
            [$bucket, $hash]
        );

        // Occasional housekeeping so the table never grows forever
        if (random_int(1, 100) === 1) {
            Database::execute('DELETE FROM rate_limits WHERE window_start < (NOW() - INTERVAL 2 DAY)');
        }

        return $hits <= $limit;
    }
}