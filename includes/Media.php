<?php
// includes/Media.php

declare(strict_types=1);

/**
 * Turns media rows (from the media table) into public URLs.
 * Public uploads live in uploads/{folder}/{stored_name}. Private files are never linked.
 */
final class Media
{
    private const MANUAL_EXT = ['jpg', 'jpeg', 'png', 'webp'];

    private function __construct() {}

    /**
     * Public URL of an uploaded file, or null if it is private, unsafe or missing on disk.
     * @param array<string,mixed> $row needs: stored_name, folder, visibility
     */
    public static function url(array $row): ?string
    {
        if (($row['visibility'] ?? 'public') !== 'public') {
            return null;
        }

        $folder = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($row['folder'] ?? 'general')) ?: 'general';
        $file   = basename((string) ($row['stored_name'] ?? ''));

        if ($file === '' || $file[0] === '.') {
            return null;
        }
        if (!is_file(BASE_PATH . '/uploads/' . $folder . '/' . $file)) {
            return null;
        }

        return url('uploads/' . $folder . '/' . rawurlencode($file));
    }

    /** @param array<string,mixed> $row needs: mime_type */
    public static function isImage(array $row): bool
    {
        return str_starts_with((string) ($row['mime_type'] ?? ''), 'image/');
    }

    /**
     * Manual fallback: Images/achievements/{base}.{jpg|jpeg|png|webp}
     * Example base: "achievement-1-certificate". Returns a URL or null.
     */
    public static function manual(string $base): ?string
    {
        $base = preg_replace('/[^A-Za-z0-9_-]/', '', $base) ?? '';
        if ($base === '') {
            return null;
        }

        foreach (self::MANUAL_EXT as $ext) {
            $path = BASE_PATH . '/Images/achievements/' . $base . '.' . $ext;
            if (is_file($path)) {
                return url('Images/achievements/' . $base . '.' . $ext) . '?v=' . (int) @filemtime($path);
            }
        }
        return null;
    }
}