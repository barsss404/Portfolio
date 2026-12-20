<?php
// includes/Actvity.php

declare(strict_types=1);

/**
 * Admin activity log. Writes to activity_logs.
 * NEVER pass passwords, tokens or other secrets in $description.
 */
final class Activity
{
    private function __construct() {}

    public static function log(
        string $action,
        ?string $entityType = null,
        ?int $entityId = null,
        ?string $description = null,
        ?int $adminId = null
    ): void {
        try {
            if ($adminId === null && session_status() === PHP_SESSION_ACTIVE) {
                $sessionId = $_SESSION['admin_id'] ?? null;
                $adminId   = is_int($sessionId) ? $sessionId : null;
            }

            $ip = filter_var((string) ($_SERVER['REMOTE_ADDR'] ?? ''), FILTER_VALIDATE_IP);
            if ($description !== null) {
                $description = mb_substr((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $description), 0, 255);
            }

            Database::execute(
                'INSERT INTO activity_logs (admin_id, action, entity_type, entity_id, description, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $adminId,
                    substr($action, 0, 80),
                    $entityType !== null ? substr($entityType, 0, 60) : null,
                    $entityId,
                    $description,
                    $ip !== false ? $ip : null,
                ]
            );
        } catch (Throwable $e) {
            error_log('activity_logs: ' . $e->getMessage());
        }
    }
}