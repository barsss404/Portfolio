<?php
// includes/ReviewsAdmin.php

declare(strict_types=1);

/**
 * Admin-side review moderation: listing, status changes, public responses,
 * soft delete (recycle bin) and bulk actions.
 * Statuses: unverified, pending, approved, rejected, archived.
 * The public site reads approved reviews directly in includes/section-reviews.php.
 */
final class ReviewsAdmin
{
    public const PER_PAGE     = 20;
    public const RESPONSE_MAX = 1500;

    /** Action name => resulting status (single and bulk actions). */
    public const STATUS_ACTIONS = [
        'approve' => 'approved',
        'reject'  => 'rejected',
        'archive' => 'archived',
    ];

    private const TABS = ['pending', 'approved', 'rejected', 'archived', 'unverified'];

    private function __construct() {}

    /** @return array<int,string> */
    public static function tabs(): array
    {
        return self::TABS;
    }

    /** @return array{pending:int,approved:int,rejected:int,archived:int,unverified:int} */
    public static function counts(): array
    {
        $row = Database::fetchOne(
            "SELECT SUM(status = 'pending') AS pending, SUM(status = 'approved') AS approved,
                    SUM(status = 'rejected') AS rejected, SUM(status = 'archived') AS archived,
                    SUM(status = 'unverified') AS unverified
               FROM reviews WHERE deleted_at IS NULL"
        );
        return [
            'pending'    => (int) ($row['pending'] ?? 0),
            'approved'   => (int) ($row['approved'] ?? 0),
            'rejected'   => (int) ($row['rejected'] ?? 0),
            'archived'   => (int) ($row['archived'] ?? 0),
            'unverified' => (int) ($row['unverified'] ?? 0),
        ];
    }

    /** @return array{approved:int,avg:float|null} statistics of APPROVED reviews (what visitors see) */
    public static function stats(): array
    {
        $row = Database::fetchOne(
            "SELECT COUNT(*) AS n, AVG(rating) AS avg_rating
               FROM reviews WHERE status = 'approved' AND deleted_at IS NULL"
        );
        return [
            'approved' => (int) ($row['n'] ?? 0),
            'avg'      => ($row['avg_rating'] ?? null) !== null ? (float) $row['avg_rating'] : null,
        ];
    }

    /** Star icons (safe HTML: only numbers are printed). */
    public static function stars(int $rating): string
    {
        $rating = max(0, min(5, $rating));
        $html   = '';
        for ($i = 1; $i <= 5; $i++) {
            $html .= '<i class="bi bi-star-fill' . ($i <= $rating ? '' : ' is-off') . '" aria-hidden="true"></i>';
        }
        return '<span class="stars" role="img" aria-label="Rated ' . $rating . ' out of 5">' . $html . '</span>';
    }

    /** @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int} */
    public static function search(string $tab, string $q, int $stars, int $page): array
    {
        $where  = ['r.deleted_at IS NULL', 'r.status = ?'];
        $params = [in_array($tab, self::TABS, true) ? $tab : 'pending'];

        if ($q !== '') {
            $like    = '%' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], $q) . '%';
            $where[] = "(r.reviewer_name LIKE ? ESCAPE '|' OR r.reviewer_email LIKE ? ESCAPE '|' OR r.comment LIKE ? ESCAPE '|')";
            array_push($params, $like, $like, $like);
        }
        if ($stars >= 1 && $stars <= 5) {
            $where[]  = 'r.rating = ?';
            $params[] = $stars;
        }

        $clause = implode(' AND ', $where);
        $total  = (int) Database::fetchValue("SELECT COUNT(*) FROM reviews r WHERE $clause", $params);
        $pages  = max(1, (int) ceil($total / self::PER_PAGE));
        $page   = min(max(1, $page), $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $rows = Database::fetchAll(
            "SELECT r.id, r.reviewer_name, r.reviewer_email, r.rating, SUBSTRING(r.comment, 1, 160) AS snippet,
                    r.status, r.created_at,
                    (r.admin_response IS NOT NULL AND r.admin_response <> '') AS has_response
               FROM reviews r WHERE $clause
              ORDER BY r.id DESC LIMIT " . self::PER_PAGE . " OFFSET $offset",
            $params
        );

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM reviews WHERE id = ? AND deleted_at IS NULL', [$id]);
    }

    /** Opening a review clears its dashboard notification. */
    public static function markNotificationRead(int $id): void
    {
        Database::execute(
            'UPDATE notifications SET is_read = 1, read_at = NOW() WHERE is_read = 0 AND link_url = ?',
            ['admin/reviews.php?id=' . $id]
        );
    }

    /**
     * Approve, reject or archive. Reviews whose email is not confirmed cannot be moderated.
     * @return array{ok:bool,error:string,name:string}
     */
    public static function setStatus(int $id, string $to): array
    {
        if (!in_array($to, self::STATUS_ACTIONS, true)) {
            return ['ok' => false, 'error' => 'Unknown action.', 'name' => ''];
        }

        $review = Database::fetchOne('SELECT id, reviewer_name, status FROM reviews WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($review === null) {
            return ['ok' => false, 'error' => 'That review no longer exists.', 'name' => ''];
        }

        $name = (string) $review['reviewer_name'];
        if ($review['status'] === 'unverified') {
            return ['ok' => false, 'error' => $name . ' has not confirmed their email address yet, so this review cannot be moderated. It can only be deleted.', 'name' => $name];
        }

        Database::execute(
            "UPDATE reviews SET status = ?, approved_at = IF(? = 'approved' AND approved_at IS NULL, NOW(), approved_at)
              WHERE id = ? AND deleted_at IS NULL",
            [$to, $to, $id]
        );
        self::markNotificationRead($id);

        return ['ok' => true, 'error' => '', 'name' => $name];
    }

    /** Rejected or archived review goes back to the pending queue. */
    public static function restore(int $id): bool
    {
        return Database::execute(
            "UPDATE reviews SET status = 'pending' WHERE id = ? AND status IN ('rejected', 'archived') AND deleted_at IS NULL",
            [$id]
        ) > 0;
    }

    /** @return array{ok:bool,error:string} */
    public static function respond(int $id, string $text): array
    {
        $text = self::multiline($text);
        if (mb_strlen($text) < 2 || mb_strlen($text) > self::RESPONSE_MAX) {
            return ['ok' => false, 'error' => 'Write a response of 2 to ' . self::RESPONSE_MAX . ' characters.'];
        }

        $review = Database::fetchOne('SELECT id, status FROM reviews WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($review === null) {
            return ['ok' => false, 'error' => 'That review no longer exists.'];
        }
        if ($review['status'] === 'unverified') {
            return ['ok' => false, 'error' => 'You can respond after the reviewer confirms their email address.'];
        }

        Database::execute('UPDATE reviews SET admin_response = ?, responded_at = NOW() WHERE id = ? AND deleted_at IS NULL', [$text, $id]);
        return ['ok' => true, 'error' => ''];
    }

    public static function removeResponse(int $id): bool
    {
        return Database::execute(
            'UPDATE reviews SET admin_response = NULL, responded_at = NULL WHERE id = ? AND deleted_at IS NULL',
            [$id]
        ) > 0;
    }

    /**
     * Soft delete into the recycle bin (restorable for the retention period).
     * @return string|null the reviewer name, or null if the review did not exist
     */
    public static function softDelete(int $id, ?int $adminId): ?string
    {
        $days = max(1, (int) config('app.trash_retention_days', 30));

        $name = Database::transaction(static function () use ($id, $adminId, $days): ?string {
            $review = Database::fetchOne('SELECT id, reviewer_name, rating FROM reviews WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
            if ($review === null) {
                return null;
            }

            Database::execute('UPDATE reviews SET deleted_at = NOW() WHERE id = ?', [$id]);
            Database::execute("DELETE FROM recycle_bin WHERE entity_type = 'review' AND entity_id = ?", [$id]);
            Database::execute(
                "INSERT INTO recycle_bin (entity_type, entity_id, title, deleted_by, purge_after)
                 VALUES ('review', ?, ?, ?, NOW() + INTERVAL $days DAY)",
                [$id, mb_substr((string) $review['reviewer_name'] . ' (' . (int) $review['rating'] . ' stars)', 0, 255), $adminId]
            );
            self::markNotificationRead($id);
            return (string) $review['reviewer_name'];
        });

        return $name === null ? null : (string) $name;
    }

    /**
     * Applies approve / reject / archive / delete to many reviews. Returns how many were changed.
     * @param array<int,mixed> $ids
     */
    public static function bulk(string $action, array $ids, ?int $adminId): int
    {
        $clean = [];
        foreach (array_slice($ids, 0, 100) as $value) {
            $number = (int) $value;
            if ($number > 0) {
                $clean[$number] = $number;
            }
        }

        $done = 0;
        foreach ($clean as $id) {
            if (isset(self::STATUS_ACTIONS[$action])) {
                $done += self::setStatus($id, self::STATUS_ACTIONS[$action])['ok'] ? 1 : 0;
            } elseif ($action === 'delete') {
                $done += self::softDelete($id, $adminId) !== null ? 1 : 0;
            }
        }
        return $done;
    }

    private static function multiline(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[^\P{C}\n]+/u', '', $text) ?? '';
        return trim((string) preg_replace('/\n{3,}/', "\n\n", $text));
    }
}