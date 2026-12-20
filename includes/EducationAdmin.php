<?php
// includes/EducationAdmin.php

declare(strict_types=1);

/**
 * Admin-side education entries: listing, validation, saving, status, ordering, soft delete.
 * The public site reads them directly in includes/section-education.php.
 */
final class EducationAdmin
{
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

    private static function text(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/[^\P{C}\n]+/u', '', $value) ?? '';
        return trim((string) preg_replace('/\n{3,}/', "\n\n", $value));
    }

    /** @return array<int,array<string,mixed>> */
    public static function all(): array
    {
        return Database::fetchAll(
            'SELECT id, institution, program, level, location, start_label, end_label, status_label, status, sort_order
               FROM education WHERE deleted_at IS NULL ORDER BY sort_order, id'
        );
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM education WHERE id = ? AND deleted_at IS NULL', [$id]);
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

        $f['institution'] = self::oneLine($in['institution'] ?? '');
        if (mb_strlen($f['institution']) < 2 || mb_strlen($f['institution']) > 200) {
            $errors['institution'] = 'Enter the school name (2 to 200 characters).';
        }

        foreach (['program' => 200, 'level' => 80, 'location' => 160, 'start_label' => 60, 'end_label' => 60, 'status_label' => 80] as $key => $max) {
            $f[$key] = self::oneLine($in[$key] ?? '');
            if (mb_strlen($f[$key]) > $max) {
                $errors[$key] = 'Use at most ' . $max . ' characters.';
            }
        }

        $f['description'] = self::text($in['description'] ?? '');
        if (mb_strlen($f['description']) > 2000) {
            $errors['description'] = 'The description is too long (maximum 2000 characters).';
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
     * @return int the entry id
     */
    public static function save(?int $id, array $f): int
    {
        return (int) Database::transaction(static function () use ($id, $f): int {
            $text = static fn (mixed $v): ?string => ($v === '' || $v === null) ? null : (string) $v;
            $vals = [
                $f['institution'], $text($f['program']), $text($f['level']), $text($f['location']),
                $text($f['start_label']), $text($f['end_label']), $text($f['status_label']), $text($f['description']), $f['status'],
            ];

            if ($id === null) {
                $vals[] = (int) Database::fetchValue('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM education');
                return Database::insert(
                    'INSERT INTO education (institution, program, level, location, start_label, end_label, status_label, description, status, sort_order)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    $vals
                );
            }

            if (Database::fetchValue('SELECT id FROM education WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]) === null) {
                throw new RuntimeException('Education entry not found.');
            }
            $vals[] = $id;
            Database::execute(
                'UPDATE education SET institution = ?, program = ?, level = ?, location = ?, start_label = ?, end_label = ?,
                        status_label = ?, description = ?, status = ? WHERE id = ?',
                $vals
            );
            return $id;
        });
    }

    /** @return string|null the institution name, or null if it did not exist */
    public static function setStatus(int $id, string $to): ?string
    {
        if (!in_array($to, self::STATUSES, true)) {
            return null;
        }
        $row = Database::fetchOne('SELECT institution FROM education WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row === null) {
            return null;
        }
        Database::execute('UPDATE education SET status = ? WHERE id = ? AND deleted_at IS NULL', [$to, $id]);
        return (string) $row['institution'];
    }

    public static function move(int $id, string $direction): bool
    {
        if ($direction !== 'up' && $direction !== 'down') {
            return false;
        }

        return (bool) Database::transaction(static function () use ($id, $direction): bool {
            $ids = array_map('intval', array_column(
                Database::fetchAll('SELECT id FROM education WHERE deleted_at IS NULL ORDER BY sort_order, id FOR UPDATE'),
                'id'
            ));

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
                Database::execute('UPDATE education SET sort_order = ? WHERE id = ?', [($position + 1) * 10, $rowId]);
            }
            return true;
        });
    }

    /** @return string|null the institution name, or null if it did not exist */
    public static function softDelete(int $id, ?int $adminId): ?string
    {
        $days = max(1, (int) config('app.trash_retention_days', 30));

        $name = Database::transaction(static function () use ($id, $adminId, $days): ?string {
            $row = Database::fetchOne('SELECT id, institution FROM education WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
            if ($row === null) {
                return null;
            }

            Database::execute('UPDATE education SET deleted_at = NOW() WHERE id = ?', [$id]);
            Database::execute("DELETE FROM recycle_bin WHERE entity_type = 'education' AND entity_id = ?", [$id]);
            Database::execute(
                "INSERT INTO recycle_bin (entity_type, entity_id, title, deleted_by, purge_after)
                 VALUES ('education', ?, ?, ?, NOW() + INTERVAL $days DAY)",
                [$id, mb_substr((string) $row['institution'], 0, 255), $adminId]
            );
            return (string) $row['institution'];
        });

        return $name === null ? null : (string) $name;
    }
}