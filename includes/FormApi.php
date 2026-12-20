<?php
// includes/FormApi.php

declare(strict_types=1);

/**
 * Shared helpers for the public form endpoints (api/contact.php, api/review.php).
 * Every reply is JSON: { ok: bool, message: string, errors?: { field: message } }
 */
final class FormApi
{
    private function __construct() {}

    /** @param array<string,string> $errors */
    public static function respond(bool $ok, string $message, array $errors = [], int $status = 200): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }

        $payload = ['ok' => $ok, 'message' => $message];
        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** Runs the common checks. Returns normally only for a valid-looking request. */
    public static function guard(string $purpose): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            self::respond(false, 'Method not allowed.', [], 405);
        }

        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 20000) {
            self::respond(false, 'Your submission is too large.', [], 413);
        }

        if (!self::sameOrigin()) {
            self::respond(false, 'This request was blocked.', [], 403);
        }

        // Honeypot: real visitors never see this field. Pretend success so bots learn nothing.
        if (trim((string) ($_POST['homepage_url'] ?? '')) !== '') {
            self::respond(true, 'Thank you! Your submission was received.');
        }

        try {
            $valid = FormGuard::verify((string) ($_POST['form_token'] ?? ''), $purpose);
        } catch (Throwable $e) {
            error_log('FormGuard: ' . $e->getMessage());
            self::respond(false, 'This form is temporarily unavailable.', [], 503);
        }

        if (!$valid) {
            self::respond(false, 'This form expired or was submitted too quickly. Please reload the page and try again.', [], 400);
        }
    }

    /** Single-line text: control characters removed, whitespace collapsed, trimmed. */
    public static function line(string $key): string
    {
        $value = $_POST[$key] ?? '';
        if (!is_string($value)) {
            return '';
        }
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        return trim((string) preg_replace('/\s{2,}/u', ' ', $value));
    }

    /** Multi-line text: newlines kept, other control characters removed, blank lines limited. */
    public static function multiline(string $key): string
    {
        $value = $_POST[$key] ?? '';
        if (!is_string($value)) {
            return '';
        }
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/[^\P{C}\n]+/u', '', $value) ?? '';
        return trim((string) preg_replace('/\n{3,}/', "\n\n", $value));
    }

    /** The connecting address (never trusts X-Forwarded-For). */
    public static function ip(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
    }

    public static function userAgent(): string
    {
        $agent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        return substr((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $agent), 0, 255);
    }

    /** If the browser sent Origin/Referer, its host must be this site. */
    private static function sameOrigin(): bool
    {
        $source = (string) ($_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? ''));
        if ($source === '') {
            return true;   // non-browser clients are still stopped by the token and limits
        }

        $sourceHost = strtolower((string) parse_url($source, PHP_URL_HOST));
        $siteHost   = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $reqHost    = strtolower((string) parse_url('//' . (string) ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));

        return $sourceHost !== '' && ($sourceHost === $siteHost || $sourceHost === $reqHost);
    }
}