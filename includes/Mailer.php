<?php
// includes/Mailers.php

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Sends email through your existing PHPMailer folder using the MAIL_* values in .env.
 * Every attempt is recorded in the mail_log table (never the password).
 */
final class Mailer
{
    private function __construct() {}

    private static function libDir(): string
    {
        return (string) config('app.paths.phpmailer');
    }

    public static function isConfigured(): bool
    {
        return trim((string) Env::get('MAIL_USERNAME', '')) !== ''
            && trim((string) Env::get('MAIL_PASSWORD', '')) !== ''
            && is_file(self::libDir() . '/PHPMailer.php');
    }

    public static function adminEmail(): string
    {
        $email = trim((string) Env::get('ADMIN_NOTIFY_EMAIL', ''));
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : '';
    }

    /**
     * @param array{type?:string,related_type?:string,related_id?:int,reply_to?:string,reply_name?:string,to_name?:string} $opts
     * @return array{ok:bool,error:?string}
     */
    public static function send(string $to, string $subject, string $html, string $text = '', array $opts = []): array
    {
        if (!self::isConfigured()) {
            return ['ok' => false, 'error' => 'not_configured'];
        }
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'error' => 'Invalid recipient address.'];
        }

        $subject = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $subject));
        $dir     = self::libDir();
        require_once $dir . '/Exception.php';
        require_once $dir . '/PHPMailer.php';
        require_once $dir . '/SMTP.php';

        $mail = new PHPMailer(true);

        try {
            $username = trim((string) Env::get('MAIL_USERNAME', ''));
            $from     = trim((string) Env::get('MAIL_FROM_ADDRESS', ''));
            $fromName = trim((string) Env::get('MAIL_FROM_NAME', '')) ?: Site::setting('full_name', 'Portfolio');

            $mail->isSMTP();
            $mail->Host       = (string) Env::get('MAIL_HOST', 'smtp.gmail.com');
            $mail->Port       = Env::int('MAIL_PORT', 587);
            $mail->SMTPAuth   = true;
            $mail->Username   = $username;
            $mail->Password   = str_replace(' ', '', (string) Env::get('MAIL_PASSWORD', ''));   // Google shows app passwords with spaces
            $mail->Timeout    = 12;
            $mail->CharSet    = 'UTF-8';
            $mail->SMTPDebug  = 0;

            $encryption = strtolower((string) Env::get('MAIL_ENCRYPTION', 'tls'));
            if ($encryption === 'ssl') {
                $mail->SMTPSecure = 'ssl';
            } elseif ($encryption === 'tls') {
                $mail->SMTPSecure = 'tls';
            } else {
                $mail->SMTPSecure  = '';
                $mail->SMTPAutoTLS = false;
            }

            $mail->setFrom($from !== '' ? $from : $username, $fromName);
            $mail->addAddress($to, (string) ($opts['to_name'] ?? ''));

            $replyTo = (string) ($opts['reply_to'] ?? '');
            if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL) !== false) {
                $mail->addReplyTo($replyTo, (string) ($opts['reply_name'] ?? ''));
            }

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $html;
            $mail->AltBody = $text !== '' ? $text : trim(strip_tags($html));

            $mail->send();
            self::log($opts, $to, $subject, true, null);
            return ['ok' => true, 'error' => null];
        } catch (Throwable $e) {
            $error = $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
            $error = substr($error, 0, 500);
            self::log($opts, $to, $subject, false, $error);
            return ['ok' => false, 'error' => $error];
        }
    }

    /** Wraps content in a simple, safe email layout. $innerHtml must already be escaped. */
    public static function layout(string $title, string $innerHtml, ?string $buttonUrl = null, string $buttonLabel = 'Open'): string
    {
        $site   = e(Site::setting('full_name', 'Portfolio'));
        $button = '';
        if ($buttonUrl !== null) {
            $button = '<p style="margin:24px 0 0"><a href="' . e($buttonUrl) . '" style="display:inline-block;padding:12px 22px;background:#4F46E5;color:#ffffff;text-decoration:none;border-radius:999px;font-weight:700">' . e($buttonLabel) . '</a></p>';
        }

        return '<!doctype html><html><body style="margin:0;padding:24px;background:#f4f3ef;font-family:Arial,Helvetica,sans-serif;color:#0f1530">'
            . '<div style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:16px;padding:32px;border:1px solid #e6e1d6">'
            . '<p style="margin:0 0 6px;font-size:12px;letter-spacing:.14em;text-transform:uppercase;color:#4F46E5">' . $site . '</p>'
            . '<h1 style="margin:0 0 20px;font-size:22px;line-height:1.3">' . e($title) . '</h1>'
            . $innerHtml . $button
            . '</div><p style="text-align:center;font-size:12px;color:#6b7090;margin:16px 0 0">Sent automatically from your portfolio website.</p>'
            . '</body></html>';
    }

    /** @param array<string,string> $rows label => value (escaped here) */
    public static function table(array $rows): string
    {
        $html = '<table style="width:100%;border-collapse:collapse;font-size:15px">';
        foreach ($rows as $label => $value) {
            $html .= '<tr><td style="padding:8px 12px 8px 0;color:#6b7090;width:110px;vertical-align:top">' . e($label)
                . '</td><td style="padding:8px 0;font-weight:600">' . e($value) . '</td></tr>';
        }
        return $html . '</table>';
    }

    public static function quote(string $text): string
    {
        return '<blockquote style="margin:20px 0 0;padding:14px 18px;background:#f4f3ef;border-left:4px solid #4F46E5;border-radius:8px;font-size:15px;line-height:1.6">'
            . nl2br(e($text), false) . '</blockquote>';
    }

    /** @param array<string,mixed> $opts */
    private static function log(array $opts, string $to, string $subject, bool $ok, ?string $error): void
    {
        try {
            Database::execute(
                'INSERT INTO mail_log (mail_type, recipient, subject, status, error_message, related_type, related_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    substr((string) ($opts['type'] ?? 'general'), 0, 40),
                    substr($to, 0, 190),
                    substr($subject, 0, 255),
                    $ok ? 'sent' : 'failed',
                    $error,
                    isset($opts['related_type']) ? substr((string) $opts['related_type'], 0, 40) : null,
                    isset($opts['related_id']) ? (int) $opts['related_id'] : null,
                ]
            );
        } catch (Throwable $e) {
            error_log('mail_log: ' . $e->getMessage());
        }
    }
}