<?php
// includes/ProjectsAdmin.php

declare(strict_types=1);

/**
 * Admin-side data access for projects: listing, validation, saving, status changes,
 * ordering and soft delete. The public site reads through the Project class instead.
 */
final class ProjectsAdmin
{
    public const STATUSES = ['draft', 'published', 'archived'];

    public const PROGRESS = [
        'planning'    => 'Planning',
        'in_progress' => 'In progress',
        'completed'   => 'Completed',
        'maintained'  => 'Maintained',
        'on_hold'     => 'On hold',
    ];

    public const LINK_TYPES = [
        'live'     => 'Live demo',
        'github'   => 'Source code',
        'download' => 'Download',
        'demo'     => 'Demo / video',
        'docs'     => 'Documentation',
        'other'    => 'Other',
    ];

    public const CASE_FIELDS = [
        'overview'            => 'Overview',
        'problem'             => 'The problem',
        'solution'            => 'The solution',
        'responsibilities'    => 'My responsibilities',
        'development_process' => 'Development process',
        'outcomes'            => 'Outcomes',
    ];

    public const MAX_LINKS     = 10;
    public const MAX_NEW_SHOTS = 8;

    /** Columns written straight from the validated form (order matters for the SQL). */
    private const COLS = [
        'title', 'slug', 'summary', 'overview', 'problem', 'solution', 'responsibilities', 'development_process',
        'outcomes', 'category_id', 'origin_id', 'platform', 'progress_status', 'client_name', 'is_confidential',
        'project_date_label', 'live_url', 'github_url', 'is_featured', 'status',
    ];

    /** Columns that must never be stored as NULL. */
    private const REQUIRED_COLS = ['title', 'slug', 'progress_status', 'status', 'is_confidential', 'is_featured'];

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

    /** Only http(s) web addresses are ever stored or linked. */
    public static function cleanUrl(string $url): ?string
    {
        $url = trim($url);
        return preg_match('#^https?://[^\s<>"\']+$#i', $url) === 1 ? $url : null;
    }

    /* ===================== Reading ===================== */

    /** @return array{total:int,published:int,draft:int,archived:int} */
    public static function counts(): array
    {
        $row = Database::fetchOne(
            "SELECT COUNT(*) AS total, SUM(status = 'published') AS published,
                    SUM(status = 'draft') AS draft, SUM(status = 'archived') AS archived
               FROM projects WHERE deleted_at IS NULL"
        );
        return [
            'total'     => (int) ($row['total'] ?? 0),
            'published' => (int) ($row['published'] ?? 0),
            'draft'     => (int) ($row['draft'] ?? 0),
            'archived'  => (int) ($row['archived'] ?? 0),
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public static function list(string $q, string $status, int $typeId): array
    {
        $where  = ['p.deleted_at IS NULL'];
        $params = [];

        if (in_array($status, self::STATUSES, true)) {
            $where[]  = 'p.status = ?';
            $params[] = $status;
        }
        if ($typeId > 0) {
            $where[]  = 'p.category_id = ?';
            $params[] = $typeId;
        }
        if ($q !== '') {
            $like     = '%' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], $q) . '%';
            $where[]  = "(p.title LIKE ? ESCAPE '|' OR p.summary LIKE ? ESCAPE '|' OR p.slug LIKE ? ESCAPE '|')";
            array_push($params, $like, $like, $like);
        }

        return Database::fetchAll(
            "SELECT p.id, p.title, p.slug, p.summary, p.status, p.is_featured, p.progress_status, p.sort_order,
                    p.updated_at, p.published_at, c.name AS type_name,
                    m.stored_name AS thumb_name, m.folder AS thumb_folder, m.visibility AS thumb_visibility,
                    (SELECT COUNT(*) FROM project_skills ps WHERE ps.project_id = p.id) AS skill_count,
                    (SELECT COUNT(*) FROM project_images pi WHERE pi.project_id = p.id) AS image_count
               FROM projects p
               LEFT JOIN project_categories c ON c.id = p.category_id
               LEFT JOIN media m ON m.id = p.thumbnail_media_id AND m.deleted_at IS NULL
              WHERE " . implode(' AND ', $where) . '
              ORDER BY p.is_featured DESC, p.sort_order, p.id',
            $params
        );
    }

    /** @return array<string,mixed>|null the project with skill_ids, links and images */
    public static function find(int $id): ?array
    {
        $project = Database::fetchOne(
            'SELECT p.*, m.stored_name AS thumb_name, m.folder AS thumb_folder, m.visibility AS thumb_visibility
               FROM projects p
               LEFT JOIN media m ON m.id = p.thumbnail_media_id AND m.deleted_at IS NULL
              WHERE p.id = ? AND p.deleted_at IS NULL',
            [$id]
        );
        if ($project === null) {
            return null;
        }

        $project['skill_ids'] = array_map('intval', array_column(
            Database::fetchAll('SELECT skill_id FROM project_skills WHERE project_id = ?', [$id]),
            'skill_id'
        ));
        $project['links'] = Database::fetchAll(
            'SELECT label, url, link_type AS type FROM project_links WHERE project_id = ? ORDER BY sort_order, id',
            [$id]
        );
        $project['images'] = Database::fetchAll(
            'SELECT pi.id, pi.caption, pi.sort_order, m.stored_name, m.folder, m.visibility
               FROM project_images pi
               JOIN media m ON m.id = pi.media_id
              WHERE pi.project_id = ?
              ORDER BY pi.sort_order, pi.id',
            [$id]
        );

        return $project;
    }

    /** @return array<int,array{id:int|string,name:string}> active categories of one kind (plus the one currently selected) */
    public static function categories(string $kind, int $includeId = 0): array
    {
        return Database::fetchAll(
            'SELECT id, name FROM project_categories WHERE kind = ? AND (is_active = 1 OR id = ?) ORDER BY sort_order, id',
            [$kind, $includeId]
        );
    }

    /** @return array<string,array<int,array<string,mixed>>> category name => skills */
    public static function skillGroups(): array
    {
        $groups = [];
        foreach (Database::fetchAll(
            "SELECT s.id, s.name, s.icon_class, COALESCE(c.name, 'Other') AS cat
               FROM skills s
               LEFT JOIN skill_categories c ON c.id = s.category_id
              WHERE s.deleted_at IS NULL AND s.status <> 'archived'
              ORDER BY c.sort_order, c.id, s.sort_order, s.id"
        ) as $row) {
            $groups[(string) $row['cat']][] = $row;
        }
        return $groups;
    }

    /** @param array<int,int> $ids @return array<int,int> only ids that really exist */
    private static function existingSkillIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));   // only "?" characters
        return array_map('intval', array_column(
            Database::fetchAll("SELECT id FROM skills WHERE id IN ($marks) AND deleted_at IS NULL", array_values($ids)),
            'id'
        ));
    }

    /* ===================== Validation ===================== */

    /**
     * Cleans and checks the submitted form. Nothing is saved here.
     * @param array<string,mixed> $in usually $_POST
     * @return array{fields:array<string,mixed>,errors:array<string,string>,skills:array<int,int>,links:array<int,array{label:string,url:string,type:string}>}
     */
    public static function validate(array $in, ?int $id): array
    {
        $errors = [];
        $f      = [];

        $f['title'] = self::oneLine($in['title'] ?? '');
        if (mb_strlen($f['title']) < 2 || mb_strlen($f['title']) > 200) {
            $errors['title'] = 'Enter a title (2 to 200 characters).';
        }

        $f['summary'] = self::oneLine($in['summary'] ?? '');
        if (mb_strlen($f['summary']) > 400) {
            $errors['summary'] = 'Keep the summary under 400 characters.';
        }

        foreach (self::CASE_FIELDS as $key => $label) {
            $f[$key] = self::text($in[$key] ?? '');
            if (mb_strlen($f[$key]) > 8000) {
                $errors[$key] = $label . ' is too long (maximum 8000 characters).';
            }
        }

        foreach (['platform' => 120, 'client_name' => 160, 'project_date_label' => 80] as $key => $max) {
            $f[$key] = self::oneLine($in[$key] ?? '');
            if (mb_strlen($f[$key]) > $max) {
                $errors[$key] = 'Use at most ' . $max . ' characters.';
            }
        }

        $progress = self::oneLine($in['progress_status'] ?? 'completed');
        if (!isset(self::PROGRESS[$progress])) {
            $errors['progress_status'] = 'Choose a valid progress status.';
            $progress = 'completed';
        }
        $f['progress_status'] = $progress;

        $status = self::oneLine($in['status'] ?? 'draft');
        if (!in_array($status, self::STATUSES, true)) {
            $errors['status'] = 'Choose a valid status.';
            $status = 'draft';
        }
        $f['status']          = $status;
        $f['is_confidential'] = empty($in['is_confidential']) ? 0 : 1;
        $f['is_featured']     = empty($in['is_featured']) ? 0 : 1;

        foreach (['category_id' => 'type', 'origin_id' => 'origin'] as $field => $kind) {
            $raw        = (int) ($in[$field] ?? 0);
            $f[$field]  = null;
            if ($raw > 0) {
                $exists = (int) Database::fetchValue('SELECT COUNT(*) FROM project_categories WHERE id = ? AND kind = ?', [$raw, $kind]);
                if ($exists === 1) {
                    $f[$field] = $raw;
                } else {
                    $errors[$field] = 'Choose a valid option.';
                }
            }
        }

        foreach (['live_url', 'github_url'] as $key) {
            $raw       = self::oneLine($in[$key] ?? '');
            $f[$key]   = $raw === '' ? null : $raw;
            if ($raw !== '' && (self::cleanUrl($raw) === null || mb_strlen($raw) > 500)) {
                $errors[$key] = 'Enter a full web address starting with http:// or https://';
            }
        }

        // Extra links (repeatable rows)
        $labels = is_array($in['link_label'] ?? null) ? array_values($in['link_label']) : [];
        $urls   = is_array($in['link_url'] ?? null) ? array_values($in['link_url']) : [];
        $types  = is_array($in['link_type'] ?? null) ? array_values($in['link_type']) : [];
        $links  = [];

        for ($i = 0, $n = min(max(count($labels), count($urls)), self::MAX_LINKS + 5); $i < $n; $i++) {
            $label = self::oneLine($labels[$i] ?? '');
            $url   = self::oneLine($urls[$i] ?? '');
            $type  = is_string($types[$i] ?? null) ? (string) $types[$i] : 'other';
            if (!isset(self::LINK_TYPES[$type])) {
                $type = 'other';
            }
            if ($label === '' && $url === '') {
                continue;
            }
            if (self::cleanUrl($url) === null || mb_strlen($url) > 500) {
                $errors['links'] = 'Every extra link needs a full web address starting with http:// or https://';
            }
            if (mb_strlen($label) > 80) {
                $errors['links'] = 'Link labels can be at most 80 characters.';
            }
            $links[] = ['label' => $label !== '' ? $label : self::LINK_TYPES[$type], 'url' => $url, 'type' => $type];
        }
        if (count($links) > self::MAX_LINKS) {
            $errors['links'] = 'You can add up to ' . self::MAX_LINKS . ' extra links.';
        }

        // Technologies
        $ids = [];
        foreach ((array) ($in['skills'] ?? []) as $value) {
            $number = (int) $value;
            if ($number > 0) {
                $ids[$number] = $number;
            }
        }
        $skills = self::existingSkillIds(array_values($ids));

        if ($status === 'published' && $f['summary'] === '') {
            $errors['summary'] = 'A short summary is required before a project can be published.';
        }

        $f['slug'] = Slug::unique('projects', self::oneLine($in['slug'] ?? '') !== '' ? self::oneLine($in['slug']) : $f['title'], $id, 200);

        return ['fields' => $f, 'errors' => $errors, 'skills' => $skills, 'links' => $links];
    }

    /**
     * Reads the screenshot rows of the form: which existing ones to keep (in the posted order, with captions).
     * @param array<string,mixed> $in
     * @param array<int,array<string,mixed>> $existing the project's current images
     * @return array<int,array{id:int,caption:string}>
     */
    public static function readShots(array $in, array $existing): array
    {
        $byId = [];
        foreach ($existing as $image) {
            $byId[(int) $image['id']] = $image;
        }

        $order    = is_array($in['shot_order'] ?? null) ? $in['shot_order'] : [];
        $remove   = is_array($in['shot_remove'] ?? null) ? $in['shot_remove'] : [];
        $captions = is_array($in['shot_caption'] ?? null) ? $in['shot_caption'] : [];

        $caption = static function (int $id) use ($captions, $byId): string {
            $posted = $captions[$id] ?? null;
            return mb_substr(self::oneLine(is_string($posted) ? $posted : (string) ($byId[$id]['caption'] ?? '')), 0, 255);
        };

        $keep = [];
        $seen = [];
        foreach ($order as $raw) {
            $id = (int) $raw;
            if (!isset($byId[$id]) || isset($seen[$id]) || isset($remove[$id])) {
                continue;
            }
            $seen[$id] = true;
            $keep[]    = ['id' => $id, 'caption' => $caption($id)];
        }
        foreach (array_keys($byId) as $id) {   // anything missing from the posted order is kept at the end
            if (!isset($seen[$id]) && !isset($remove[$id])) {
                $keep[] = ['id' => $id, 'caption' => $caption($id)];
            }
        }

        return $keep;
    }

    /* ===================== Writing ===================== */

    /**
     * Creates or updates a project with its technologies, links and screenshots in ONE transaction.
     * @param array<string,mixed> $f validated fields
     * @param array<int,int> $skillIds
     * @param array<int,array{label:string,url:string,type:string}> $links
     * @param array<int,array{id:int,caption:string}> $keepShots existing screenshots to keep, in order
     * @param array<int,int> $newShotIds media ids of freshly uploaded screenshots
     * @return int the project id
     */
    public static function save(?int $id, array $f, array $skillIds, array $links, array $keepShots, array $newShotIds, ?int $thumbId, bool $clearThumb): int
    {
        return (int) Database::transaction(static function () use ($id, $f, $skillIds, $links, $keepShots, $newShotIds, $thumbId, $clearThumb): int {
            $values = [];
            foreach (self::COLS as $col) {
                $value = $f[$col] ?? null;
                if ($value === '' && !in_array($col, self::REQUIRED_COLS, true)) {
                    $value = null;
                }
                $values[$col] = $value;
            }

            if ($id === null) {
                $sort   = (int) Database::fetchValue('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM projects');
                $marks  = implode(', ', array_fill(0, count(self::COLS), '?'));
                $params = array_values($values);
                array_push($params, $thumbId, $sort, $values['status']);
                $id = Database::insert(
                    'INSERT INTO projects (' . implode(', ', self::COLS) . ", thumbnail_media_id, sort_order, published_at)
                     VALUES ($marks, ?, ?, IF(? = 'published', NOW(), NULL))",
                    $params
                );
            } else {
                $exists = Database::fetchValue('SELECT id FROM projects WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
                if ($exists === null) {
                    throw new RuntimeException('Project not found.');
                }

                $set    = implode(' = ?, ', self::COLS) . ' = ?';
                $params = array_values($values);
                if ($thumbId !== null) {
                    $set     .= ', thumbnail_media_id = ?';
                    $params[] = $thumbId;
                } elseif ($clearThumb) {
                    $set .= ', thumbnail_media_id = NULL';
                }
                $set     .= ", published_at = IF(? = 'published' AND published_at IS NULL, NOW(), published_at)";
                $params[] = $values['status'];
                $params[] = $id;

                Database::execute("UPDATE projects SET $set WHERE id = ?", $params);
            }

            // Technologies
            Database::execute('DELETE FROM project_skills WHERE project_id = ?', [$id]);
            foreach ($skillIds as $skillId) {
                Database::execute('INSERT IGNORE INTO project_skills (project_id, skill_id) VALUES (?, ?)', [$id, $skillId]);
            }

            // Extra links
            Database::execute('DELETE FROM project_links WHERE project_id = ?', [$id]);
            foreach ($links as $position => $link) {
                Database::execute(
                    'INSERT INTO project_links (project_id, label, url, link_type, sort_order) VALUES (?, ?, ?, ?, ?)',
                    [$id, $link['label'], $link['url'], $link['type'], $position + 1]
                );
            }

            // Screenshots: drop the removed ones, renumber and re-caption the kept ones, append the new ones
            $keepIds = array_column($keepShots, 'id');
            if ($keepIds === []) {
                Database::execute('DELETE FROM project_images WHERE project_id = ?', [$id]);
            } else {
                $marks = implode(',', array_fill(0, count($keepIds), '?'));
                Database::execute("DELETE FROM project_images WHERE project_id = ? AND id NOT IN ($marks)", array_merge([$id], $keepIds));
            }
            foreach ($keepShots as $position => $shot) {
                Database::execute(
                    'UPDATE project_images SET caption = ?, sort_order = ? WHERE id = ? AND project_id = ?',
                    [$shot['caption'] !== '' ? $shot['caption'] : null, $position + 1, $shot['id'], $id]
                );
            }
            $next = count($keepShots) + 1;
            foreach ($newShotIds as $mediaId) {
                Database::execute('INSERT INTO project_images (project_id, media_id, sort_order) VALUES (?, ?, ?)', [$id, $mediaId, $next++]);
            }

            return $id;
        });
    }

    /**
     * @return array{ok:bool,error:string,title:string}
     */
    public static function setStatus(int $id, string $to): array
    {
        if (!in_array($to, self::STATUSES, true)) {
            return ['ok' => false, 'error' => 'Unknown status.', 'title' => ''];
        }

        $project = Database::fetchOne('SELECT id, title, summary FROM projects WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($project === null) {
            return ['ok' => false, 'error' => 'That project no longer exists.', 'title' => ''];
        }
        if ($to === 'published' && trim((string) $project['summary']) === '') {
            return ['ok' => false, 'error' => 'Add a short summary to “' . $project['title'] . '” before publishing it.', 'title' => (string) $project['title']];
        }

        Database::execute(
            "UPDATE projects SET status = ?, published_at = IF(? = 'published' AND published_at IS NULL, NOW(), published_at) WHERE id = ?",
            [$to, $to, $id]
        );
        return ['ok' => true, 'error' => '', 'title' => (string) $project['title']];
    }

    /** @return array{featured:bool,title:string}|null */
    public static function toggleFeatured(int $id): ?array
    {
        $changed = Database::execute('UPDATE projects SET is_featured = 1 - is_featured WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($changed < 1) {
            return null;
        }
        $row = Database::fetchOne('SELECT title, is_featured FROM projects WHERE id = ?', [$id]);
        return $row === null ? null : ['featured' => (int) $row['is_featured'] === 1, 'title' => (string) $row['title']];
    }

    /**
     * Moves a project one place up or down among projects with the same status and featured flag
     * (the public site orders: featured first, then this order).
     */
    public static function move(int $id, string $direction): bool
    {
        if ($direction !== 'up' && $direction !== 'down') {
            return false;
        }

        return (bool) Database::transaction(static function () use ($id, $direction): bool {
            $project = Database::fetchOne('SELECT id, status, is_featured FROM projects WHERE id = ? AND deleted_at IS NULL', [$id]);
            if ($project === null) {
                return false;
            }

            $ids = array_map('intval', array_column(Database::fetchAll(
                'SELECT id FROM projects WHERE deleted_at IS NULL AND status = ? AND is_featured = ? ORDER BY sort_order, id FOR UPDATE',
                [$project['status'], (int) $project['is_featured']]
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
            foreach ($ids as $position => $projectId) {
                Database::execute('UPDATE projects SET sort_order = ? WHERE id = ?', [($position + 1) * 10, $projectId]);
            }
            return true;
        });
    }

    /**
     * Soft delete: the project disappears from the site and the list, and goes to the recycle bin
     * for the retention period (30 days) before it can be purged.
     * @return string|null the project title, or null if it did not exist
     */
    public static function softDelete(int $id, ?int $adminId): ?string
    {
        $days = max(1, (int) config('app.trash_retention_days', 30));

        $title = Database::transaction(static function () use ($id, $adminId, $days): ?string {
            $project = Database::fetchOne('SELECT id, title FROM projects WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
            if ($project === null) {
                return null;
            }

            Database::execute('UPDATE projects SET deleted_at = NOW() WHERE id = ?', [$id]);
            Database::execute("DELETE FROM recycle_bin WHERE entity_type = 'project' AND entity_id = ?", [$id]);
            Database::execute(
                "INSERT INTO recycle_bin (entity_type, entity_id, title, deleted_by, purge_after)
                 VALUES ('project', ?, ?, ?, NOW() + INTERVAL $days DAY)",
                [$id, mb_substr((string) $project['title'], 0, 255), $adminId]
            );
            return (string) $project['title'];
        });

        return $title === null ? null : (string) $title;
    }
}
