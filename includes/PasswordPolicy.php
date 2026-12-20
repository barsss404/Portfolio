<?php
// includes/PasswordPolicy.php

declare(strict_types=1);

/**
 * Password rules for the admin account (same rules as cli/create-admin.php).
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 12;
    public const MAX_BYTES  = 72;   // bcrypt silently ignores anything longer

    private function __construct() {}

    /**
     * @param string ...$forbidden words the password must not contain (username, email name)
     * @return string|null a problem description, or null if the password is acceptable
     */
    public static function problem(string $password, string ...$forbidden): ?string
    {
        if ($password === '') {
            return 'Please enter a password.';
        }
        if (strlen($password) < self::MIN_LENGTH) {
            return 'Use at least ' . self::MIN_LENGTH . ' characters.';
        }
        if (strlen($password) > self::MAX_BYTES) {
            return 'Use at most ' . self::MAX_BYTES . ' characters.';
        }

        foreach ($forbidden as $word) {
            $word = trim($word);
            if (mb_strlen($word) >= 3 && mb_stripos($password, $word) !== false) {
                return 'The password must not contain your username or email name.';
            }
        }

        $classes = (preg_match('/[a-z]/', $password) ? 1 : 0)
            + (preg_match('/[A-Z]/', $password) ? 1 : 0)
            + (preg_match('/\d/', $password) ? 1 : 0)
            + (preg_match('/[^a-zA-Z\d]/', $password) ? 1 : 0);
        if ($classes < 3) {
            return 'Mix at least three of: lowercase, UPPERCASE, numbers, symbols.';
        }

        $common = ['password1234', 'password12345', '123456789012', 'qwerty123456', 'administrator', 'welcome12345'];
        if (in_array(strtolower($password), $common, true)) {
            return 'That password is too common.';
        }

        return null;
    }
}