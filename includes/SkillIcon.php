<?php
// includes/SkillIcon.php

declare(strict_types=1);

/**
 * Draws the icon of a skill: an uploaded image first, then a font icon class, then (optionally) the first letter.
 * Queries that need it add SkillIcon::SELECT to the column list and SkillIcon::JOIN after "FROM skills s ...".
 */
final class SkillIcon
{
    public const SELECT = 'im.stored_name AS icon_name, im.folder AS icon_folder, im.visibility AS icon_visibility';
    public const JOIN   = 'LEFT JOIN media im ON im.id = s.icon_media_id AND im.deleted_at IS NULL';

    private function __construct() {}

    /** Public URL of the uploaded icon, or null. */
    public static function url(array $skill): ?string
    {
        if (empty($skill['icon_name'])) {
            return null;
        }
        return Media::url([
            'stored_name' => $skill['icon_name'],
            'folder'      => $skill['icon_folder'] ?? 'skills',
            'visibility'  => $skill['icon_visibility'] ?? 'public',
        ]);
    }

    /**
     * Safe HTML for the icon. The size is set in CSS (--icon-size), so it is the same everywhere.
     * @param array<string,mixed> $skill needs icon_class and name (and the SELECT columns above for uploaded icons)
     * @param bool $letterFallback draw the first letter when the skill has no icon at all
     */
    public static function html(array $skill, string $class = '', bool $letterFallback = true): string
    {
        $classes = trim('skill-icon ' . $class);
        $url     = self::url($skill);

        if ($url !== null) {
            return '<img class="' . e($classes) . ' skill-icon--img img-fluid" src="' . e($url) . '" alt="" width="32" height="32" loading="lazy" decoding="async">';
        }

        $icon = trim((string) ($skill['icon_class'] ?? ''));
        if ($icon !== '') {
            return '<i class="' . e($classes . ' ' . $icon) . '" aria-hidden="true"></i>';
        }

        if (!$letterFallback) {
            return '';
        }
        $letter = mb_strtoupper(mb_substr(trim((string) ($skill['name'] ?? '?')), 0, 1));
        return '<span class="' . e($classes) . ' skill-icon--letter" aria-hidden="true">' . e($letter) . '</span>';
    }
}