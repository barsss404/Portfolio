<?php
// includes/SkillsAdmin.php

declare(strict_types=1);

/**
 * Admin-side skills and skill categories: listing, validation, saving (with an optional icon image),
 * status, ordering, soft delete. The public site reads skills directly in includes/section-skills.php.
 */
final class SkillsAdmin
{
    public const STATUSES = ['draft', 'published', 'archived'];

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

    /**
     * Moves one row a place up or down inside a group. $table and $scope are fixed text, never user input.
     * @param array<int,mixed> $params
     */
    private static function shift(string $table, string $scope, array $params, int $id, string $direction): bool
    {
        if ($direction !== 'up' && $direction !== 'down') {
            return false;
        }

        return (bool) Database::transaction(static function () use ($table, $scope, $params, $id, $direction): bool {
            $ids = array_map('intval', array_column(
                Database::fetchAll("SELECT id FROM `$table` WHERE $scope ORDER BY sort_order, id FOR UPDATE", $params),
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
                Database::execute("UPDATE `$table` SET sort_order = ? WHERE id = ?", [($position + 1) * 10, $rowId]);
            }
            return true;
        });
    }

    /* ===================== Reading ===================== */

    /** @return array<int,array<string,mixed>> categories with skill counts */
    public static function categories(): array
    {
        return Database::fetchAll(
            'SELECT c.id, c.name, c.slug, c.sort_order, c.is_published,
                    (SELECT COUNT(*) FROM skills s WHERE s.category_id = c.id AND s.deleted_at IS NULL) AS skill_count,
                    (SELECT COUNT(*) FROM skills s WHERE s.category_id = c.id) AS all_count
               FROM skill_categories c ORDER BY c.sort_order, c.id'
        );
    }

    /** @return array<int,array<string,mixed>> every skill that is not in the recycle bin */
    public static function skills(): array
    {
        return Database::fetchAll(
            'SELECT s.id, s.name, s.slug, s.icon_class, s.icon_media_id, s.proficiency_note, s.is_featured, s.sort_order, s.status, s.category_id,
                    (SELECT COUNT(*) FROM project_skills ps WHERE ps.skill_id = s.id) AS project_count, ' . SkillIcon::SELECT . '
               FROM skills s
               LEFT JOIN skill_categories c ON c.id = s.category_id
               ' . SkillIcon::JOIN . '
              WHERE s.deleted_at IS NULL
              ORDER BY c.sort_order, c.id, s.sort_order, s.id'
        );
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT s.*, ' . SkillIcon::SELECT . ' FROM skills s ' . SkillIcon::JOIN . ' WHERE s.id = ? AND s.deleted_at IS NULL',
            [$id]
        );
    }

    public static function featuredCount(): int
    {
        return (int) Database::fetchValue("SELECT COUNT(*) FROM skills WHERE is_featured = 1 AND status = 'published' AND deleted_at IS NULL");
    }

    /* ===================== Skills ===================== */

    /**
     * Cleans and checks the submitted form. Nothing is saved here.
     * @param array<string,mixed> $in usually $_POST
     * @return array{fields:array<string,mixed>,errors:array<string,string>}
     */
    public static function validate(array $in, ?int $id): array
    {
        $errors = [];
        $f      = [];

        $f['name'] = self::oneLine($in['name'] ?? '');
        if (mb_strlen($f['name']) < 1 || mb_strlen($f['name']) > 100) {
            $errors['name'] = 'Enter a name (1 to 100 characters).';
        }

        $category = (int) ($in['category_id'] ?? 0);
        if ($category < 1 || (int) Database::fetchValue('SELECT COUNT(*) FROM skill_categories WHERE id = ?', [$category]) !== 1) {
            $errors['category_id'] = 'Choose a category.';
            $category = 0;
        }
        $f['category_id'] = $category;

        if (!isset($errors['name']) && (int) Database::fetchValue(
            'SELECT COUNT(*) FROM skills WHERE name = ? AND category_id <=> ? AND id <> ? AND deleted_at IS NULL',
            [$f['name'], $category > 0 ? $category : null, $id ?? 0]
        ) > 0) {
            $errors['name'] = 'This category already has a skill with that name.';
        }

        $icon = self::oneLine($in['icon_class'] ?? '');
        if ($icon !== '' && preg_match('/^[A-Za-z0-9 _-]{1,100}$/', $icon) !== 1) {
            $errors['icon_class'] = 'Use only letters, numbers, spaces, hyphens and underscores (example: devicon-python-plain).';
        }
        $f['icon_class'] = $icon !== '' ? $icon : null;

        $f['description'] = self::oneLine($in['description'] ?? '');
        if (mb_strlen($f['description']) > 500) {
            $errors['description'] = 'Keep the description under 500 characters.';
        }

        $f['proficiency_note'] = self::oneLine($in['proficiency_note'] ?? '');
        if (mb_strlen($f['proficiency_note']) > 120) {
            $errors['proficiency_note'] = 'Keep the note under 120 characters.';
        }

        $status = self::oneLine($in['status'] ?? 'published');
        if (!in_array($status, self::STATUSES, true)) {
            $errors['status'] = 'Choose a valid status.';
            $status = 'published';
        }
        $f['status']      = $status;
        $f['is_featured'] = empty($in['is_featured']) ? 0 : 1;
        $f['in_marquee']  = empty($in['in_marquee']) ? 0 : 1;

        // The slug is used in links (project filters), so an existing skill keeps its slug
        $existing  = $id !== null ? (string) Database::fetchValue('SELECT slug FROM skills WHERE id = ?', [$id]) : '';
        $f['slug'] = $existing !== '' ? $existing : Slug::unique('skills', $f['name'] !== '' ? $f['name'] : 'skill', null, 120);

        return ['fields' => $f, 'errors' => $errors];
    }

    /**
     * @param array<string,mixed> $f validated fields
     * @param int|null $iconMediaId a newly uploaded icon (media id); null keeps the current one
     * @param bool $clearIcon remove the current uploaded icon (ignored when a new one is given)
     * @return int the skill id
     */
    
    public static function save(?int $id, array $f, ?int $iconMediaId = null, bool $clearIcon = false): int
    {
        return (int) Database::transaction(static function () use ($id, $f, $iconMediaId, $clearIcon): int {
            $text    = static fn (mixed $v): ?string => ($v === '' || $v === null) ? null : (string) $v;
            $marquee = empty($f['in_marquee']) ? 0 : 1;

            if ($id === null) {
                $sort = (int) Database::fetchValue('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM skills WHERE category_id = ?', [$f['category_id']]);
                return Database::insert(
                    'INSERT INTO skills (category_id, name, slug, icon_class, icon_media_id, description, proficiency_note, is_featured, in_marquee, status, sort_order)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$f['category_id'], $f['name'], $f['slug'], $text($f['icon_class']), $iconMediaId, $text($f['description']), $text($f['proficiency_note']), $f['is_featured'], $marquee, $f['status'], $sort]
                );
            }

            $old = Database::fetchOne('SELECT category_id FROM skills WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
            if ($old === null) {
                throw new RuntimeException('Skill not found.');
            }

            $extra  = '';
            $params = [$f['category_id'], $f['name'], $text($f['icon_class']), $text($f['description']), $text($f['proficiency_note']), $f['is_featured'], $marquee, $f['status']];
            if ($iconMediaId !== null) {
                $extra   .= ', icon_media_id = ?';
                $params[] = $iconMediaId;
            } elseif ($clearIcon) {
                $extra .= ', icon_media_id = NULL';
            }
            if ((int) $old['category_id'] !== (int) $f['category_id']) {   // moved to another category: go to its end
                $extra   .= ', sort_order = ?';
                $params[] = (int) Database::fetchValue('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM skills WHERE category_id = ?', [$f['category_id']]);
            }
            $params[] = $id;

            Database::execute(
                "UPDATE skills SET category_id = ?, name = ?, icon_class = ?, description = ?, proficiency_note = ?, is_featured = ?, in_marquee = ?, status = ?$extra WHERE id = ?",
                $params
            );
            return $id;
        });
    }

    /** @return string|null the skill name, or null if it did not exist */
    public static function setStatus(int $id, string $to): ?string
    {
        if (!in_array($to, self::STATUSES, true)) {
            return null;
        }
        $row = Database::fetchOne('SELECT name FROM skills WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row === null) {
            return null;
        }
        Database::execute('UPDATE skills SET status = ? WHERE id = ? AND deleted_at IS NULL', [$to, $id]);
        return (string) $row['name'];
    }

    /** @return array{featured:bool,name:string}|null */
    public static function toggleFeatured(int $id): ?array
    {
        if (Database::execute('UPDATE skills SET is_featured = 1 - is_featured WHERE id = ? AND deleted_at IS NULL', [$id]) < 1) {
            return null;
        }
        $row = Database::fetchOne('SELECT name, is_featured FROM skills WHERE id = ?', [$id]);
        return $row === null ? null : ['featured' => (int) $row['is_featured'] === 1, 'name' => (string) $row['name']];
    }

    /** Moves a skill one place up or down inside its category. */
    public static function move(int $id, string $direction): bool
    {
        $row = Database::fetchOne('SELECT category_id FROM skills WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row === null) {
            return false;
        }
        return self::shift('skills', 'deleted_at IS NULL AND category_id <=> ?', [$row['category_id'] !== null ? (int) $row['category_id'] : null], $id, $direction);
    }

    /**
     * Soft delete into the recycle bin (restorable for the retention period).
     * @return string|null the skill name, or null if it did not exist
     */
    public static function softDelete(int $id, ?int $adminId): ?string
    {
        $days = max(1, (int) config('app.trash_retention_days', 30));

        $name = Database::transaction(static function () use ($id, $adminId, $days): ?string {
            $skill = Database::fetchOne('SELECT id, name FROM skills WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
            if ($skill === null) {
                return null;
            }

            Database::execute('UPDATE skills SET deleted_at = NOW() WHERE id = ?', [$id]);
            Database::execute("DELETE FROM recycle_bin WHERE entity_type = 'skill' AND entity_id = ?", [$id]);
            Database::execute(
                "INSERT INTO recycle_bin (entity_type, entity_id, title, deleted_by, purge_after)
                 VALUES ('skill', ?, ?, ?, NOW() + INTERVAL $days DAY)",
                [$id, mb_substr((string) $skill['name'], 0, 255), $adminId]
            );
            return (string) $skill['name'];
        });

        return $name === null ? null : (string) $name;
    }

    /* ===================== Categories ===================== */

    /** @return string|null an error message, or null on success */
    public static function addCategory(string $name): ?string
    {
        $name = self::oneLine($name);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            return 'Enter a category name (2 to 100 characters).';
        }
        if ((int) Database::fetchValue('SELECT COUNT(*) FROM skill_categories WHERE name = ?', [$name]) > 0) {
            return 'A category named “' . $name . '” already exists.';
        }

        $next = (int) Database::fetchValue('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM skill_categories');
        Database::execute(
            'INSERT INTO skill_categories (name, slug, sort_order) VALUES (?, ?, ?)',
            [$name, Slug::unique('skill_categories', $name, null, 120), $next]
        );
        return null;
    }

    /** @return string|null an error message, or null on success */
    public static function renameCategory(int $id, string $name): ?string
    {
        $name = self::oneLine($name);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            return 'Enter a category name (2 to 100 characters).';
        }
        if ((int) Database::fetchValue('SELECT COUNT(*) FROM skill_categories WHERE id = ?', [$id]) === 0) {
            return 'That category no longer exists.';
        }
        if ((int) Database::fetchValue('SELECT COUNT(*) FROM skill_categories WHERE name = ? AND id <> ?', [$name, $id]) > 0) {
            return 'A category named “' . $name . '” already exists.';
        }

        Database::execute('UPDATE skill_categories SET name = ? WHERE id = ?', [$name, $id]);   // the slug stays
        return null;
    }

    public static function toggleCategory(int $id): bool
    {
        return Database::execute('UPDATE skill_categories SET is_published = 1 - is_published WHERE id = ?', [$id]) > 0;
    }

    public static function moveCategory(int $id, string $direction): bool
    {
        return self::shift('skill_categories', '1 = 1', [], $id, $direction);
    }

    /** @return string|null an error message, or null on success */
    public static function deleteCategory(int $id): ?string
    {
        $row = Database::fetchOne('SELECT id, name FROM skill_categories WHERE id = ?', [$id]);
        if ($row === null) {
            return 'That category no longer exists.';
        }

        $used = (int) Database::fetchValue('SELECT COUNT(*) FROM skills WHERE category_id = ?', [$id]);
        if ($used > 0) {
            return '“' . $row['name'] . '” still has ' . $used . ' skill' . ($used === 1 ? '' : 's') . ' (including the recycle bin). Move them to another category first.';
        }

        Database::execute('DELETE FROM skill_categories WHERE id = ?', [$id]);
        return null;
    }
}