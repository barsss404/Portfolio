<?php
// includes/Slug.php

declare(strict_types=1);

/**
 * URL-friendly slugs ("My Cool Project!" -> "my-cool-project") that are unique per table.
 */
final class Slug
{
    /** Tables whose slug column may be checked. A fixed list, never built from user input. */
    private const TABLES = ['projects', 'skills', 'skill_categories', 'project_categories', 'achievement_categories'];

    private function __construct() {}

    public static function make(string $text, int $max = 100): string
    {
        $text = trim($text);

        if (function_exists('transliterator_transliterate')) {
            $converted = transliterator_transliterate('Any-Latin; Latin-ASCII', $text);
            if (is_string($converted)) {
                $text = $converted;
            }
        } elseif (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if (is_string($converted)) {
                $text = $converted;
            }
        }

        $text = (string) preg_replace('/[^a-z0-9]+/', '-', strtolower($text));
        $text = trim(substr(trim($text, '-'), 0, max(1, $max)), '-');

        return $text !== '' ? $text : 'item';
    }

    /** A slug that no other row in $table uses (adds -2, -3, ... when needed). */
    public static function unique(string $table, string $text, ?int $ignoreId = null, int $max = 100): string
    {
        if (!in_array($table, self::TABLES, true)) {
            throw new InvalidArgumentException('Unknown table for slugs.');
        }

        $base = self::make($text, $max - 6);   // leaves room for a "-123" suffix
        $slug = $base;

        for ($n = 2; $n <= 500; $n++) {
            $taken = (int) Database::fetchValue("SELECT COUNT(*) FROM `$table` WHERE slug = ? AND id <> ?", [$slug, $ignoreId ?? 0]);
            if ($taken === 0) {
                return $slug;
            }
            $slug = $base . '-' . $n;
        }

        return $base . '-' . bin2hex(random_bytes(3));
    }
}
