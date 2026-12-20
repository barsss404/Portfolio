<?php
// includes/Site.php

declare(strict_types=1);

/**
 * Site-wide data helpers: settings, social links, section registry.
 * Settings are loaded with ONE query per request and cached.
 */
final class Site
{
    /**
     * Page sections in display order. 'nav' => shown in the header menu.
     * 'batch' => which batch builds the real section (used by placeholders).
     */
    private const SECTIONS = [
        'hero'         => ['label' => 'Home',         'nav' => false, 'batch' => 5],
        'about'        => ['label' => 'About',        'nav' => true,  'batch' => 6],
        'skills'       => ['label' => 'Skills',       'nav' => true,  'batch' => 6],
        'experience'   => ['label' => 'Experience',   'nav' => true,  'batch' => 6],
        'education'    => ['label' => 'Education',    'nav' => false, 'batch' => 7],
        'achievements' => ['label' => 'Achievements', 'nav' => true,  'batch' => 7],
        'projects'     => ['label' => 'Projects',     'nav' => true,  'batch' => 8],
        'resume'       => ['label' => 'Resume',       'nav' => false, 'batch' => 9],
        'reviews'      => ['label' => 'Reviews',      'nav' => false, 'batch' => 9],
        'contact'      => ['label' => 'Contact',      'nav' => true,  'batch' => 9],
    ];

    /** @var array<string,string>|null */
    private static ?array $settings = null;

    /** @var array<int,array<string,mixed>>|null */
    private static ?array $social = null;

    private function __construct() {}

    public static function setting(string $key, string $default = ''): string
    {
        if (self::$settings === null) {
            self::$settings = [];
            try {
                foreach (Database::fetchAll('SELECT setting_key, setting_value FROM settings') as $row) {
                    self::$settings[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
                }
            } catch (Throwable) {
                // Database unavailable: callers fall back to their defaults.
            }
        }

        $value = self::$settings[$key] ?? '';
        return $value === '' ? $default : $value;
    }

    /** @return array<int,array<string,mixed>> */
    public static function socialLinks(): array
    {
        if (self::$social === null) {
            try {
                self::$social = Database::fetchAll(
                    'SELECT platform, label, url, icon_class FROM social_links WHERE is_published = 1 ORDER BY sort_order, id'
                );
            } catch (Throwable) {
                self::$social = [];
            }
        }
        return self::$social;
    }

    /** @return array<int,string> public phone numbers (empty if hidden in settings) */
    public static function phones(): array
    {
        if (self::setting('show_phone_publicly', '1') !== '1') {
            return [];
        }
        return array_values(array_filter([
            self::setting('phone_primary'),
            self::setting('phone_secondary'),
        ], static fn (string $p): bool => $p !== ''));
    }

    /** @return array<string,array{label:string,nav:bool,batch:int}> */
    public static function sections(): array
    {
        return self::SECTIONS;
    }

    public static function sectionFile(string $key): string
    {
        return BASE_PATH . '/includes/section-' . basename($key) . '.php';
    }

    /** A section is shown if its file exists (or, in debug mode, as a placeholder). */
    public static function sectionAvailable(string $key): bool
    {
        return is_file(self::sectionFile($key)) || is_debug();
    }

    /** @return array<string,string> key => label for the header menu */
    public static function navItems(): array
    {
        $items = [];
        foreach (self::SECTIONS as $key => $meta) {
            if ($meta['nav'] && self::sectionAvailable($key)) {
                $items[$key] = $meta['label'];
            }
        }
        return $items;
    }

    /** <link> tag with a cache-busting version. */
    public static function style(string $rel): string
    {
        return '<link rel="stylesheet" href="' . e(asset($rel)) . '?v=' . self::version($rel) . '">';
    }

    /** <script defer> tag with a cache-busting version. */
    public static function script(string $rel): string
    {
        return '<script src="' . e(asset($rel)) . '?v=' . self::version($rel) . '" defer></script>';
    }

    private static function version(string $rel): string
    {
        return (string) (@filemtime(BASE_PATH . '/assets/' . $rel) ?: 1);
    }
}