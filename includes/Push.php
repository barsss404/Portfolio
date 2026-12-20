<?php
// includes/Push.php

declare(strict_types=1);

/**
 * Web Push without any library: VAPID (ES256 JWT) + RFC 8291 "aes128gcm" message encryption,
 * using only PHP's openssl and curl extensions. Subscriptions live in push_subscriptions,
 * delivery results in push_deliveries. Nothing here ever throws into the caller's page.
 */
final class Push
{
    /** DER prefix of an EC P-256 SubjectPublicKeyInfo; the 65-byte public point follows it. */
    private const SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public const MAX_DEVICES = 20;

    private function __construct() {}

    /* ===================== Encoding helpers ===================== */

    public static function b64u(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    public static function b64uDecode(string $text): string
    {
        $text = strtr($text, '-_', '+/');
        $pad  = strlen($text) % 4;
        if ($pad > 0) {
            $text .= str_repeat('=', 4 - $pad);
        }
        $raw = base64_decode($text, true);
        return $raw === false ? '' : $raw;
    }

    private static function pem(string $label, string $der): string
    {
        return "-----BEGIN $label-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END $label-----\n";
    }

    /* ===================== Status ===================== */

    public static function isSupported(): bool
    {
        return extension_loaded('openssl') && extension_loaded('curl')
            && function_exists('openssl_pkey_derive') && function_exists('hash_hkdf')
            && in_array('aes-128-gcm', openssl_get_cipher_methods(), true);
    }

        /** @return array<int,string> what this PHP is missing for push (empty when everything is there) */
    public static function missing(): array
    {
        $out = [];
        if (!extension_loaded('openssl')) {
            $out[] = 'the openssl extension is not loaded';
        } else {
            if (!function_exists('openssl_pkey_derive')) {
                $out[] = 'openssl_pkey_derive() is missing (PHP is too old)';
            }
            if (!in_array('aes-128-gcm', openssl_get_cipher_methods(), true)) {
                $out[] = 'the aes-128-gcm cipher is not available in this OpenSSL';
            }
        }
        if (!extension_loaded('curl')) {
            $out[] = 'the curl extension is not loaded';
        }
        if (!function_exists('hash_hkdf')) {
            $out[] = 'hash_hkdf() is missing';
        }
        return $out;
    }

    public static function publicKey(): string
    {
        return trim((string) Env::get('VAPID_PUBLIC_KEY', ''));
    }

    private static function privateKey(): string
    {
        return trim((string) Env::get('VAPID_PRIVATE_KEY', ''));
    }

    public static function isConfigured(): bool
    {
        return self::isSupported()
            && strlen(self::b64uDecode(self::publicKey())) === 65
            && strlen(self::b64uDecode(self::privateKey())) === 32;
    }

    private static function subject(): string
    {
        $subject = trim((string) Env::get('VAPID_SUBJECT', ''));
        if (preg_match('#^(mailto:|https://)#', $subject) !== 1) {
            $mail    = Mailer::adminEmail();
            $subject = 'mailto:' . ($mail !== '' ? $mail : 'admin@example.com');
        }
        return $subject;
    }

    /* ===================== Keys ===================== */

    /** @return array{pub:string,d:string,key:\OpenSSLAsymmetricKey}|null a fresh P-256 key pair (raw bytes) */
    private static function newKey(): ?array
    {
        $key = @openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($key === false) {
            return null;
        }
        $details = openssl_pkey_get_details($key);
        if (!is_array($details) || !isset($details['ec']['x'], $details['ec']['y'], $details['ec']['d'])) {
            return null;
        }
        $x = str_pad((string) $details['ec']['x'], 32, "\0", STR_PAD_LEFT);
        $y = str_pad((string) $details['ec']['y'], 32, "\0", STR_PAD_LEFT);
        $d = str_pad((string) $details['ec']['d'], 32, "\0", STR_PAD_LEFT);

        return ['pub' => "\x04" . $x . $y, 'd' => $d, 'key' => $key];
    }

    /** @return array{public:string,private:string}|null new VAPID keys as URL-safe base64 text for .env */
    public static function generateKeys(): ?array
    {
        if (!self::isSupported()) {
            return null;
        }
        $pair = self::newKey();
        return $pair === null ? null : ['public' => self::b64u($pair['pub']), 'private' => self::b64u($pair['d'])];
    }

    private static function vapidAuthorization(string $endpoint): ?string
    {
        $parts = parse_url($endpoint);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        $audience = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');

        $input = self::b64u((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256']))
            . '.' . self::b64u((string) json_encode(['aud' => $audience, 'exp' => time() + 43200, 'sub' => self::subject()], JSON_UNESCAPED_SLASHES));

        $pub = self::b64uDecode(self::publicKey());
        $d   = self::b64uDecode(self::privateKey());
        $der = hex2bin('30770201010420') . $d . hex2bin('a00a06082a8648ce3d030107a144034200') . $pub;
        $key = openssl_pkey_get_private(self::pem('EC PRIVATE KEY', $der));
        if ($key === false) {
            return null;
        }

        $signature = '';
        if (!openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        return 'vapid t=' . $input . '.' . self::b64u(self::derToRaw($signature)) . ', k=' . self::publicKey();
    }

    /** Converts an ASN.1 DER ECDSA signature to the raw 64-byte r||s form that JWT needs. */
    private static function derToRaw(string $der): string
    {
        $pos = 2;
        if ((ord($der[1]) & 0x80) !== 0) {
            $pos += ord($der[1]) & 0x7f;
        }
        $rLen = ord($der[$pos + 1]);
        $r    = substr($der, $pos + 2, $rLen);
        $pos += 2 + $rLen;
        $sLen = ord($der[$pos + 1]);
        $s    = substr($der, $pos + 2, $sLen);

        return str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT) . str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
    }

    /* ===================== Encryption (RFC 8291, aes128gcm) ===================== */

    private static function encrypt(string $payload, string $uaPublic, string $authSecret): ?string
    {
        if (strlen($uaPublic) !== 65 || $uaPublic[0] !== "\x04" || strlen($authSecret) < 16) {
            return null;
        }

        $local = self::newKey();
        $peer  = openssl_pkey_get_public(self::pem('PUBLIC KEY', hex2bin(self::SPKI_PREFIX) . $uaPublic));
        if ($local === null || $peer === false) {
            return null;
        }

        $secret = openssl_pkey_derive($peer, $local['key'], 32);
        if ($secret === false) {
            return null;
        }

        $salt  = random_bytes(16);
        $ikm   = hash_hkdf('sha256', $secret, 32, "WebPush: info\0" . $uaPublic . $local['pub'], $authSecret);
        $cek   = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);

        $tag    = '';
        $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cipher === false) {
            return null;
        }

        return $salt . pack('N', 4096) . chr(65) . $local['pub'] . $cipher . $tag;
    }

    /* ===================== Sending ===================== */

    /**
     * Sends one encrypted message to one subscription.
     * @param array<string,mixed> $sub row of push_subscriptions
     * @return array{status:string,http:int,error:string} status: sent | failed | expired
     */
    private static function sendOne(array $sub, string $json): array
    {
        $endpoint = (string) $sub['endpoint'];
        $body     = self::encrypt($json, self::b64uDecode((string) $sub['p256dh']), self::b64uDecode((string) $sub['auth_key']));
        $auth     = self::vapidAuthorization($endpoint);
        if ($body === null || $auth === null) {
            return ['status' => 'failed', 'http' => 0, 'error' => 'Could not encrypt or sign the message (check the VAPID keys).'];
        }

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/octet-stream',
                'Content-Encoding: aes128gcm',
                'TTL: 86400',
                'Urgency: normal',
                'Authorization: ' . $auth,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        ]);
        curl_exec($ch);
        $code  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        unset($ch);

        if ($code >= 200 && $code < 300) {
            return ['status' => 'sent', 'http' => $code, 'error' => ''];
        }
        if ($code === 404 || $code === 410) {
            return ['status' => 'expired', 'http' => $code, 'error' => 'The device unsubscribed or the subscription expired.'];
        }
        return ['status' => 'failed', 'http' => $code, 'error' => mb_substr($error !== '' ? $error : 'The push service answered with HTTP ' . $code . '.', 0, 300)];
    }

    /**
     * Sends a notification to every active device and records each result.
     * Never throws. Returns how many devices accepted the message.
     */
    public static function sendToAll(int $notificationId, string $title, string $body, string $link): int
    {
        try {
            if (!self::isConfigured()) {
                return 0;
            }
            $subs = Database::fetchAll(
                'SELECT id, endpoint, p256dh, auth_key FROM push_subscriptions WHERE expired_at IS NULL ORDER BY id LIMIT ' . self::MAX_DEVICES
            );
            if ($subs === []) {
                return 0;
            }

            $json = (string) json_encode([
                'title' => mb_substr($title, 0, 100),
                'body'  => mb_substr($body, 0, 300),
                'url'   => $link,
                'tag'   => 'portfolio-' . $notificationId,
                'icon'  => url('admin/pwa-icon.php?size=192'),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            $sent = 0;
            foreach ($subs as $sub) {
                $result = self::sendOne($sub, $json);

                Database::execute(
                    'INSERT INTO push_deliveries (notification_id, subscription_id, status, http_status, error) VALUES (?, ?, ?, ?, ?)',
                    [$notificationId, (int) $sub['id'], $result['status'], $result['http'] > 0 ? $result['http'] : null, $result['error'] !== '' ? $result['error'] : null]
                );

                if ($result['status'] === 'sent') {
                    $sent++;
                    Database::execute('UPDATE push_subscriptions SET last_used_at = NOW() WHERE id = ?', [(int) $sub['id']]);
                } elseif ($result['status'] === 'expired') {
                    Database::execute('UPDATE push_subscriptions SET expired_at = NOW() WHERE id = ?', [(int) $sub['id']]);
                }
            }
            return $sent;
        } catch (Throwable $e) {
            error_log('Push::sendToAll: ' . $e->getMessage());
            return 0;
        }
    }

    /* ===================== Devices ===================== */

    /** @return array{ok:bool,error:string} */
    public static function subscribe(int $adminId, string $endpoint, string $p256dh, string $auth, string $userAgent): array
    {
        $parts = parse_url($endpoint);
        $host  = is_array($parts) ? (string) ($parts['host'] ?? '') : '';
        if (
            strlen($endpoint) > 2000 || !is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || $host === '' || !str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP) !== false
        ) {
            return ['ok' => false, 'error' => 'That subscription address is not valid.'];
        }
        if (strlen(self::b64uDecode($p256dh)) !== 65 || strlen(self::b64uDecode($auth)) < 16) {
            return ['ok' => false, 'error' => 'The device keys are not valid.'];
        }

        $hash   = hash('sha256', $endpoint);
        $active = (int) Database::fetchValue('SELECT COUNT(*) FROM push_subscriptions WHERE expired_at IS NULL AND endpoint_hash <> ?', [$hash]);
        if ($active >= self::MAX_DEVICES) {
            return ['ok' => false, 'error' => 'Too many devices are registered. Remove an old one first.'];
        }

        Database::execute(
            'INSERT INTO push_subscriptions (admin_id, endpoint, endpoint_hash, p256dh, auth_key, user_agent)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE admin_id = VALUES(admin_id), p256dh = VALUES(p256dh), auth_key = VALUES(auth_key),
                                     user_agent = VALUES(user_agent), expired_at = NULL',
            [$adminId, $endpoint, $hash, $p256dh, $auth, mb_substr($userAgent, 0, 255)]
        );
        return ['ok' => true, 'error' => ''];
    }

    public static function unsubscribeEndpoint(string $endpoint): bool
    {
        return Database::execute('DELETE FROM push_subscriptions WHERE endpoint_hash = ?', [hash('sha256', $endpoint)]) > 0;
    }

    public static function removeDevice(int $id): bool
    {
        return Database::execute('DELETE FROM push_subscriptions WHERE id = ?', [$id]) > 0;
    }

    /** @return array<int,array<string,mixed>> */
    public static function devices(): array
    {
        return Database::fetchAll('SELECT id, user_agent, created_at, last_used_at, expired_at FROM push_subscriptions ORDER BY id DESC');
    }

    /** @return array<int,array<string,mixed>> */
    public static function recentDeliveries(int $limit = 10): array
    {
        return Database::fetchAll(
            'SELECT d.status, d.http_status, d.error, d.created_at, n.title
               FROM push_deliveries d JOIN notifications n ON n.id = d.notification_id
              ORDER BY d.id DESC LIMIT ' . max(1, $limit)
        );
    }

    /** A readable device name from a user-agent string (best effort). */
    public static function deviceLabel(?string $userAgent): string
    {
        $ua = (string) $userAgent;
        $os = match (true) {
            str_contains($ua, 'iPhone')  => 'iPhone',
            str_contains($ua, 'iPad')    => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Macintosh') => 'Mac',
            str_contains($ua, 'Linux')   => 'Linux',
            default                      => 'Unknown device',
        };
        $browser = match (true) {
            str_contains($ua, 'Edg/')    => 'Edge',
            str_contains($ua, 'OPR/')    => 'Opera',
            str_contains($ua, 'Firefox') => 'Firefox',
            str_contains($ua, 'Chrome')  => 'Chrome',
            str_contains($ua, 'Safari')  => 'Safari',
            default                      => '',
        };
        return $browser !== '' ? $os . ' · ' . $browser : $os;
    }
}