<?php
// admin/push-api.php

declare(strict_types=1);

/**
 * JSON endpoint used by assets/js/admin-push.js to register or remove this device.
 * POST only, signed-in admin only, CSRF token in the X-CSRF-Token header.
 */

require dirname(__DIR__) . '/includes/bootstrap.php';

$admin = Auth::require(true);

$reply = static function (bool $ok, string $message, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    $reply(false, 'Method not allowed.', 405);
}
if (!Session::verifyCsrf(Session::requestCsrf())) {
    $reply(false, 'Your page expired. Please reload and try again.', 403);
}
if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 10000) {
    $reply(false, 'The request is too large.', 413);
}

$data = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($data)) {
    $reply(false, 'Invalid request.', 400);
}

try {
    $action   = (string) ($data['action'] ?? '');
    $endpoint = (string) ($data['endpoint'] ?? '');

    if ($action === 'subscribe') {
        if (!Push::isConfigured()) {
            $reply(false, 'Push is not set up on the server yet (VAPID keys missing).', 409);
        }
        $keys   = is_array($data['keys'] ?? null) ? $data['keys'] : [];
        $result = Push::subscribe((int) $admin['id'], $endpoint, (string) ($keys['p256dh'] ?? ''), (string) ($keys['auth'] ?? ''), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if ($result['ok']) {
            Activity::log('push_device_added', 'push', null, 'Registered a device for phone notifications');
            $reply(true, 'This device will now receive notifications.');
        }
        $reply(false, $result['error'], 422);
    }

    if ($action === 'unsubscribe') {
        Push::unsubscribeEndpoint($endpoint);
        Activity::log('push_device_removed', 'push', null, 'Removed a device from phone notifications');
        $reply(true, 'This device was removed.');
    }

    $reply(false, 'Unknown action.', 400);
} catch (Throwable $e) {
    error_log('admin/push-api: ' . $e->getMessage());
    $reply(false, 'That action could not be completed.', 500);
}