<?php
// includes/DocumentsAdmin.php

declare(strict_types=1);

/**
 * Admin-side resume / CV documents: listing, validation, saving, status, ordering, soft delete.
 * The PDF itself is a private media file (storage/private/documents/) served to visitors by download.php.
 */
final class DocumentsAdmin
{
    public const TYPES = [
        'resume' => 'Resume',
        'cv'     => 'Curriculum Vitae',
    ];

    public const STATUSES = ['draft', 'published', 'archived'];

    private function __construct() {}

    private static function oneLine(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        return trim((string) preg_replace('/\s{2,}/u', ' ', $value));
    }

    /** @param array<string,mixed> $row needs stored_name, folder, visibility (from the joined media row) */
    public static function fileOk(array $row): bool
    {
        if (empty($row['stored_name'])) {
            return false;
        }
        return Uploader::path([
            'stored_name' => $row['stored_name'],
            'folder'      => $row['folder'] ?? 'documents',
            'visibility'  => $row['visibility'] ?? 'private',
        ]) !== null;
    }

    private const SELECT = 'SELECT d.id, d.doc_type, d.title, d.description, d.version_label, d.media_id, d.download_count,
                                   d.sort_order, d.status, d.updated_at,
                                   m.original_name, m.stored_name, m.folder, m.visibility, m.file_size
                              FROM documents d
                              LEFT JOIN media m ON m.id = d.media_id AND m.deleted_at IS NULL';

    /** @return array<int,array<string,mixed>> */
    public static function all(): array
    {
        $rows = Database::fetchAll(self::SELECT . " WHERE d.deleted_at IS NULL ORDER BY (d.doc_type = 'resume') DESC, d.sort_order, d.id");
        foreach ($rows as $i => $row) {
            $rows[$i]['file_ok'] = self::fileOk($row);
        }
        return $rows;
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        $row = Database::fetchOne(self::SELECT . ' WHERE d.id = ? AND d.deleted_at IS NULL', [$id]);
        if ($row !== null) {
            $row['file_ok'] = self::fileOk($row);
        }
        return $row;
    }

    /**
     * Cleans and checks the submitted form. Nothing is saved here.
     * @param array<string,mixed> $in usually $_POST
     * @return array{fields:array<string,mixed>,errors:array<string,string>}
     */
    public static function validate(array $in): array
    {
        $errors = [];
        $f      = [];

        $type = self::oneLine($in['doc_type'] ?? 'resume');
        if (!isset(self::TYPES[$type])) {
            $errors['doc_type'] = 'Choose a valid type.';
            $type = 'resume';
        }
        $f['doc_type'] = $type;

        $f['title'] = self::oneLine($in['title'] ?? '');
        if (mb_strlen($f['title']) < 2 || mb_strlen($f['title']) > 200) {
            $errors['title'] = 'Enter a title (2 to 200 characters).';
        }

        $f['description'] = self::oneLine($in['description'] ?? '');
        if (mb_strlen($f['description']) > 500) {
            $errors['description'] = 'Keep the description under 500 characters.';
        }

        $f['version_label'] = self::oneLine($in['version_label'] ?? '');
        if (mb_strlen($f['version_label']) > 60) {
            $errors['version_label'] = 'Keep the version label under 60 characters.';
        }

        $status = self::oneLine($in['status'] ?? 'published');
        if (!in_array($status, self::STATUSES, true)) {
            $errors['status'] = 'Choose a valid status.';
            $status = 'published';
        }
        $f['status'] = $status;

        return ['fields' => $f, 'errors' => $errors];
    }

    /**
     * @param array<string,mixed> $f validated fields
     * @param int|null $mediaId a newly uploaded media row to attach (null keeps the current file)
     * @return int the document id
     */
    public static function save(?int $id, array $f, ?int $mediaId): int
    {
        return (int) Database::transaction(static function () use ($id, $f, $mediaId): int {
            $text = static fn (mixed $v): ?string => ($v === '' || $v === null) ? null : (string) $v;

            if ($id === null) {
                $sort = (int) Database::fetchValue('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM documents');
                return Database::insert(
                    'INSERT INTO documents (doc_type, title, description, version_label, media_id, status, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$f['doc_type'], $f['title'], $text($f['description']), $text($f['version_label']), $mediaId, $f['status'], $sort]
                );
            }

            if (Database::fetchValue('SELECT id FROM documents WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]) === null) {
                throw new RuntimeException('Document not found.');
            }

            $set    = 'doc_type = ?, title = ?, description = ?, version_label = ?, status = ?';
            $params = [$f['doc_type'], $f['title'], $text($f['description']), $text($f['version_label']), $f['status']];
            if ($mediaId !== null) {
                $set     .= ', media_id = ?';
                $params[] = $mediaId;
            }
            $params[] = $id;

            Database::execute("UPDATE documents SET $set WHERE id = ?", $params);
            return $id;
        });
    }

    /** @return array{ok:bool,error:string,title:string} */
    public static function setStatus(int $id, string $to): array
    {
        if (!in_array($to, self::STATUSES, true)) {
            return ['ok' => false, 'error' => 'Unknown status.', 'title' => ''];
        }

        $row = self::find($id);
        if ($row === null) {
            return ['ok' => false, 'error' => 'That document no longer exists.', 'title' => ''];
        }
        if ($to === 'published' && !$row['file_ok']) {
            return ['ok' => false, 'error' => '“' . $row['title'] . '” has no PDF file yet. Upload one before publishing it.', 'title' => (string) $row['title']];
        }

        Database::execute('UPDATE documents SET status = ? WHERE id = ? AND deleted_at IS NULL', [$to, $id]);
        return ['ok' => true, 'error' => '', 'title' => (string) $row['title']];
    }

    /** Moves a document one place up or down among documents of the same type. */
    public static function move(int $id, string $direction): bool
    {
        if ($direction !== 'up' && $direction !== 'down') {
            return false;
        }

        return (bool) Database::transaction(static function () use ($id, $direction): bool {
            $row = Database::fetchOne('SELECT doc_type FROM documents WHERE id = ? AND deleted_at IS NULL', [$id]);
            if ($row === null) {
                return false;
            }

            $ids = array_map('intval', array_column(Database::fetchAll(
                'SELECT id FROM documents WHERE deleted_at IS NULL AND doc_type = ? ORDER BY sort_order, id FOR UPDATE',
                [$row['doc_type']]
            ), 'id'));

            $from = array_search($id, $ids, true);
            if ($from === false) {
                return false;
            }
            $to = $direction === 'up' ? $from - 1 : $from + 1;
            if ($to < 0 || $to >= count($ids)) {
                return false;
            }

            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            foreach ($ids as $position => $rowId) {
                Database::execute('UPDATE documents SET sort_order = ? WHERE id = ?', [($position + 1) * 10, $rowId]);
            }
            return true;
        });
    }

    /**
     * Soft delete into the recycle bin (restorable for the retention period).
     * @return string|null the title, or null if it did not exist
     */
    public static function softDelete(int $id, ?int $adminId): ?string
    {
        $days = max(1, (int) config('app.trash_retention_days', 30));

        $title = Database::transaction(static function () use ($id, $adminId, $days): ?string {
            $row = Database::fetchOne('SELECT id, title FROM documents WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
            if ($row === null) {
                return null;
            }

            Database::execute('UPDATE documents SET deleted_at = NOW() WHERE id = ?', [$id]);
            Database::execute("DELETE FROM recycle_bin WHERE entity_type = 'document' AND entity_id = ?", [$id]);
            Database::execute(
                "INSERT INTO recycle_bin (entity_type, entity_id, title, deleted_by, purge_after)
                 VALUES ('document', ?, ?, ?, NOW() + INTERVAL $days DAY)",
                [$id, mb_substr((string) $row['title'], 0, 255), $adminId]
            );
            return (string) $row['title'];
        });

        return $title === null ? null : (string) $title;
    }
}