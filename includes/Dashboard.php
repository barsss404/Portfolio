<?php
// includes/Dashboard.php

declare(strict_types=1);

/**
 * Collects everything the dashboard shows. All numbers come from the database;
 * nothing is estimated or invented. A failed query leaves zeros and sets 'ok' to false.
 */
final class Dashboard
{
    /** action => [label, icon, tone] */
    private const ACTIONS = [
        'login'                    => ['Signed in', 'bi-box-arrow-in-right', ''],
        'login_failed'             => ['Failed sign-in attempt', 'bi-shield-exclamation', 'warn'],
        'logout'                   => ['Signed out', 'bi-box-arrow-right', ''],
        'admin_created'            => ['Admin account created', 'bi-person-check', ''],
        'password_reset_requested' => ['Password reset requested', 'bi-envelope-at', ''],
        'password_reset'           => ['Password reset by email link', 'bi-key', ''],
        'password_reset_cli'       => ['Password reset (command line)', 'bi-terminal', ''],
        'password_change'          => ['Password changed', 'bi-key', ''],
        'password_change_failed'   => ['Failed password change', 'bi-shield-exclamation', 'warn'],
        'notifications_read'       => ['Notifications marked as read', 'bi-check2-all', ''],
    ];

    private const NOTE_ICONS = [
        'message'  => 'bi-envelope',
        'review'   => 'bi-star',
        'security' => 'bi-shield-exclamation',
    ];

    private function __construct() {}

    /** @return array{0:string,1:string,2:string} label, icon, tone */
    public static function describe(string $action): array
    {
        return self::ACTIONS[$action] ?? [ucfirst(str_replace('_', ' ', $action)), 'bi-activity', ''];
    }

    public static function noteIcon(string $type): string
    {
        return self::NOTE_ICONS[$type] ?? 'bi-bell';
    }

    public static function ago(int $seconds): string
    {
        $seconds = max(0, $seconds);
        if ($seconds < 60) {
            return 'just now';
        }
        if ($seconds < 3600) {
            return (int) floor($seconds / 60) . ' min ago';
        }
        if ($seconds < 86400) {
            return (int) floor($seconds / 3600) . ' h ago';
        }
        $days = (int) floor($seconds / 86400);
        return $days . ' day' . ($days === 1 ? '' : 's') . ' ago';
    }

    /** A notification's link, only if it points to an admin page that really exists. */
    public static function adminLink(?string $link): ?string
    {
        if ($link === null || preg_match('~^admin/([a-z0-9-]{1,40}\.php)(\?[A-Za-z0-9=&_.%-]{0,80})?$~', $link, $m) !== 1) {
            return null;
        }
        return is_file(BASE_PATH . '/admin/' . $m[1]) ? url($link) : null;
    }

    /** @return array<string,mixed> */
    public static function collect(): array
    {
        $d = [
            'ok'            => true,
            'projects'      => ['total' => 0, 'published' => 0, 'draft' => 0, 'archived' => 0],
            'messages'      => ['total' => 0, 'unread' => 0],
            'reviews'       => ['pending' => 0, 'approved' => 0, 'avg' => null, 'dist' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]],
            'achievements'  => ['total' => 0, 'published' => 0],
            'downloads'     => 0,
            'months'        => ['labels' => [], 'values' => []],
            'activity'      => [],
            'notifications' => [],
            'unread_notes'  => 0,
            'checklist'     => [],
        ];

        try {
            // ---------- Counts ----------
            $row = Database::fetchOne(
                "SELECT COUNT(*) AS total, SUM(status = 'published') AS published,
                        SUM(status = 'draft') AS draft, SUM(status = 'archived') AS archived
                   FROM projects WHERE deleted_at IS NULL"
            );
            foreach (['total', 'published', 'draft', 'archived'] as $key) {
                $d['projects'][$key] = (int) ($row[$key] ?? 0);
            }

            $row = Database::fetchOne(
                "SELECT COUNT(*) AS total, SUM(status = 'unread') AS unread
                   FROM contact_messages WHERE deleted_at IS NULL"
            );
            $d['messages'] = ['total' => (int) ($row['total'] ?? 0), 'unread' => (int) ($row['unread'] ?? 0)];

            $row = Database::fetchOne(
                "SELECT SUM(status = 'pending') AS pending, SUM(status = 'approved') AS approved,
                        AVG(CASE WHEN status = 'approved' THEN rating END) AS avg_rating
                   FROM reviews WHERE deleted_at IS NULL"
            );
            $d['reviews']['pending']  = (int) ($row['pending'] ?? 0);
            $d['reviews']['approved'] = (int) ($row['approved'] ?? 0);
            $d['reviews']['avg']      = ($row['avg_rating'] ?? null) !== null ? (float) $row['avg_rating'] : null;

            foreach (Database::fetchAll(
                "SELECT rating, COUNT(*) AS n FROM reviews
                  WHERE status = 'approved' AND deleted_at IS NULL GROUP BY rating"
            ) as $r) {
                $d['reviews']['dist'][(int) $r['rating']] = (int) $r['n'];
            }

            $row = Database::fetchOne(
                "SELECT COUNT(*) AS total, SUM(status = 'published') AS published
                   FROM achievements WHERE deleted_at IS NULL"
            );
            $d['achievements'] = ['total' => (int) ($row['total'] ?? 0), 'published' => (int) ($row['published'] ?? 0)];

            $d['downloads'] = (int) Database::fetchValue('SELECT COALESCE(SUM(download_count), 0) FROM documents WHERE deleted_at IS NULL');

            // ---------- Messages per month (last 6 months, gaps filled with 0) ----------
            $start  = new DateTimeImmutable('first day of this month 00:00:00');
            $perYm  = [];
            foreach (Database::fetchAll(
                "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS n
                   FROM contact_messages
                  WHERE created_at >= ? AND deleted_at IS NULL
                  GROUP BY ym",
                [$start->modify('-5 months')->format('Y-m-d H:i:s')]
            ) as $r) {
                $perYm[(string) $r['ym']] = (int) $r['n'];
            }
            for ($i = 5; $i >= 0; $i--) {
                $month = $start->modify("-$i months");
                $d['months']['labels'][] = $month->format('M Y');
                $d['months']['values'][] = $perYm[$month->format('Y-m')] ?? 0;
            }

            // ---------- Recent activity ----------
            $d['activity'] = Database::fetchAll(
                'SELECT l.action, l.description, TIMESTAMPDIFF(SECOND, l.created_at, NOW()) AS age, a.display_name
                   FROM activity_logs l
                   LEFT JOIN admins a ON a.id = l.admin_id
                  ORDER BY l.id DESC LIMIT 20'
            );

            // ---------- Notifications ----------
            $d['notifications'] = Database::fetchAll(
                'SELECT id, type, title, body, link_url, is_read, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age
                   FROM notifications ORDER BY id DESC LIMIT 15'
            );
            $d['unread_notes'] = (int) Database::fetchValue('SELECT COUNT(*) FROM notifications WHERE is_read = 0');

            // ---------- Checklist (derived from real data only) ----------
            $docs = (int) Database::fetchValue(
                "SELECT COUNT(*) FROM documents d JOIN media m ON m.id = d.media_id
                  WHERE d.status = 'published' AND d.deleted_at IS NULL AND m.deleted_at IS NULL"
            );
            $expGaps = (int) Database::fetchValue(
                "SELECT COUNT(*) FROM experiences
                  WHERE status = 'published' AND deleted_at IS NULL AND entry_type = 'employment'
                    AND (organization IS NULL OR organization = ''
                         OR ((date_label IS NULL OR date_label = '') AND is_current = 0))"
            );
            $achGaps = (int) Database::fetchValue(
                "SELECT COUNT(*) FROM achievements
                  WHERE status = 'published' AND deleted_at IS NULL
                    AND (organizer IS NULL OR organizer = ''
                         OR (date_received IS NULL AND (date_label IS NULL OR date_label = '')))"
            );
            $achNoFiles = (int) Database::fetchValue(
                "SELECT COUNT(*) FROM achievements a
                  WHERE a.status = 'published' AND a.deleted_at IS NULL
                    AND NOT EXISTS (SELECT 1 FROM achievement_attachments t WHERE t.achievement_id = a.id)"
            );

            $plural = static fn (int $n, string $one, string $many): string => $n . ' ' . ($n === 1 ? $one : $many);

            $d['checklist'] = [
                $d['projects']['published'] > 0
                    ? ['done' => true,  'text' => $plural($d['projects']['published'], 'project is', 'projects are') . ' published', 'page' => 'projects.php']
                    : ['done' => false, 'text' => 'Publish your first project', 'page' => 'projects.php'],
                $docs > 0
                    ? ['done' => true,  'text' => 'A resume or CV is available for download', 'page' => 'documents.php']
                    : ['done' => false, 'text' => 'Upload and publish a resume or CV', 'page' => 'documents.php'],
                Mailer::isConfigured()
                    ? ['done' => true,  'text' => 'Email notifications are configured', 'page' => null]
                    : ['done' => false, 'text' => 'Set up email: fill the MAIL_* values in .env (Gmail App Password)', 'page' => null],
                $expGaps === 0
                    ? ['done' => true,  'text' => 'Employment details are complete', 'page' => 'experience.php']
                    : ['done' => false, 'text' => $plural($expGaps, 'employment entry still shows', 'employment entries still show') . ' placeholders', 'page' => 'experience.php'],
                $achGaps === 0
                    ? ['done' => true,  'text' => 'Achievement details are complete', 'page' => 'achievements.php']
                    : ['done' => false, 'text' => $plural($achGaps, 'achievement is', 'achievements are') . ' missing an organizer or date', 'page' => 'achievements.php'],
                $achNoFiles === 0
                    ? ['done' => true,  'text' => 'Achievements have certificates or photos attached', 'page' => 'achievements.php']
                    : ['done' => false, 'text' => $plural($achNoFiles, 'achievement has', 'achievements have') . ' no certificate or photo attached in the database', 'page' => 'achievements.php'],
            ];
        } catch (Throwable $e) {
            error_log('Dashboard::collect: ' . $e->getMessage());
            $d['ok'] = false;
        }

        return $d;
    }
}