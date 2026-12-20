<?php
// includes/MediaLibrary.php

declare(strict_types=1);

/**
 * Media library operations on top of the media table and the Uploader.
 * A file that is used anywhere (project thumbnail/screenshot, achievement attachment, resume/CV)
 * can never be deleted from here. Deleted files go to the recycle bin for 30 days.
 */
final class MediaLibrary
{
    public const PER_PAGE      = 24;
    public const MAX_PER_BATCH = 20;

    /** Number of places a media row is referenced (soft-deleted items still count: they can be restored). */
    private const USED_SQL = '(SELECT COUNT(*) FROM projects p WHERE p.thumbnail_media_id = m.id)
        + (SELECT COUNT(*) FROM project_images pi WHERE pi.media_id = m.id)
        + (SELECT COUNT(*) FROM achievement_attachments aa WHERE aa.media_id = m.id)
        + (SELECT COUNT(*) FROM documents d WHERE d.media_id = m.id)
        + (SELECT COUNT(*) FROM skills sk WHERE sk.icon_media_id = m.id)';

    private function __construct() {}

    /** @return array<int,string> */
    public static function folders(): array
    {
        $folders = ['general', 'projects', 'achievements', 'documents', 'profile'];
        foreach (Database::fetchAll('SELECT DISTINCT folder FROM media WHERE deleted_at IS NULL') as $row) {
            $folders[] = (string) $row['folder'];
        }
        $folders = array_values(array_unique($folders));
        sort($folders);
        return $folders;
    }

    /** @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int} */
    public static function search(string $q, string $folder, string $type, string $usage, int $page): array
    {
        $where  = ['m.deleted_at IS NULL'];
        $params = [];

        if ($q !== '') {
            $like     = '%' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], $q) . '%';
            $where[]  = "(m.original_name LIKE ? ESCAPE '|' OR m.alt_text LIKE ? ESCAPE '|')";
            array_push($params, $like, $like);
        }
        if ($folder !== '') {
            $where[]  = 'm.folder = ?';
            $params[] = Uploader::folder($folder);
        }
        if ($type === 'image') {
            $where[] = "m.mime_type LIKE 'image/%'";
        } elseif ($type === 'pdf') {
            $where[] = "m.mime_type = 'application/pdf'";
        }
        if ($usage === 'unused') {
            $where[] = '(' . self::USED_SQL . ') = 0';
        } elseif ($usage === 'used') {
            $where[] = '(' . self::USED_SQL . ') > 0';
        }

        $clause = implode(' AND ', $where);
        $total  = (int) Database::fetchValue("SELECT COUNT(*) FROM media m WHERE $clause", $params);
        $pages  = max(1, (int) ceil($total / self::PER_PAGE));
        $page   = min(max(1, $page), $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $rows = Database::fetchAll(
            'SELECT m.*, (' . self::USED_SQL . ") AS used_count
               FROM media m WHERE $clause
              ORDER BY m.id DESC LIMIT " . self::PER_PAGE . " OFFSET $offset",
            $params
        );

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** @return array<int,array{label:string,page:string}> where a file is used (page = admin page to open) */
    public static function usage(int $id): array
    {
        $out = [];

        foreach (Database::fetchAll('SELECT id, title FROM projects WHERE thumbnail_media_id = ?', [$id]) as $row) {
            $out[] = ['label' => 'Thumbnail of project “' . $row['title'] . '”', 'page' => 'project-edit.php?id=' . (int) $row['id']];
        }
        foreach (Database::fetchAll(
            'SELECT p.id, p.title FROM project_images pi JOIN projects p ON p.id = pi.project_id WHERE pi.media_id = ?',
            [$id]
        ) as $row) {
            $out[] = ['label' => 'Screenshot of project “' . $row['title'] . '”', 'page' => 'project-edit.php?id=' . (int) $row['id']];
        }
        foreach (Database::fetchAll(
            'SELECT a.id, a.title FROM achievement_attachments t JOIN achievements a ON a.id = t.achievement_id WHERE t.media_id = ?',
            [$id]
        ) as $row) {
            $out[] = ['label' => 'Attachment of achievement “' . $row['title'] . '”', 'page' => 'achievements.php?id=' . (int) $row['id']];
        }
        foreach (Database::fetchAll('SELECT id, title FROM documents WHERE media_id = ?', [$id]) as $row) {
            $out[] = ['label' => 'Resume/CV document “' . $row['title'] . '”', 'page' => 'documents.php?id=' . (int) $row['id']];
        }
        foreach (Database::fetchAll('SELECT id, name FROM skills WHERE icon_media_id = ?', [$id]) as $row) {
            $out[] = ['label' => 'Icon of skill “' . $row['name'] . '”', 'page' => 'skills.php?edit=' . (int) $row['id']];
        }

        return $out;
    }

    /**
     * Uploads several files (images and PDFs). Private only applies to PDFs; images are always public.
     * @param list<array{name:string,tmp_name:string,type:string,error:int,size:int}> $files
     * @return array{done:int,errors:array<int,string>}
     */
    public static function upload(array $files, string $folder, bool $private, ?int $adminId): array
    {
        $done   = 0;
        $errors = [];

        foreach (array_slice($files, 0, self::MAX_PER_BATCH) as $file) {
            $tmp  = (string) ($file['tmp_name'] ?? '');
            $mime = ((int) ($file['error'] ?? 0) === UPLOAD_ERR_OK && $tmp !== '' && is_file($tmp)) ? Uploader::mimeOf($tmp) : '';

            $prepared = $mime === 'application/pdf' ? Uploader::preparePdf($file) : Uploader::prepareImage($file);
            if (!$prepared['ok']) {
                $errors[] = $prepared['error'];
                continue;
            }

            $result = Uploader::store($prepared, $folder, $private && $prepared['ext'] === 'pdf', '', $adminId);
            if ($result['ok']) {
                $done++;
            } else {
                $errors[] = Uploader::cleanName((string) $file['name']) . ': ' . $result['error'];
            }
        }

        if (count($files) > self::MAX_PER_BATCH) {
            $errors[] = 'Only the first ' . self::MAX_PER_BATCH . ' files were processed.';
        }

        return ['done' => $done, 'errors' => $errors];
    }

    /** @return string|null an error message, or null on success */
    public static function replace(int $id, array $file): ?string
    {
        $row = Database::fetchOne('SELECT mime_type FROM media WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row === null) {
            return 'That file no longer exists.';
        }

        $prepared = $row['mime_type'] === 'application/pdf' ? Uploader::preparePdf($file) : Uploader::prepareImage($file);
        if (!$prepared['ok']) {
            return $prepared['error'];
        }

        $result = Uploader::replace($id, $prepared);
        return $result['ok'] ? null : $result['error'];
    }

    public static function updateAlt(int $id, string $alt): void
    {
        $alt = trim((string) preg_replace('/\s{2,}/u', ' ', (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $alt)));
        Database::execute('UPDATE media SET alt_text = ? WHERE id = ? AND deleted_at IS NULL', [$alt !== '' ? mb_substr($alt, 0, 255) : null, $id]);
    }

    /** @return string|null an error message, or null on success */
    public static function move(int $id, string $folder): ?string
    {
        $row = Database::fetchOne('SELECT * FROM media WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row === null) {
            return 'That file no longer exists.';
        }

        $new = Uploader::folder($folder);
        if ($new === $row['folder']) {
            return null;
        }
        if ((int) Database::fetchValue('SELECT COUNT(*) FROM documents WHERE media_id = ?', [$id]) > 0) {
            return 'This file is used as a resume/CV, so it has to stay in the “documents” folder.';
        }
        if (!Uploader::relocate($row, $new)) {
            return 'The file could not be moved (is it missing on the server?).';
        }

        Database::execute('UPDATE media SET folder = ? WHERE id = ?', [$new, $id]);
        return null;
    }

    /**
     * Moves an unused file to the recycle bin (restorable for 30 days).
     * @return string|null an error message, or null on success
     */
    public static function softDelete(int $id, ?int $adminId): ?string
    {
        $row = Database::fetchOne('SELECT id, original_name FROM media WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row === null) {
            return 'That file no longer exists.';
        }

        $used = (int) Database::fetchValue('SELECT ' . self::USED_SQL . ' FROM media m WHERE m.id = ?', [$id]);
        if ($used > 0) {
            return 'This file is still used in ' . $used . ' place' . ($used === 1 ? '' : 's')
                . ' (items in the recycle bin count too). Remove it from there first.';
        }

        $days = max(1, (int) config('app.trash_retention_days', 30));

        Database::transaction(static function () use ($id, $row, $adminId, $days): void {
            Database::execute('UPDATE media SET deleted_at = NOW() WHERE id = ?', [$id]);
            Database::execute("DELETE FROM recycle_bin WHERE entity_type = 'media' AND entity_id = ?", [$id]);
            Database::execute(
                "INSERT INTO recycle_bin (entity_type, entity_id, title, deleted_by, purge_after)
                 VALUES ('media', ?, ?, ?, NOW() + INTERVAL $days DAY)",
                [$id, mb_substr((string) $row['original_name'], 0, 255), $adminId]
            );
        });

        return null;
    }
}