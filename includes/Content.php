<?php
// includes/Content.php

declare(strict_types=1);

/**
 * Editable text blocks stored in the site_content table (about, currently, skills, ...).
 * Titles use *word* for the italic accent word. Bodies use blank lines between paragraphs.
 */
final class Content
{
    /** @var array<string,array<string,mixed>|null> */
    private static array $cache = [];

    private function __construct() {}

    /** @return array<string,mixed>|null title, subtitle, body, extra (null if missing or unpublished) */
    public static function block(string $key): ?array
    {
        if (!array_key_exists($key, self::$cache)) {
            try {
                self::$cache[$key] = Database::fetchOne(
                    'SELECT title, subtitle, body, extra FROM site_content WHERE content_key = ? AND is_published = 1',
                    [$key]
                );
            } catch (Throwable) {
                self::$cache[$key] = null;
            }
        }
        return self::$cache[$key];
    }

    /** Escapes the text, then turns *word* into <em>word</em>. Safe to echo. */
    public static function heading(string $text): string
    {
        return (string) preg_replace('/\*([^*\r\n]+)\*/u', '<em>$1</em>', e($text));
    }

    /** @return array<int,string> escaped paragraphs (HTML-safe, single line breaks kept) */
    public static function paragraphs(string $text): array
    {
        $parts  = preg_split('/(?:\r\n|\r|\n){2,}/', trim($text)) ?: [];
        $result = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '') {
                $result[] = nl2br(e($part), false);
            }
        }
        return $result;
    }
}