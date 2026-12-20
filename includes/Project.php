<?php
// includes/Project.php

declare(strict_types=1);

/**
 * Read-only access to published projects for the public site.
 * (Admin create/edit/delete comes in the Projects admin batch.)
 */
final class Project
{
    private const STATUS_LABELS = [
        'planning'    => 'Planning',
        'in_progress' => 'In progress',
        'completed'   => 'Completed',
        'maintained'  => 'Maintained',
        'on_hold'     => 'On hold',
    ];

    private const BASE_SELECT = "SELECT p.id, p.title, p.slug, p.summary, p.overview, p.problem, p.solution,
            p.responsibilities, p.development_process, p.outcomes, p.platform, p.progress_status,
            p.client_name, p.is_confidential, p.project_date_label, p.live_url, p.github_url, p.is_featured,
            c.name AS type_name, c.slug AS type_slug, o.name AS origin_name, o.slug AS origin_slug,
            m.stored_name AS thumb_name, m.folder AS thumb_folder, m.visibility AS thumb_visibility, m.alt_text AS thumb_alt
       FROM projects p
       LEFT JOIN project_categories c ON c.id = p.category_id
       LEFT JOIN project_categories o ON o.id = p.origin_id
       LEFT JOIN media m ON m.id = p.thumbnail_media_id AND m.deleted_at IS NULL";

    private function __construct() {}

    public static function statusLabel(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? ucfirst(str_replace('_', ' ', $status));
    }

    /** Only http(s) URLs are ever linked; anything else (javascript:, data:, ...) returns null. */
    public static function safeUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        return preg_match('#^https?://[^\s<>"\']+$#i', $url) === 1 ? $url : null;
    }

    /** @return array<int,array<string,mixed>> all published projects (featured first), with thumb_url and skills */
    public static function published(): array
    {
        try {
            $rows = Database::fetchAll(
                self::BASE_SELECT . "
                 WHERE p.status = 'published' AND p.deleted_at IS NULL
                 ORDER BY p.is_featured DESC, p.sort_order, p.id"
            );
            return self::hydrate($rows);
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed>|null one published project with images, links and skills */
    public static function find(string $slug): ?array
    {
        try {
            $row = Database::fetchOne(
                self::BASE_SELECT . "
                 WHERE p.slug = ? AND p.status = 'published' AND p.deleted_at IS NULL
                 LIMIT 1",
                [$slug]
            );
            if ($row === null) {
                return null;
            }

            $row = self::hydrate([$row])[0];
            $id  = (int) $row['id'];

            // Screenshots
            $row['images'] = [];
            $imgRows = Database::fetchAll(
                "SELECT pi.caption, m.stored_name, m.folder, m.visibility, m.mime_type, m.alt_text
                   FROM project_images pi
                   JOIN media m ON m.id = pi.media_id
                  WHERE pi.project_id = ? AND m.deleted_at IS NULL
                  ORDER BY pi.sort_order, pi.id",
                [$id]
            );
            foreach ($imgRows as $img) {
                $imgUrl = Media::url($img);
                if ($imgUrl !== null && Media::isImage($img)) {
                    $row['images'][] = [
                        'url'     => $imgUrl,
                        'caption' => (string) ($img['caption'] ?? ''),
                        'alt'     => (string) ($img['alt_text'] ?? ''),
                    ];
                }
            }

            // Links: live + GitHub fields first, then the extra project_links (no duplicates, http(s) only)
            $links = [];
            $seen  = [];
            $add   = static function (string $label, ?string $url, string $type) use (&$links, &$seen): void {
                $safe = self::safeUrl($url);
                if ($safe === null || isset($seen[$safe])) {
                    return;
                }
                $seen[$safe] = true;
                $links[]     = ['label' => $label, 'url' => $safe, 'type' => $type];
            };
            $add('Live demo', $row['live_url'] ?? null, 'live');
            $add('Source code', $row['github_url'] ?? null, 'github');
            foreach (Database::fetchAll(
                'SELECT label, url, link_type FROM project_links WHERE project_id = ? ORDER BY sort_order, id',
                [$id]
            ) as $link) {
                $add((string) $link['label'], (string) $link['url'], (string) $link['link_type']);
            }
            $row['links'] = $links;

            return $row;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<int,array<string,mixed>> other published projects (same type first) */
    public static function related(int $id, string $typeSlug = '', int $limit = 3): array
    {
        try {
            $rows = Database::fetchAll(
                self::BASE_SELECT . "
                 WHERE p.id <> ? AND p.status = 'published' AND p.deleted_at IS NULL
                 ORDER BY (c.slug <=> ?) DESC, p.is_featured DESC, p.sort_order, p.id
                 LIMIT " . max(1, $limit),
                [$id, $typeSlug !== '' ? $typeSlug : null]
            );
            return self::hydrate($rows);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Safe HTML from admin-written text: blank line = new paragraph;
     * a paragraph where every line starts with "- " (or • or *) becomes a bullet list.
     */
    public static function richText(string $text): string
    {
        $blocks = preg_split('/(?:\r\n|\r|\n){2,}/', trim($text)) ?: [];
        $html   = '';

        foreach ($blocks as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }

            $lines  = preg_split('/\r\n|\r|\n/', $block) ?: [];
            $isList = $lines !== [];
            foreach ($lines as $line) {
                if (preg_match('/^\s*[-•*]\s+\S/u', $line) !== 1) {
                    $isList = false;
                    break;
                }
            }

            if ($isList) {
                $html .= '<ul>';
                foreach ($lines as $line) {
                    $html .= '<li>' . e((string) preg_replace('/^\s*[-•*]\s+/u', '', $line)) . '</li>';
                }
                $html .= '</ul>';
            } else {
                $html .= '<p>' . nl2br(e($block), false) . '</p>';
            }
        }

        return $html;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    private static function hydrate(array $rows): array
    {
        $skills = self::skillsFor(array_map(static fn (array $r): int => (int) $r['id'], $rows));

        foreach ($rows as $i => $row) {
            $rows[$i]['thumb_url'] = self::thumbUrl($row);
            $rows[$i]['skills']    = $skills[(int) $row['id']] ?? [];
        }
        return $rows;
    }

    /** @param array<string,mixed> $row */
    private static function thumbUrl(array $row): ?string
    {
        if (empty($row['thumb_name'])) {
            return null;
        }
        return Media::url([
            'stored_name' => $row['thumb_name'],
            'folder'      => $row['thumb_folder'],
            'visibility'  => $row['thumb_visibility'],
        ]);
    }

    /**
     * @param array<int,int> $ids
     * @return array<int,array<int,array<string,mixed>>> project id => skills
     */
    private static function skillsFor(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $marks = implode(',', array_fill(0, count($ids), '?'));   // only "?" characters, never user data
        $rows  = Database::fetchAll(
            "SELECT ps.project_id, s.name, s.slug, s.icon_class, " . SkillIcon::SELECT . "
            FROM project_skills ps
            JOIN skills s ON s.id = ps.skill_id
            " . SkillIcon::JOIN . "
            WHERE ps.project_id IN ($marks) AND s.status = 'published' AND s.deleted_at IS NULL
            ORDER BY s.sort_order, s.id",
            array_values($ids)
        );

        $byProject = [];
        foreach ($rows as $row) {
            $byProject[(int) $row['project_id']][] = $row;
        }
        return $byProject;
    }
}