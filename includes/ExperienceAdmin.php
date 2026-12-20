<?php
// includes/ExperienceAdmin.php

declare(strict_types=1);

/**
 * Admin-side experience entries (employment + freelance) and their highlights.
 * The public site reads them directly in includes/section-experience.php.
 */
final class ExperienceAdmin
{
    public const TYPES = [
        'employment' => 'Employment',
        'freelance'  => 'Freelance',
    ];

    public const STATUSES = ['draft', 'published', 'archived'];

    public const MAX_HIGHLIGHTS = 10;

    private function __construct() {}

    /* ===================== Text cleaning ===================== */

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

    /** @return array<int,array<string,mixed>> entries not in the recycle bin, grouped order: type, then position */
    public static function all(): array
    {
        return Database::fetchAll(
            'SELECT e.id, e.entry_type, e.position_title, e.organization, e.employment_type, e.location, e.date_label,
                    e.is_current, e.status, e.sort_order,
                    (SELECT COUNT(*) FROM experience_highlights h WHERE h.experience_id = e.id) AS highlight_count
               FROM experiences e
              WHERE e.deleted_at IS NULL
              ORDER BY e.entry_type, e.sort_order, e.id'
        );
    }

    /** @return array<string,mixed>|null the entry with its highlights (list of strings) */
    public static function find(int $id): ?array
    {
        $row = Database::fetchOne('SELECT * FROM experiences WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row === null) {
            return null;
        }
        $row['highlights'] = array_map('strval', array_column(
            Database::fetchAll('SELECT body FROM experience_highlights WHERE experience_id = ? ORDER BY sort_order, id', [$id]),
            'body'
        ));
        return $row;
    }

    /* ===================== Validation ===================== */

    /**
     * Cleans and checks the submitted form. Nothing is saved here.
     * @param array<string,mixed> $in usually $_POST
     * @return array{fields:array<string,mixed>,errors:array<string,string>,highlights:array<int,string>}
     */
    public static function validate(array $in): array
    {
        $errors = [];
        $f      = [];

        $type = self::oneLine($in['entry_type'] ?? 'employment');
        if (!isset(self::TYPES[$type])) {
            $errors['entry_type'] = 'Choose a valid type.';
            $type = 'employment';
        }
        $f['entry_type'] = $type;

        $f['position_title'] = self::oneLine($in['position_title'] ?? '');
        if (mb_strlen($f['position_title']) < 2 || mb_strlen($f['position_title']) > 160) {
            $errors['position_title'] = 'Enter a position title (2 to 160 characters).';
        }

        foreach (['organization' => 200, 'employment_type' => 80, 'location' => 160, 'date_label' => 80] as $key => $max) {
            $f[$key] = self::oneLine($in[$key] ?? '');
            if (mb_strlen($f[$key]) > $max) {
                $errors[$key] = 'Use at most ' . $max . ' characters.';
            }
        }

        $f['summary'] = self::text($in['summary'] ?? '');
        if (mb_strlen($f['summary']) > 2000) {
            $errors['summary'] = 'The summary is too long (maximum 2000 characters).';
        }

        $status = self::oneLine($in['status'] ?? 'published');
        if (!in_array($status, self::STATUSES, true)) {
            $errors['status'] = 'Choose a valid status.';
            $status = 'published';
        }
        $f['status']     = $status;
        $f['is_current'] = empty($in['is_current']) ? 0 : 1;

        // Highlights: one per line, leading bullets removed
        $raw                  = self::text($in['highlights'] ?? '');
        $f['highlights_text'] = $raw;
        $highlights           = [];
        foreach (preg_split('/\n/', $raw) ?: [] as $line) {
            $line = self::oneLine((string) preg_replace('/^\s*[-•*]\s+/u', '', $line));
            if ($line === '') {
                continue;
            }
            if (mb_strlen($line) > 400) {
                $errors['highlights'] = 'Each highlight can have at most 400 characters (one highlight per line).';
            }
            $highlights[] = $line;
        }
        if (count($highlights) > self::MAX_HIGHLIGHTS) {
            $errors['highlights'] = 'You can add up to ' . self::MAX_HIGHLIGHTS . ' highlights.';
        }

        return ['fields' => $f, 'errors' => $errors, 'highlights' => $highlights];
    }

    /* ===================== Writing ===================== */

    /**
     * Creates or updates an entry and replaces its highlights in ONE transaction.
     * @param array<string,mixed> $f validated fields
     * @param array<int,string> $highlights
     * @return int the entry id
     */
    public static function save(?int $id, array $f, array $highlights): int
    {
        return (int) Database::transaction(static function () use ($id, $f, $highlights): int {
            $text = static fn (mixed $v): ?string => ($v === '' || $v === null) ? null : (string) $v;

            if ($id === null) {
                $sort = (int) Database::fetchValue('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM experiences WHERE entry_type = ?', [$f['entry_type']]);
                $id   = Database::insert(
                    'INSERT INTO experiences (entry_type, position_title, organization, employment_type, location, date_label, is_current, summary, status, sort_order)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $f['entry_type'], $f['position_title'], $text($f['organization']), $text($f['employment_type']), $text($f['location']),
                        $text($f['date_label']), $f['is_current'], $text($f['summary']), $f['status'], $sort,
                    ]
                );
            } else {
                $old = Database::fetchOne('SELECT entry_type FROM experiences WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
                if ($old === null) {
                    throw new RuntimeException('Experience entry not found.');
                }

                $params  = [
                    $f['entry_type'], $f['position_title'], $text($f['organization']), $text($f['employment_type']), $text($f['location']),
                    $text($f['date_label']), $f['is_current'], $text($f['summary']), $f['status'],
                ];
                $sortSql = '';
                if ($old['entry_type'] !== $f['entry_type']) {   // moved to the other list: go to its end
                    $sortSql  = ', sort_order = ?';
                    $params[] = (int) Database::fetchValue('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM experiences WHERE entry_type = ?', [$f['entry_type']]);
                }
                $params[] = $id;

                Database::execute(
                    "UPDATE experiences SET entry_type = ?, position_title = ?, organization = ?, employment_type = ?, location = ?,
                            date_label = ?, is_current = ?, summary = ?, status = ?$sortSql WHERE id = ?",
                    $params
                );
            }

            Database::execute('DELETE FROM experience_highlights WHERE experience_id = ?', [$id]);
            foreach (array_values($highlights) as $position => $body) {
                Database::execute(
                    'INSERT INTO experience_highlights (experience_id, body, sort_order) VALUES (?, ?, ?)',
                    [$id, $body, $position + 1]
                );
            }

            return $id;
        });
    }

    /** @return string|null the position title, or null if it did not exist */
    public static function setStatus(int $id, string $to): ?string
    {
        if (!in_array($to, self::STATUSES, true)) {
            return null;
        }
        $row = Database::fetchOne('SELECT position_title FROM experiences WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row === null) {
            return null;
        }
        Database::execute('UPDATE experiences SET status = ? WHERE id = ? AND deleted_at IS NULL', [$to, $id]);
        return (string) $row['position_title'];
    }

    /** Moves an entry one place up or down inside its own list (employment or freelance). */
    public static function move(int $id, string $direction): bool
    {
        if ($direction !== 'up' && $direction !== 'down') {
            return false;
        }

        return (bool) Database::transaction(static function () use ($id, $direction): bool {
            $row = Database::fetchOne('SELECT entry_type FROM experiences WHERE id = ? AND deleted_at IS NULL', [$id]);
            if ($row === null) {
                return false;
            }

            $ids = array_map('intval', array_column(Database::fetchAll(
                'SELECT id FROM experiences WHERE deleted_at IS NULL AND entry_type = ? ORDER BY sort_order, id FOR UPDATE',
                [$row['entry_type']]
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
            foreach ($ids as $position => $entryId) {
                Database::execute('UPDATE experiences SET sort_order = ? WHERE id = ?', [($position + 1) * 10, $entryId]);
            }
            return true;
        });
    }

    /**
     * Soft delete into the recycle bin (restorable for the retention period).
     * @return string|null the position title, or null if it did not exist
     */
    public static function softDelete(int $id, ?int $adminId): ?string
    {
        $days = max(1, (int) config('app.trash_retention_days', 30));

        $title = Database::transaction(static function () use ($id, $adminId, $days): ?string {
            $row = Database::fetchOne('SELECT id, position_title FROM experiences WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
            if ($row === null) {
                return null;
            }

            Database::execute('UPDATE experiences SET deleted_at = NOW() WHERE id = ?', [$id]);
            Database::execute("DELETE FROM recycle_bin WHERE entity_type = 'experience' AND entity_id = ?", [$id]);
            Database::execute(
                "INSERT INTO recycle_bin (entity_type, entity_id, title, deleted_by, purge_after)
                 VALUES ('experience', ?, ?, ?, NOW() + INTERVAL $days DAY)",
                [$id, mb_substr((string) $row['position_title'], 0, 255), $adminId]
            );
            return (string) $row['position_title'];
        });

        return $title === null ? null : (string) $title;
    }
}