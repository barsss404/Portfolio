<?php
// includes/Taxonomy.php

declare(strict_types=1);

/**
 * Category management for two sets:
 *   'project'     -> project_categories    (kind "type" = Web Application..., kind "origin" = Client Project...)
 *   'achievement' -> achievement_categories
 * Skill categories are managed together with skills in the Skills module.
 */
final class Taxonomy
{
    private const SETS = [
        'project'     => ['table' => 'project_categories',     'name_max' => 80,  'slug_max' => 100],
        'achievement' => ['table' => 'achievement_categories', 'name_max' => 100, 'slug_max' => 120],
    ];

    /** Slugs the public website relies on. They can be renamed but never deleted. */
    private const PROTECTED = ['hackathon', 'competition-award', 'certification', 'technical-training'];

    private function __construct() {}

    /** @return array{table:string,name_max:int,slug_max:int} */
    private static function cfg(string $set): array
    {
        if (!isset(self::SETS[$set])) {
            throw new InvalidArgumentException('Unknown category set.');
        }
        return self::SETS[$set];
    }

    public static function isProtected(string $slug): bool
    {
        return in_array($slug, self::PROTECTED, true);
    }

    private static function cleanName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name) ?? '';
        return trim((string) preg_replace('/\s{2,}/u', ' ', $name));
    }

    /** @return array<int,array<string,mixed>> rows with used_count */
    public static function rows(string $set): array
    {
        self::cfg($set);

        if ($set === 'project') {
            return Database::fetchAll(
                'SELECT c.id, c.kind, c.name, c.slug, c.sort_order, c.is_active,
                        (SELECT COUNT(*) FROM projects p WHERE p.category_id = c.id OR p.origin_id = c.id) AS used_count
                   FROM project_categories c ORDER BY c.kind, c.sort_order, c.id'
            );
        }

        return Database::fetchAll(
            'SELECT c.id, c.name, c.slug, c.sort_order,
                    (SELECT COUNT(*) FROM achievements a WHERE a.category_id = c.id) AS used_count
               FROM achievement_categories c ORDER BY c.sort_order, c.id'
        );
    }

    /** @return string|null an error message, or null on success */
    public static function add(string $set, string $name, string $kind = 'type'): ?string
    {
        $cfg  = self::cfg($set);
        $name = self::cleanName($name);

        if (mb_strlen($name) < 2 || mb_strlen($name) > $cfg['name_max']) {
            return 'Enter a name (2 to ' . $cfg['name_max'] . ' characters).';
        }

        if ($set === 'project') {
            if ($kind !== 'type' && $kind !== 'origin') {
                return 'Choose a valid kind.';
            }
            $dup  = (int) Database::fetchValue('SELECT COUNT(*) FROM project_categories WHERE kind = ? AND name = ?', [$kind, $name]);
            $next = (int) Database::fetchValue('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM project_categories WHERE kind = ?', [$kind]);
        } else {
            $dup  = (int) Database::fetchValue('SELECT COUNT(*) FROM achievement_categories WHERE name = ?', [$name]);
            $next = (int) Database::fetchValue('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM achievement_categories');
        }
        if ($dup > 0) {
            return 'A category named “' . $name . '” already exists.';
        }

        $slug = Slug::unique($cfg['table'], $name, null, $cfg['slug_max']);

        if ($set === 'project') {
            Database::execute('INSERT INTO project_categories (kind, name, slug, sort_order) VALUES (?, ?, ?, ?)', [$kind, $name, $slug, $next]);
        } else {
            Database::execute('INSERT INTO achievement_categories (name, slug, sort_order) VALUES (?, ?, ?)', [$name, $slug, $next]);
        }
        return null;
    }

    /** @return string|null an error message, or null on success */
    public static function rename(string $set, int $id, string $name): ?string
    {
        $cfg  = self::cfg($set);
        $name = self::cleanName($name);

        if (mb_strlen($name) < 2 || mb_strlen($name) > $cfg['name_max']) {
            return 'Enter a name (2 to ' . $cfg['name_max'] . ' characters).';
        }

        $table = $cfg['table'];
        $row   = Database::fetchOne("SELECT id" . ($set === 'project' ? ', kind' : '') . " FROM `$table` WHERE id = ?", [$id]);
        if ($row === null) {
            return 'That category no longer exists.';
        }

        $dup = $set === 'project'
            ? (int) Database::fetchValue("SELECT COUNT(*) FROM `$table` WHERE kind = ? AND name = ? AND id <> ?", [$row['kind'], $name, $id])
            : (int) Database::fetchValue("SELECT COUNT(*) FROM `$table` WHERE name = ? AND id <> ?", [$name, $id]);
        if ($dup > 0) {
            return 'A category named “' . $name . '” already exists.';
        }

        Database::execute("UPDATE `$table` SET name = ? WHERE id = ?", [$name, $id]);   // the slug stays, so links and filters keep working
        return null;
    }

    /** Project categories only: inactive ones are hidden from the project form (existing projects keep them). */
    public static function toggleActive(int $id): bool
    {
        return Database::execute('UPDATE project_categories SET is_active = 1 - is_active WHERE id = ?', [$id]) > 0;
    }

    public static function move(string $set, int $id, string $direction): bool
    {
        $cfg = self::cfg($set);
        if ($direction !== 'up' && $direction !== 'down') {
            return false;
        }
        $table = $cfg['table'];

        return (bool) Database::transaction(static function () use ($set, $table, $id, $direction): bool {
            $row = Database::fetchOne("SELECT id" . ($set === 'project' ? ', kind' : '') . " FROM `$table` WHERE id = ?", [$id]);
            if ($row === null) {
                return false;
            }

            $ids = array_map('intval', array_column(
                $set === 'project'
                    ? Database::fetchAll("SELECT id FROM `$table` WHERE kind = ? ORDER BY sort_order, id FOR UPDATE", [$row['kind']])
                    : Database::fetchAll("SELECT id FROM `$table` ORDER BY sort_order, id FOR UPDATE"),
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
            foreach ($ids as $position => $categoryId) {
                Database::execute("UPDATE `$table` SET sort_order = ? WHERE id = ?", [($position + 1) * 10, $categoryId]);
            }
            return true;
        });
    }

    /** @return string|null an error message, or null on success */
    public static function delete(string $set, int $id): ?string
    {
        $cfg   = self::cfg($set);
        $table = $cfg['table'];
        $row   = Database::fetchOne("SELECT id, name, slug FROM `$table` WHERE id = ?", [$id]);

        if ($row === null) {
            return 'That category no longer exists.';
        }
        if ($set === 'achievement' && self::isProtected((string) $row['slug'])) {
            return '“' . $row['name'] . '” is used by the website itself and cannot be deleted. You can rename it.';
        }

        $used = $set === 'project'
            ? (int) Database::fetchValue('SELECT COUNT(*) FROM projects WHERE category_id = ? OR origin_id = ?', [$id, $id])
            : (int) Database::fetchValue('SELECT COUNT(*) FROM achievements WHERE category_id = ?', [$id]);
        if ($used > 0) {
            return '“' . $row['name'] . '” is used by ' . $used . ' item' . ($used === 1 ? '' : 's') . ' (including the recycle bin). Move them to another category first.';
        }

        Database::execute("DELETE FROM `$table` WHERE id = ?", [$id]);
        return null;
    }
}