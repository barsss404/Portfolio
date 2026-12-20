<?php
// includes/Trash.php

declare(strict_types=1);

/**
 * Central recycle bin. Every module soft-deletes a record (deleted_at = NOW()) and adds a row to
 * recycle_bin with purge_after = NOW() + 30 days. This class restores records, deletes them
 * permanently, and runs the scheduled cleanup that removes ONLY items whose retention period is over.
 */
final class Trash
{
    public const PER_PAGE = 20;

    private const LOCK_NAME   = 'portfolio_trash_purge';
    private const SETTING_KEY = 'last_trash_purge';

    /** entity_type => table and labels. A fixed list: table names never come from user input. */
    private const TYPES = [
        'project'     => ['table' => 'projects',         'plural' => 'Projects',     'one' => 'Project',     'icon' => 'bi-kanban'],
        'message'     => ['table' => 'contact_messages', 'plural' => 'Messages',     'one' => 'Message',     'icon' => 'bi-envelope'],
        'review'      => ['table' => 'reviews',          'plural' => 'Reviews',      'one' => 'Review',      'icon' => 'bi-star'],
        'media'       => ['table' => 'media',            'plural' => 'Media files',  'one' => 'Media file',  'icon' => 'bi-images'],
        'skill'       => ['table' => 'skills',           'plural' => 'Skills',       'one' => 'Skill',       'icon' => 'bi-cpu'],
        'experience'  => ['table' => 'experiences',      'plural' => 'Experience',   'one' => 'Experience',  'icon' => 'bi-briefcase'],
        'education'   => ['table' => 'education',        'plural' => 'Education',    'one' => 'Education',   'icon' => 'bi-mortarboard'],
        'achievement' => ['table' => 'achievements',     'plural' => 'Achievements', 'one' => 'Achievement', 'icon' => 'bi-trophy'],
        'document'    => ['table' => 'documents',        'plural' => 'Documents',    'one' => 'Document',    'icon' => 'bi-file-earmark-person'],
    ];

    /** Dashboard notifications that point at a record are removed together with it. */
    private const NOTE_LINKS = [
        'message' => 'admin/messages.php?id=',
        'review'  => 'admin/reviews.php?id=',
    ];

    private function __construct() {}

    /* ===================== Labels ===================== */

    /** @return array<int,string> */
    public static function types(): array
    {
        return array_keys(self::TYPES);
    }

    public static function label(string $type, bool $plural = false): string
    {
        $key = $plural ? 'plural' : 'one';
        return self::TYPES[$type][$key] ?? ucfirst(str_replace('_', ' ', $type));
    }

    public static function icon(string $type): string
    {
        return self::TYPES[$type]['icon'] ?? 'bi-trash3';
    }

    private static function table(string $type): ?string
    {
        return self::TYPES[$type]['table'] ?? null;
    }

    /**
     * @param array<string,mixed> $bin
     * @return array{ok:bool,error:string,purged:bool,title:string,type:string,entity_id:int}
     */
    private static function result(bool $ok, string $error = '', array $bin = [], bool $purged = false): array
    {
        return [
            'ok'        => $ok,
            'error'     => $error,
            'purged'    => $purged,
            'title'     => (string) ($bin['title'] ?? ''),
            'type'      => (string) ($bin['entity_type'] ?? ''),
            'entity_id' => (int) ($bin['entity_id'] ?? 0),
        ];
    }

    /* ===================== Reading ===================== */

    /** @return array{total:int,expired:int,by_type:array<string,int>} */
    public static function counts(): array
    {
        $byType = [];
        $total  = 0;
        foreach (Database::fetchAll('SELECT entity_type, COUNT(*) AS n FROM recycle_bin GROUP BY entity_type') as $row) {
            $byType[(string) $row['entity_type']] = (int) $row['n'];
            $total += (int) $row['n'];
        }

        return [
            'total'   => $total,
            'expired' => (int) Database::fetchValue('SELECT COUNT(*) FROM recycle_bin WHERE purge_after <= NOW()'),
            'by_type' => $byType,
        ];
    }

    /** @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int} */
    public static function search(string $type, string $q, int $page): array
    {
        $where  = ['1 = 1'];
        $params = [];

        if ($type !== '') {
            $where[]  = 'b.entity_type = ?';
            $params[] = $type;
        }
        if ($q !== '') {
            $like     = '%' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], $q) . '%';
            $where[]  = "b.title LIKE ? ESCAPE '|'";
            $params[] = $like;
        }

        $clause = implode(' AND ', $where);
        $total  = (int) Database::fetchValue("SELECT COUNT(*) FROM recycle_bin b WHERE $clause", $params);
        $pages  = max(1, (int) ceil($total / self::PER_PAGE));
        $page   = min(max(1, $page), $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $rows = Database::fetchAll(
            "SELECT b.id, b.entity_type, b.entity_id, b.title, b.deleted_at, b.purge_after,
                    (b.purge_after <= NOW()) AS is_expired,
                    GREATEST(0, CEIL(TIMESTAMPDIFF(SECOND, NOW(), b.purge_after) / 86400)) AS days_left,
                    a.display_name AS deleted_by_name
               FROM recycle_bin b
               LEFT JOIN admins a ON a.id = b.deleted_by
              WHERE $clause
              ORDER BY b.deleted_at DESC, b.id DESC
              LIMIT " . self::PER_PAGE . " OFFSET $offset",
            $params
        );

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** @return array<int,array<string,mixed>> items whose retention period is over (used by --dry-run) */
    public static function expiredList(): array
    {
        return Database::fetchAll(
            'SELECT id, entity_type, entity_id, title, purge_after FROM recycle_bin WHERE purge_after <= NOW() ORDER BY purge_after, id'
        );
    }

    /** @return array{at:string,purged:int,source:string}|null */
    public static function lastRun(): ?array
    {
        $raw  = (string) Database::fetchValue('SELECT setting_value FROM settings WHERE setting_key = ?', [self::SETTING_KEY]);
        $data = json_decode($raw, true);

        if (!is_array($data) || !isset($data['at'])) {
            return null;
        }
        return [
            'at'     => (string) $data['at'],
            'purged' => (int) ($data['purged'] ?? 0),
            'source' => (string) ($data['source'] ?? ''),
        ];
    }

        /**
     * Automatic cleanup with no scheduler (for hosts without cron, like InfinityFree).
     * Called by AdminLayout on admin pages. Runs at most once every 24 hours and only
     * deletes items whose retention period is over. Never throws.
     */
    public static function autoPurge(): void
    {
        try {
            $last = self::lastRun();
            if ($last !== null && (time() - (int) strtotime($last['at'])) < 86400) {
                return;
            }
            self::purgeExpired(200, 'automatic');
        } catch (Throwable $e) {
            error_log('Trash::autoPurge: ' . $e->getMessage());
        }
    }

    /* ===================== Restore ===================== */

    /** @return array{ok:bool,error:string,purged:bool,title:string,type:string,entity_id:int} */
    public static function restore(int $binId): array
    {
        return (array) Database::transaction(static function () use ($binId): array {
            $bin = Database::fetchOne('SELECT id, entity_type, entity_id, title FROM recycle_bin WHERE id = ? FOR UPDATE', [$binId]);
            if ($bin === null) {
                return self::result(false, 'That item is no longer in the recycle bin.');
            }

            $table = self::table((string) $bin['entity_type']);
            if ($table === null) {
                return self::result(false, 'This kind of item cannot be restored from here.', $bin);
            }

            $entityId = (int) $bin['entity_id'];
            $record   = Database::fetchOne("SELECT id FROM `$table` WHERE id = ? FOR UPDATE", [$entityId]);
            if ($record === null) {
                Database::execute('DELETE FROM recycle_bin WHERE id = ?', [$binId]);
                return self::result(false, 'The original record no longer exists, so the entry was removed from the bin.', $bin);
            }

            Database::execute("UPDATE `$table` SET deleted_at = NULL WHERE id = ?", [$entityId]);
            Database::execute('DELETE FROM recycle_bin WHERE id = ?', [$binId]);

            return self::result(true, '', $bin);
        });
    }

    /* ===================== Permanent delete ===================== */

    /**
     * Permanently deletes one bin item.
     * @param bool $onlyIfExpired true for the scheduled cleanup: nothing is removed before purge_after
     * @return array{ok:bool,error:string,purged:bool,title:string,type:string,entity_id:int}
     */
    public static function purge(int $binId, bool $onlyIfExpired): array
    {
        $bin = Database::fetchOne(
            'SELECT id, entity_type, entity_id, title, (purge_after <= NOW()) AS is_expired FROM recycle_bin WHERE id = ?',
            [$binId]
        );
        if ($bin === null) {
            return self::result(false, 'That item is no longer in the recycle bin.');
        }
        if ($onlyIfExpired && (int) $bin['is_expired'] !== 1) {
            return self::result(false, 'The retention period of this item has not ended yet.', $bin);
        }

        $type     = (string) $bin['entity_type'];
        $entityId = (int) $bin['entity_id'];
        $table    = self::table($type);
        if ($table === null) {
            return self::result(false, 'This kind of item cannot be deleted from here.', $bin);
        }

        // A record that is gone, or live again (restored elsewhere), is never deleted: only the stale bin entry is dropped
        $record = Database::fetchOne("SELECT id, deleted_at FROM `$table` WHERE id = ?", [$entityId]);
        if ($record === null || $record['deleted_at'] === null) {
            Database::execute('DELETE FROM recycle_bin WHERE id = ?', [$binId]);
            return self::result(true, '', $bin, false);
        }

        if ($type === 'media') {
            if (self::mediaUsage($entityId) > 0) {
                return self::result(false, 'This file is still used by a project, achievement or document, so it was kept.', $bin);
            }
            Uploader::discard($entityId);   // removes the file on disk and the media row
            Database::execute('DELETE FROM recycle_bin WHERE id = ?', [$binId]);
            return self::result(true, '', $bin, true);
        }

        Database::transaction(static function () use ($table, $type, $entityId, $binId): void {
            Database::execute("DELETE FROM `$table` WHERE id = ? AND deleted_at IS NOT NULL", [$entityId]);
            Database::execute('DELETE FROM recycle_bin WHERE id = ?', [$binId]);
            if (isset(self::NOTE_LINKS[$type])) {
                Database::execute('DELETE FROM notifications WHERE link_url = ?', [self::NOTE_LINKS[$type] . $entityId]);
            }
        });

        return self::result(true, '', $bin, true);
    }

    private static function mediaUsage(int $id): int
    {
        return (int) Database::fetchValue(
            'SELECT (SELECT COUNT(*) FROM projects WHERE thumbnail_media_id = ?)
                + (SELECT COUNT(*) FROM project_images WHERE media_id = ?)
                + (SELECT COUNT(*) FROM achievement_attachments WHERE media_id = ?)
                + (SELECT COUNT(*) FROM documents WHERE media_id = ?)
                + (SELECT COUNT(*) FROM skills WHERE icon_media_id = ?)',
            [$id, $id, $id, $id, $id]
        );
    }

    /**
     * The scheduled cleanup: permanently deletes ONLY items whose 30 days are over.
     * Media files are handled last, so files that a purged project used can go in the same run.
     * @return array{ran:bool,purged:int,skipped:int,errors:array<int,string>}
     */
    public static function purgeExpired(int $limit = 200, string $source = 'scheduler'): array
    {
        $locked = (int) Database::fetchValue('SELECT GET_LOCK(?, 0)', [self::LOCK_NAME]) === 1;
        if (!$locked) {
            return ['ran' => false, 'purged' => 0, 'skipped' => 0, 'errors' => ['Another cleanup is already running.']];
        }

        $purged  = 0;
        $skipped = 0;
        $errors  = [];

        try {
            $ids = array_map('intval', array_column(Database::fetchAll(
                "SELECT id FROM recycle_bin WHERE purge_after <= NOW()
                  ORDER BY (entity_type = 'media'), purge_after, id LIMIT " . max(1, $limit)
            ), 'id'));

            foreach ($ids as $binId) {
                try {
                    $result = self::purge($binId, true);
                    if ($result['ok'] && $result['purged']) {
                        $purged++;
                    } elseif (!$result['ok']) {
                        $skipped++;
                        if (count($errors) < 5) {
                            $errors[] = self::label($result['type']) . ' #' . $result['entity_id'] . ': ' . $result['error'];
                        }
                    }
                } catch (Throwable $e) {
                    $skipped++;
                    error_log('Trash::purgeExpired item ' . $binId . ': ' . $e->getMessage());
                    if (count($errors) < 5) {
                        $errors[] = 'Item #' . $binId . ' could not be deleted (see the PHP error log).';
                    }
                }
            }

            Database::execute(
                "INSERT INTO settings (setting_key, setting_value, setting_group) VALUES (?, ?, 'system')
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
                [self::SETTING_KEY, (string) json_encode(['at' => date('Y-m-d H:i:s'), 'purged' => $purged, 'source' => $source])]
            );

            if ($purged > 0) {
                Activity::log('trash_purge', null, null, 'Cleanup (' . $source . ') permanently deleted ' . $purged . ' expired item(s)');
            }
        } finally {
            Database::fetchValue('SELECT RELEASE_LOCK(?)', [self::LOCK_NAME]);
        }

        return ['ran' => true, 'purged' => $purged, 'skipped' => $skipped, 'errors' => $errors];
    }
}