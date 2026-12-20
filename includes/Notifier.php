<?php
// includes/Notifier.php

declare(strict_types=1);

/**
 * Tells the site owner something happened: a row in the notifications table (kept as history),
 * a phone push and an email, each only if switched on in the notification preferences.
 * Never throws; a failed push or email must not break the visitor's submission.
 */
final class Notifier
{
    private function __construct() {}

    /**
     * @param array<string,string> $details label => value shown in the email
     * @param array{reply_to?:string,reply_name?:string,related_type?:string,related_id?:int} $mailOpts
     */
    public static function notify(
        string $type,
        string $title,
        string $summary,
        string $link,
        array $details = [],
        ?string $quote = null,
        array $mailOpts = []
    ): void {
        $notificationId = null;

        try {
            $notificationId = Database::insert(
                'INSERT INTO notifications (type, title, body, link_url) VALUES (?, ?, ?, ?)',
                [substr($type, 0, 40), substr($title, 0, 200), substr($summary, 0, 300), substr($link, 0, 255)]
            );
        } catch (Throwable $e) {
            error_log('notifications: ' . $e->getMessage());
        }

        // ---------- Phone ----------
        try {
            if ($notificationId !== null && NotificationsAdmin::enabled($type, 'push')) {
                Push::sendToAll($notificationId, $title, $summary, url($link));
            }
        } catch (Throwable $e) {
            error_log('notifier push: ' . $e->getMessage());
        }

        // ---------- Email ----------
        try {
            $to = Mailer::adminEmail();
            if ($to === '' || !Mailer::isConfigured() || !NotificationsAdmin::enabled($type, 'email')) {
                return;
            }

            // Only add the "open in admin" button when that admin page actually exists
            $buttonUrl = null;
            $path      = (string) strtok($link, '?');
            if ($path !== '' && is_file(BASE_PATH . '/' . $path)) {
                $buttonUrl = url($link);
            }

            $html = '<p style="margin:0 0 16px;font-size:15px">' . e($summary) . '</p>' . Mailer::table($details);
            if ($quote !== null && $quote !== '') {
                $html .= Mailer::quote($quote);
            }

            $text = $summary . "\n\n";
            foreach ($details as $label => $value) {
                $text .= $label . ': ' . $value . "\n";
            }
            if ($quote !== null && $quote !== '') {
                $text .= "\n" . $quote . "\n";
            }

            Mailer::send(
                $to,
                '[Portfolio] ' . $title,
                Mailer::layout($title, $html, $buttonUrl, 'Open in dashboard'),
                $text,
                $mailOpts + ['type' => $type]
            );
        } catch (Throwable $e) {
            error_log('notifier mail: ' . $e->getMessage());
        }
    }
}