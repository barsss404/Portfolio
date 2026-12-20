<?php
// includes/AchievementsAdmin.php

declare(strict_types=1);

/**
 * Admin-side achievements and their attachments (certificate image/PDF, photos, supporting files).
 * The public site reads them directly in includes/section-achievements.php.
 */
final class AchievementsAdmin
{
    public const STATUSES = ['draft', 'published', 'archived'];

    public const TYPES = [
        'certificate_image' => 'Certificate image',
        'certificate_pdf'   => 'Certificate PDF',
        'photo'             => 'Photo',
        'supporting'        => 'Supporting file',
    ];

    public const MAX_NEW        = 8;
    public const MAX_ATTACHMENT = 20;

    private function __construct() {}

    private static function oneLine(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        return trim((string) preg_replace('/\s{2,}/u', ' ', $value));
    }

    private static function text(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/[^\P{C}\n]+/u', '', $value) ?? '';
        return trim((string) preg_replace('/\n{3,}/', "\n\n", $value));
    }

    /* ===================== Reading ===================== */

    /** @return array{total:int,published:int,draft:int,archived:int} */
    public static function counts(): array
    {
        $row = Database::fetchOne(
            "SELECT COUNT(*) AS total, SUM(status = 'published') AS published,
                    SUM(status = 'draft') AS draft, SUM(status = 'archived') AS archived
               FROM achievements WHERE deleted_at IS NULL"
        );
        return [
            'total'     => (int) ($row['total'] ?? 0),
            'published' => (int) ($row['published'] ?? 0),
            'draft'     => (int) ($row['draft'] ?? 0),
            'archived'  => (int) ($row['archived'] ?? 0),
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public static function categories(): array
    {
        return Database::fetchAll('SELECT id, name FROM achievement_categories ORDER BY sort_order, id');
    }

    /** @return array<int,array<string,mixed>> */
    public static function list(string $q, string $status): array
    {
        $where  = ['a.deleted_at IS NULL'];
        $params = [];

        if (in_array($status, self::STATUSES, true)) {
            $where[]  = 'a.status = ?';
            $params[] = $status;
        }
        if ($q !== '') {
            $like    = '%' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], $q) . '%';
            $where[] = "(a.title LIKE ? ESCAPE '|' OR a.organizer LIKE ? ESCAPE '|' OR a.event_name LIKE ? ESCAPE '|')";
            array_push($params, $like, $like, $like);
        }

        return Database::fetchAll(
            "SELECT a.id, a.title, a.award_label, a.organizer, a.date_received, a.date_label, a.status, a.is_featured,
                    a.sort_order, a.updated_at, c.name AS category_name,
                    (SELECT COUNT(*) FROM achievement_attachments t WHERE t.achievement_id = a.id) AS attachment_count
               FROM achievements a
               LEFT JOIN achievement_categories c ON c.id = a.category_id
              WHERE " . implode(' AND ', $where) . '
              ORDER BY a.is_featured DESC, a.sort_order, a.id',
            $params
        );
    }

    /** @return array<string,mixed>|null the achievement with its attachments */
    public static function find(int $id): ?array
    {
        $row = Database::fetchOne('SELECT * FROM achievements WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row === null) {
            return null;
        }

        $row['attachments'] = Database::fetchAll(
            'SELECT t.id, t.attachment_type, t.caption, t.is_public, t.sort_order,
                    m.id AS media_id, m.original_name, m.stored_name, m.folder, m.visibility, m.mime_type
               FROM achievement_attachments t
               JOIN media m ON m.id = t.media_id AND m.deleted_at IS NULL
              WHERE t.achievement_id = ?
              ORDER BY t.sort_order, t.id',
            [$id]
        );
        return $row;
    }

    /* ===================== Validation ===================== */

    /**
     * Cleans and checks the submitted form. Nothing is saved here.
     * @param array<string,mixed> $in usually $_POST
     * @return array{fields:array<string,mixed>,errors:array<string,string>}
     */
    public static function validate(array $in): array
    {
        $errors = [];
        $f      = [];

        $f['title'] = self::oneLine($in['title'] ?? '');
        if (mb_strlen($f['title']) < 2 || mb_strlen($f['title']) > 200) {
            $errors['title'] = 'Enter a title (2 to 200 characters).';
        }

        $category          = (int) ($in['category_id'] ?? 0);
        $f['category_id']  = null;
        if ($category > 0) {
            if ((int) Database::fetchValue('SELECT COUNT(*) FROM achievement_categories WHERE id = ?', [$category]) === 1) {
                $f['category_id'] = $category;
            } else {
                $errors['category_id'] = 'Choose a valid category.';
            }
        }

        foreach (['award_label' => 120, 'organizer' => 200, 'event_name' => 200, 'location' => 200, 'date_label' => 80] as $key => $max) {
            $f[$key] = self::oneLine($in[$key] ?? '');
            if (mb_strlen($f[$key]) > $max) {
                $errors[$key] = 'Use at most ' . $max . ' characters.';
            }
        }

        $f['description'] = self::text($in['description'] ?? '');
        if (mb_strlen($f['description']) > 3000) {
            $errors['description'] = 'The description is too long (maximum 3000 characters).';
        }

        $date = self::oneLine($in['date_received'] ?? '');
        if ($date !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                $errors['date_received'] = 'Enter a valid date.';
            }
        }
        $f['date_received'] = $date;

        $url                    = self::oneLine($in['verification_url'] ?? '');
        $f['verification_url']  = $url;
        if ($url !== '' && (ProjectsAdmin::cleanUrl($url) === null || mb_strlen($url) > 500)) {
            $errors['verification_url'] = 'Enter a full web address starting with http:// or https://';
        }

        $status = self::oneLine($in['status'] ?? 'draft');
        if (!in_array($status, self::STATUSES, true)) {
            $errors['status'] = 'Choose a valid status.';
            $status = 'draft';
        }
        $f['status']      = $status;
        $f['is_featured'] = empty($in['is_featured']) ? 0 : 1;

        return ['fields' => $f, 'errors' => $errors];
    }

    /**
     * Reads the attachment rows of the form (in the posted order) for the existing attachments.
     * @param array<string,mixed> $in
     * @param array<int,array<string,mixed>> $existing
     * @return array<int,array{id:int,caption:string,public:int,remove:bool}>
     */
    public static function readAttachments(array $in, array $existing): array
    {
        $byId = [];
        foreach ($existing as $att) {
            $byId[(int) $att['id']] = $att;
        }

        $order    = is_array($in['att_order'] ?? null) ? $in['att_order'] : [];
        $remove   = is_array($in['att_remove'] ?? null) ? $in['att_remove'] : [];
        $captions = is_array($in['att_caption'] ?? null) ? $in['att_caption'] : [];
        $public   = is_array($in['att_public'] ?? null) ? $in['att_public'] : [];

        $caption = static function (int $id) use ($captions, $byId): string {
            $posted = $captions[$id] ?? null;
            return mb_substr(self::oneLine(is_string($posted) ? $posted : (string) ($byId[$id]['caption'] ?? '')), 0, 255);
        };

        $rows = [];
        $seen = [];
        foreach ($order as $raw) {
            $id = (int) $raw;
            if (!isset($byId[$id]) || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $rows[]    = ['id' => $id, 'caption' => $caption($id), 'public' => isset($public[$id]) ? 1 : 0, 'remove' => isset($remove[$id])];
        }
        foreach (array_keys($byId) as $id) {   // anything missing from the posted order goes to the end, unchanged
            if (!isset($seen[$id])) {
                $rows[] = ['id' => $id, 'caption' => $caption($id), 'public' => (int) $byId[$id]['is_public'], 'remove' => isset($remove[$id])];
            }
        }
        return $rows;
    }

    /* ===================== Writing ===================== */

    /**
     * Creates or updates an achievement and its attachments in ONE transaction.
     * @param array<string,mixed> $f validated fields
     * @param array<int,array{id:int,caption:string,public:int,remove:bool}> $keepAtt existing attachments to keep, in order
     * @param array<int,array{media_id:int,type:string}> $newAtt freshly uploaded attachments
     * @param array<int,string> $replaceTypes attachment types whose older entries are replaced by new uploads
     * @return int the achievement id
     */
    public static function save(?int $id, array $f, array $keepAtt, array $newAtt, array $replaceTypes): int
    {
        return (int) Database::transaction(static function () use ($id, $f, $keepAtt, $newAtt, $replaceTypes): int {
            $text = static fn (mixed $v): ?string => ($v === '' || $v === null) ? null : (string) $v;
            $vals = [
                $f['category_id'], $f['title'], $text($f['award_label']), $text($f['organizer']), $text($f['event_name']),
                $text($f['location']), $text($f['description']), $text($f['date_received']), $text($f['date_label']),
                $text($f['verification_url']), $f['is_featured'], $f['status'],
            ];

            if ($id === null) {
                $vals[] = (int) Database::fetchValue('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM achievements');
                $id     = Database::insert(
                    'INSERT INTO achievements (category_id, title, award_label, organizer, event_name, location, description, date_received,
                                               date_label, verification_url, is_featured, status, sort_order)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    $vals
                );
            } else {
                if (Database::fetchValue('SELECT id FROM achievements WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]) === null) {
                    throw new RuntimeException('Achievement not found.');
                }
                $vals[] = $id;
                Database::execute(
                    'UPDATE achievements SET category_id = ?, title = ?, award_label = ?, organizer = ?, event_name = ?, location = ?,
                            description = ?, date_received = ?, date_label = ?, verification_url = ?, is_featured = ?, status = ? WHERE id = ?',
                    $vals
                );
            }

            // Attachments: drop the removed ones, drop the replaced types, update the kept ones, append the new ones
            $keepIds = array_column(array_filter($keepAtt, static fn (array $a): bool => !$a['remove']), 'id');
            if ($keepIds === []) {
                Database::execute('DELETE FROM achievement_attachments WHERE achievement_id = ?', [$id]);
            } else {
                $marks = implode(',', array_fill(0, count($keepIds), '?'));   // only "?" characters
                Database::execute("DELETE FROM achievement_attachments WHERE achievement_id = ? AND id NOT IN ($marks)", array_merge([$id], $keepIds));
            }
            foreach ($replaceTypes as $type) {
                Database::execute('DELETE FROM achievement_attachments WHERE achievement_id = ? AND attachment_type = ?', [$id, $type]);
            }

            $position = 0;
            foreach ($keepAtt as $att) {
                if ($att['remove']) {
                    continue;
                }
                $position++;
                Database::execute(
                    'UPDATE achievement_attachments SET caption = ?, is_public = ?, sort_order = ? WHERE id = ? AND achievement_id = ?',
                    [$att['caption'] !== '' ? $att['caption'] : null, $att['public'], $position, $att['id'], $id]
                );
            }
            foreach ($newAtt as $item) {
                $position++;
                Database::execute(
                    'INSERT INTO achievement_attachments (achievement_id, media_id, attachment_type, is_public, sort_order) VALUES (?, ?, ?, 1, ?)',
                    [$id, $item['media_id'], $item['type'], $position]
                );
            }

            return $id;
        });
    }

    /** @return string|null the title, or null if it did not exist */
    public static function setStatus(int $id, string $to): ?string
    {
        if (!in_array($to, self::STATUSES, true)) {
            return null;
        }
        $row = Database::fetchOne('SELECT title FROM achievements WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row === null) {
            return null;
        }
        Database::execute('UPDATE achievements SET status = ? WHERE id = ? AND deleted_at IS NULL', [$to, $id]);
        return (string) $row['title'];
    }

    /** @return array{featured:bool,title:string}|null */
    public static function toggleFeatured(int $id): ?array
    {
        if (Database::execute('UPDATE achievements SET is_featured = 1 - is_featured WHERE id = ? AND deleted_at IS NULL', [$id]) < 1) {
            return null;
        }
        $row = Database::fetchOne('SELECT title, is_featured FROM achievements WHERE id = ?', [$id]);
        return $row === null ? null : ['featured' => (int) $row['is_featured'] === 1, 'title' => (string) $row['title']];
    }

    /** Moves an achievement one place up or down among those with the same status and featured flag. */
    public static function move(int $id, string $direction): bool
    {
        if ($direction !== 'up' && $direction !== 'down') {
            return false;
        }

        return (bool) Database::transaction(static function () use ($id, $direction): bool {
            $row = Database::fetchOne('SELECT status, is_featured FROM achievements WHERE id = ? AND deleted_at IS NULL', [$id]);
            if ($row === null) {
                return false;
            }

            $ids = array_map('intval', array_column(Database::fetchAll(
                'SELECT id FROM achievements WHERE deleted_at IS NULL AND status = ? AND is_featured = ? ORDER BY sort_order, id FOR UPDATE',
                [$row['status'], (int) $row['is_featured']]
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
                Database::execute('UPDATE achievements SET sort_order = ? WHERE id = ?', [($position + 1) * 10, $rowId]);
            }
            return true;
        });
    }

    /** @return string|null the title, or null if it did not exist */
    public static function softDelete(int $id, ?int $adminId): ?string
    {
        $days = max(1, (int) config('app.trash_retention_days', 30));

        $title = Database::transaction(static function () use ($id, $adminId, $days): ?string {
            $row = Database::fetchOne('SELECT id, title FROM achievements WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
            if ($row === null) {
                return null;
            }

            Database::execute('UPDATE achievements SET deleted_at = NOW() WHERE id = ?', [$id]);
            Database::execute("DELETE FROM recycle_bin WHERE entity_type = 'achievement' AND entity_id = ?", [$id]);
            Database::execute(
                "INSERT INTO recycle_bin (entity_type, entity_id, title, deleted_by, purge_after)
                 VALUES ('achievement', ?, ?, ?, NOW() + INTERVAL $days DAY)",
                [$id, mb_substr((string) $row['title'], 0, 255), $adminId]
            );
            return (string) $row['title'];
        });

        return $title === null ? null : (string) $title;
    }
}