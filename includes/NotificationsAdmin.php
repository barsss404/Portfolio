<?php
// includes/NotificationsAdmin.php

declare(strict_types=1);

/**
 * Notification history and the per-channel preferences (email / phone) of the admin.
 */
final class NotificationsAdmin
{
    public const PER_PAGE = 20;

    /** event_type => label */
    public const TYPES = [
        'message'  => 'New contact messages',
        'review'   => 'New review submissions',
        'security' => 'Security events (sign-ins, password changes)',
    ];

    private function __construct() {}

    /** @return array{total:int,unread:int} */
    public static function counts(): array
    {
        $row = Database::fetchOne('SELECT COUNT(*) AS total, SUM(is_read = 0) AS unread FROM notifications');
        return ['total' => (int) ($row['total'] ?? 0), 'unread' => (int) ($row['unread'] ?? 0)];
    }

    /** @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int} */
    public static function search(string $filter, int $page): array
    {
        $clause = $filter === 'unread' ? 'is_read = 0' : '1 = 1';
        $total  = (int) Database::fetchValue("SELECT COUNT(*) FROM notifications WHERE $clause");
        $pages  = max(1, (int) ceil($total / self::PER_PAGE));
        $page   = min(max(1, $page), $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $rows = Database::fetchAll(
            "SELECT id, type, title, body, link_url, is_read, created_at, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age
               FROM notifications WHERE $clause ORDER BY id DESC LIMIT " . self::PER_PAGE . " OFFSET $offset"
        );
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public static function markRead(int $id): bool
    {
        return Database::execute('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ? AND is_read = 0', [$id]) > 0;
    }

    public static function markAllRead(): int
    {
        return Database::execute('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE is_read = 0');
    }

    public static function delete(int $id): bool
    {
        return Database::execute('DELETE FROM notifications WHERE id = ?', [$id]) > 0;
    }

    public static function deleteRead(): int
    {
        return Database::execute('DELETE FROM notifications WHERE is_read = 1');
    }

    /** @return array<string,array{email:bool,push:bool}> */
    public static function preferences(int $adminId): array
    {
        $prefs = [];
        foreach (array_keys(self::TYPES) as $type) {
            $prefs[$type] = ['email' => true, 'push' => true];
        }
        foreach (Database::fetchAll('SELECT event_type, email_enabled, push_enabled FROM notification_preferences WHERE admin_id = ?', [$adminId]) as $row) {
            if (isset($prefs[(string) $row['event_type']])) {
                $prefs[(string) $row['event_type']] = ['email' => (int) $row['email_enabled'] === 1, 'push' => (int) $row['push_enabled'] === 1];
            }
        }
        return $prefs;
    }

    /** @param array<string,mixed> $in posted pref[type][email|push] checkboxes */
    public static function savePreferences(int $adminId, array $in): void
    {
        $pref = is_array($in['pref'] ?? null) ? $in['pref'] : [];

        Database::transaction(static function () use ($adminId, $pref): void {
            foreach (array_keys(self::TYPES) as $type) {
                $row = is_array($pref[$type] ?? null) ? $pref[$type] : [];
                Database::execute(
                    'INSERT INTO notification_preferences (admin_id, event_type, email_enabled, push_enabled) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE email_enabled = VALUES(email_enabled), push_enabled = VALUES(push_enabled)',
                    [$adminId, $type, empty($row['email']) ? 0 : 1, empty($row['push']) ? 0 : 1]
                );
            }
        });
    }

    /** Whether a channel ('email' or 'push') is switched on for an event type. Defaults to on. */
    public static function enabled(string $type, string $channel): bool
    {
        $column = $channel === 'push' ? 'push_enabled' : 'email_enabled';   // fixed names, never user input
        $value  = Database::fetchValue("SELECT $column FROM notification_preferences WHERE event_type = ? ORDER BY admin_id LIMIT 1", [$type]);
        return $value === null ? true : (int) $value === 1;
    }

    /** @param array<int,mixed> $ids @return int how many were changed ($what: read | delete) */
    public static function bulk(string $what, array $ids): int
    {
        $clean = [];
        foreach (array_slice($ids, 0, 200) as $value) {
            $number = (int) $value;
            if ($number > 0) {
                $clean[$number] = $number;
            }
        }
        if ($clean === []) {
            return 0;
        }

        $marks  = implode(',', array_fill(0, count($clean), '?'));   // only "?" characters
        $params = array_values($clean);

        if ($what === 'read') {
            return Database::execute("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE is_read = 0 AND id IN ($marks)", $params);
        }
        if ($what === 'delete') {
            return Database::execute("DELETE FROM notifications WHERE id IN ($marks)", $params);
        }
        return 0;
    }

    public static function deleteAll(): int
    {
        return Database::execute('DELETE FROM notifications');
    }
}