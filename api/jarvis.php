<?php
// api/jarvis.php

declare(strict_types=1);

/**
 * POST endpoint of Jarvis (JSON in, JSON out).
 * Checks: method, size, same origin, signed token, switch + key, flood limits. History is kept by the
 * visitor's browser only (nothing about the conversation is stored on the server).
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$send = static function (array $payload, int $status = 200): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
$fail = static function (string $message, int $status, array $extra = []) use ($send): never {
    $send(['ok' => false, 'message' => $message] + $extra, $status);
};

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    $fail('Method not allowed.', 405);
}
if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 8000) {
    $fail('That message is too large.', 413);
}

// The browser must come from this site
$source = (string) ($_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? ''));
if ($source !== '') {
    $from = strtolower((string) parse_url($source, PHP_URL_HOST));
    $site = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
    $req  = strtolower((string) parse_url('//' . (string) ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
    if ($from === '' || ($from !== $site && $from !== $req)) {
        $fail('This request was blocked.', 403);
    }
}

$data = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($data)) {
    $fail('Invalid request.', 400);
}

if (!Jarvis::isReady()) {
    $fail('Jarvis is resting right now. Please use the contact form instead.', 503);
}

try {
    $valid = FormGuard::verify((string) ($data['token'] ?? ''), 'jarvis', 1, 86400);
} catch (Throwable $e) {
    error_log('Jarvis token: ' . $e->getMessage());
    $fail('Jarvis is resting right now.', 503);
}
if (!$valid) {
    $fail('This page has been open for a long time. Please reload it to continue.', 400, ['expired' => true]);
}

// ---------- The visitor's message ----------
$message = is_string($data['message'] ?? null) ? $data['message'] : '';
$message = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', $message));
if ($message === '' || mb_strlen($message) > Jarvis::MAX_INPUT) {
    $fail('Please write a message of up to ' . Jarvis::MAX_INPUT . ' characters.', 422);
}

// ---------- Flood limits (generous, they only stop abuse) ----------
$ip = FormApi::ip();
try {
    if (!RateLimiter::allow('jv_ip_min', $ip, 12, 600) || !RateLimiter::allow('jv_ip_day', $ip, 120, 86400)) {
        $fail('You have asked quite a lot already. Please come back a little later, or use the contact form.', 429);
    }
} catch (Throwable $e) {
    error_log('Jarvis limiter: ' . $e->getMessage());
}

// ---------- Earlier turns (role "u" = visitor, "j" = Jarvis) ----------
$history = [];
$turns   = is_array($data['history'] ?? null) ? $data['history'] : [];
foreach (array_slice($turns, -Jarvis::MAX_HISTORY) as $turn) {
    if (!is_array($turn)) {
        continue;
    }
    $role = (string) ($turn['role'] ?? '');
    $text = is_string($turn['content'] ?? null) ? trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', $turn['content'])) : '';
    if (($role !== 'u' && $role !== 'j') || $text === '') {
        continue;
    }
    $history[] = ['role' => $role, 'content' => mb_substr($text, 0, 600)];
}

try {
    $result = Jarvis::reply($history, $message);
    $send(['ok' => true] + $result);
} catch (Throwable $e) {
    error_log('Jarvis reply: ' . $e->getMessage());
    $busy = $e->getCode() === 429;
    $fail(
        $busy
            ? 'I am handling a lot of requests at the moment. Please try again in a minute.'
            : 'I could not reach my systems just now. Please try again in a moment, or use the contact form.',
        $busy ? 429 : 502
    );
}