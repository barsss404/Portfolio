<?php
// includes/Inbox.php

declare(strict_types=1);

/**
 * Admin inbox: listing, status changes, soft delete and email replies for contact messages.
 * Statuses: unread, read, replied, archived, spam.
 */
final class Inbox
{
    public const PER_PAGE = 20;

    public const TOPICS = [
        'general'       => 'General question',
        'freelance'     => 'Freelance project',
        'job'           => 'Job opportunity',
        'collaboration' => 'Collaboration',
        'other'         => 'Something else',
    ];

    /** Tab name => condition (fixed text, never built from user input). */
    private const TAB_WHERE = [
        'inbox'    => "m.status IN ('unread', 'read', 'replied')",
        'unread'   => "m.status = 'unread'",
        'replied'  => "m.status = 'replied'",
        'archived' => "m.status = 'archived'",
        'spam'     => "m.status = 'spam'",
    ];

    /** Action name => resulting status (used by single and bulk actions). */
    public const STATUS_ACTIONS = [
        'mark_read'   => 'read',
        'mark_unread' => 'unread',
        'archive'     => 'archived',
        'spam'        => 'spam',
    ];

    private function __construct() {}

    /** @return array<int,string> */
    public static function tabs(): array
    {
        return array_keys(self::TAB_WHERE);
    }

    /** @return array{inbox:int,unread:int,replied:int,archived:int,spam:int} */
    public static function counts(): array
    {
        $row = Database::fetchOne(
            "SELECT SUM(status IN ('unread', 'read', 'replied')) AS inbox, SUM(status = 'unread') AS unread,
                    SUM(status = 'replied') AS replied, SUM(status = 'archived') AS archived, SUM(status = 'spam') AS spam
               FROM contact_messages WHERE deleted_at IS NULL"
        );
        return [
            'inbox'    => (int) ($row['inbox'] ?? 0),
            'unread'   => (int) ($row['unread'] ?? 0),
            'replied'  => (int) ($row['replied'] ?? 0),
            'archived' => (int) ($row['archived'] ?? 0),
            'spam'     => (int) ($row['spam'] ?? 0),
        ];
    }

    /** @return array{rows:array<int,array<string,mixed>>,total:int,page:int,pages:int} */
    public static function search(string $tab, string $q, int $page): array
    {
        $where  = ['m.deleted_at IS NULL', self::TAB_WHERE[$tab] ?? self::TAB_WHERE['inbox']];
        $params = [];

        if ($q !== '') {
            $like    = '%' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], $q) . '%';
            $where[] = "(m.full_name LIKE ? ESCAPE '|' OR m.email LIKE ? ESCAPE '|' OR m.subject LIKE ? ESCAPE '|' OR m.message LIKE ? ESCAPE '|')";
            array_push($params, $like, $like, $like, $like);
        }

        $clause = implode(' AND ', $where);
        $total  = (int) Database::fetchValue("SELECT COUNT(*) FROM contact_messages m WHERE $clause", $params);
        $pages  = max(1, (int) ceil($total / self::PER_PAGE));
        $page   = min(max(1, $page), $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $rows = Database::fetchAll(
            "SELECT m.id, m.full_name, m.email, m.subject, SUBSTRING(m.message, 1, 140) AS snippet, m.inquiry_type, m.status, m.created_at,
                    (SELECT COUNT(*) FROM message_replies r WHERE r.message_id = m.id) AS reply_count
               FROM contact_messages m WHERE $clause
              ORDER BY m.id DESC LIMIT " . self::PER_PAGE . " OFFSET $offset",
            $params
        );

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** @return array<string,mixed>|null the message with its replies (oldest first) */
    public static function find(int $id): ?array
    {
        $message = Database::fetchOne('SELECT * FROM contact_messages WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($message === null) {
            return null;
        }

        $message['replies'] = Database::fetchAll(
            'SELECT r.id, r.subject, r.body, r.delivery_status, r.error_message, r.sent_at, r.created_at, a.display_name
               FROM message_replies r
               LEFT JOIN admins a ON a.id = r.admin_id
              WHERE r.message_id = ?
              ORDER BY r.created_at, r.id',
            [$id]
        );
        return $message;
    }

    /** @return array<int,array<string,mixed>> other messages from the same sender (conversation history) */
    public static function history(string $email, int $exceptId): array
    {
        return Database::fetchAll(
            'SELECT id, subject, status, created_at FROM contact_messages
              WHERE email = ? AND id <> ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 10',
            [$email, $exceptId]
        );
    }

    /** Opening a message marks it read and clears its dashboard notification. */
    public static function markRead(int $id): void
    {
        Database::execute("UPDATE contact_messages SET status = 'read', read_at = NOW() WHERE id = ? AND status = 'unread' AND deleted_at IS NULL", [$id]);
        Database::execute('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE is_read = 0 AND link_url = ?', ['admin/messages.php?id=' . $id]);
    }

    /** @param string $to read | unread | archived | spam */
    public static function setStatus(int $id, string $to): bool
    {
        if (!in_array($to, self::STATUS_ACTIONS, true)) {
            return false;
        }
        if ((int) Database::fetchValue('SELECT COUNT(*) FROM contact_messages WHERE id = ? AND deleted_at IS NULL', [$id]) === 0) {
            return false;
        }

        Database::execute(
            "UPDATE contact_messages SET status = ?, read_at = IF(? = 'read' AND read_at IS NULL, NOW(), read_at) WHERE id = ? AND deleted_at IS NULL",
            [$to, $to, $id]
        );
        return true;
    }

    /** Archived or spam message goes back to the inbox (as "replied" if it was answered before). */
    public static function restore(int $id): bool
    {
        return Database::execute(
            "UPDATE contact_messages SET status = IF(replied_at IS NULL, 'read', 'replied')
              WHERE id = ? AND status IN ('archived', 'spam') AND deleted_at IS NULL",
            [$id]
        ) > 0;
    }

    /**
     * Applies one action to many messages. Returns how many were changed.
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
                $done += self::setStatus($id, self::STATUS_ACTIONS[$action]) ? 1 : 0;
            } elseif ($action === 'delete') {
                $done += self::softDelete($id, $adminId) !== null ? 1 : 0;
            }
        }
        return $done;
    }

    /**
     * Soft delete into the recycle bin (restorable for the retention period).
     * @return string|null the message subject, or null if it did not exist
     */
    public static function softDelete(int $id, ?int $adminId): ?string
    {
        $days = max(1, (int) config('app.trash_retention_days', 30));

        $subject = Database::transaction(static function () use ($id, $adminId, $days): ?string {
            $message = Database::fetchOne('SELECT id, subject FROM contact_messages WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
            if ($message === null) {
                return null;
            }

            Database::execute('UPDATE contact_messages SET deleted_at = NOW() WHERE id = ?', [$id]);
            Database::execute("DELETE FROM recycle_bin WHERE entity_type = 'message' AND entity_id = ?", [$id]);
            Database::execute(
                "INSERT INTO recycle_bin (entity_type, entity_id, title, deleted_by, purge_after)
                 VALUES ('message', ?, ?, ?, NOW() + INTERVAL $days DAY)",
                [$id, mb_substr((string) $message['subject'], 0, 255), $adminId]
            );
            return (string) $message['subject'];
        });

        return $subject === null ? null : (string) $subject;
    }

    /* ===================== Replies ===================== */

    private static function oneLine(string $text): string
    {
        $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text) ?? '';
        return trim((string) preg_replace('/\s{2,}/u', ' ', $text));
    }

    private static function multiline(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[^\P{C}\n]+/u', '', $text) ?? '';
        return trim((string) preg_replace('/\n{3,}/', "\n\n", $text));
    }

    /**
     * Validate, save, send, record the result and update the message status.
     * @return array{ok:bool,error:string,errors:array<string,string>,reply_id:int|null}
     */
    public static function reply(int $messageId, ?int $adminId, string $subject, string $body): array
    {
        $subject = self::oneLine($subject);
        $body    = self::multiline($body);

        $errors = [];
        if (mb_strlen($subject) < 2 || mb_strlen($subject) > 200) {
            $errors['subject'] = 'Enter a subject (2 to 200 characters).';
        }
        if (mb_strlen($body) < 5 || mb_strlen($body) > 5000) {
            $errors['body'] = 'Write a reply of 5 to 5000 characters.';
        }
        if ($errors !== []) {
            return ['ok' => false, 'error' => 'Please check the highlighted fields.', 'errors' => $errors, 'reply_id' => null];
        }

        $message = Database::fetchOne(
            'SELECT id, full_name, email, subject, message, status FROM contact_messages WHERE id = ? AND deleted_at IS NULL',
            [$messageId]
        );
        if ($message === null) {
            return ['ok' => false, 'error' => 'That message no longer exists.', 'errors' => [], 'reply_id' => null];
        }
        if ($message['status'] === 'spam') {
            return ['ok' => false, 'error' => 'This message is marked as spam. Use “Not spam” first if you really want to reply.', 'errors' => [], 'reply_id' => null];
        }

        $replyId = Database::insert(
            "INSERT INTO message_replies (message_id, admin_id, subject, body, delivery_status) VALUES (?, ?, ?, ?, 'pending')",
            [$messageId, $adminId, $subject, $body]
        );

        $result = self::deliver($replyId, $message, $subject, $body);
        return ['ok' => $result['ok'], 'error' => $result['error'], 'errors' => [], 'reply_id' => $replyId];
    }

    /**
     * Sends a reply that was saved earlier but never delivered.
     * @return array{ok:bool,error:string}
     */
    public static function resend(int $replyId): array
    {
        $reply = Database::fetchOne(
            'SELECT r.id, r.message_id, r.subject, r.body, r.delivery_status
               FROM message_replies r JOIN contact_messages m ON m.id = r.message_id
              WHERE r.id = ? AND m.deleted_at IS NULL',
            [$replyId]
        );
        if ($reply === null) {
            return ['ok' => false, 'error' => 'That reply no longer exists.'];
        }
        if ($reply['delivery_status'] === 'sent') {
            return ['ok' => false, 'error' => 'That reply was already delivered.'];
        }

        $message = Database::fetchOne('SELECT id, full_name, email, subject, message, status FROM contact_messages WHERE id = ?', [(int) $reply['message_id']]);
        if ($message === null) {
            return ['ok' => false, 'error' => 'The original message no longer exists.'];
        }

        return self::deliver($replyId, $message, (string) $reply['subject'], (string) $reply['body']);
    }

    /**
     * @param array<string,mixed> $message
     * @return array{ok:bool,error:string}
     */
    private static function deliver(int $replyId, array $message, string $subject, string $body): array
    {
        $owner = Site::setting('full_name', 'Portfolio');

        $inner = '<p style="margin:0 0 18px;font-size:15px;line-height:1.7">' . nl2br(e($body), false) . '</p>'
            . '<p style="margin:22px 0 6px;font-size:12px;letter-spacing:.1em;text-transform:uppercase;color:#6b7090">Your original message</p>'
            . Mailer::quote((string) $message['message']);

        $replyTo = Site::setting('public_email');
        if (filter_var($replyTo, FILTER_VALIDATE_EMAIL) === false) {
            $replyTo = Mailer::adminEmail();
        }

        $result = Mailer::send(
            (string) $message['email'],
            $subject,
            Mailer::layout($subject, $inner),
            $body . "\n\n--- Your original message ---\n" . $message['message'],
            [
                'type' => 'reply', 'related_type' => 'contact_message', 'related_id' => (int) $message['id'],
                'reply_to' => $replyTo, 'reply_name' => $owner, 'to_name' => (string) $message['full_name'],
            ]
        );

        $ok    = (bool) $result['ok'];
        $error = '';
        if (!$ok) {
            $error = (string) $result['error'] === 'not_configured'
                ? 'Email is not set up yet. Fill in the MAIL_* values in .env (Gmail App Password), then press Resend.'
                : mb_substr((string) $result['error'], 0, 500);
        }

        Database::transaction(static function () use ($replyId, $message, $ok, $error): void {
            Database::execute(
                'UPDATE message_replies SET delivery_status = ?, error_message = ?, sent_at = ' . ($ok ? 'NOW()' : 'NULL') . ' WHERE id = ?',
                [$ok ? 'sent' : 'failed', $ok ? null : $error, $replyId]
            );
            if ($ok) {
                Database::execute(
                    "UPDATE contact_messages SET status = IF(status IN ('unread', 'read'), 'replied', status), replied_at = NOW() WHERE id = ?",
                    [(int) $message['id']]
                );
            }
        });

        return ['ok' => $ok, 'error' => $error];
    }
}