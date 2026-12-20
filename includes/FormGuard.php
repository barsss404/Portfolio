<?php
// includes/FormGuard.php

declare(strict_types=1);

/**
 * Stateless, signed form tokens for the PUBLIC forms (contact + review).
 * A token proves the form was loaded from this site a few seconds to two hours ago.
 * It needs APP_KEY in .env (at least 32 characters).
 *
 *   Form:    <input type="hidden" name="form_token" value="<?= e(FormGuard::token('contact')) ?>">
 *   Server:  FormGuard::verify($_POST['form_token'] ?? '', 'contact')
 */
final class FormGuard
{
    private const MIN_KEY_LENGTH = 32;

    private function __construct() {}

    public static function isConfigured(): bool
    {
        return strlen((string) Env::get('APP_KEY', '')) >= self::MIN_KEY_LENGTH;
    }

    public static function token(string $purpose): string
    {
        $time = time();
        return $time . '.' . self::sign($purpose, $time);
    }

    /** True only if the signature matches and the token is between $minAge and $maxAge seconds old. */
    public static function verify(string $token, string $purpose, int $minAge = 3, int $maxAge = 7200): bool
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2 || !ctype_digit($parts[0])) {
            return false;
        }

        $time = (int) $parts[0];
        $age  = time() - $time;
        if ($age < $minAge || $age > $maxAge) {
            return false;
        }

        return hash_equals(self::sign($purpose, $time), $parts[1]);
    }

    private static function sign(string $purpose, int $time): string
    {
        $key = (string) Env::get('APP_KEY', '');
        if (strlen($key) < self::MIN_KEY_LENGTH) {
            throw new RuntimeException('APP_KEY is missing or too short in .env (generate one with: php -r "echo bin2hex(random_bytes(32));").');
        }
        return hash_hmac('sha256', $purpose . '|' . $time, $key);
    }
}