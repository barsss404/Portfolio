<?php
// includes/SettingsAdmin.php

declare(strict_types=1);

/**
 * Admin-side website settings, homepage text blocks, social links and theme choices.
 * Public pages read these through Site::setting(), Content::block() and Theme.
 */
final class SettingsAdmin
{
    /** Single-line settings: key => [group, max length]. */
    private const TEXT_FIELDS = [
        'full_name'           => ['hero', 120],
        'professional_title'  => ['hero', 120],
        'hero_specialization' => ['hero', 200],
        'hero_statement'      => ['hero', 400],
        'hero_accent_word'    => ['hero', 60],
        'copyright_name'      => ['general', 120],
        'site_title'          => ['general', 160],
        'public_email'        => ['contact', 190],
        'phone_primary'       => ['contact', 30],
        'phone_secondary'     => ['contact', 30],
        'location_text'       => ['contact', 250],
        'availability_text'   => ['availability', 120],
        'meta_description'    => ['seo', 320],
        'og_title'            => ['seo', 160],
        'og_description'      => ['seo', 320],
        'brand_text'          => ['general', 20],
        'hero_style'          => ['hero', 10],
    ];

    /** On/off settings stored as '1' / '0': key => group. */
    private const SWITCHES = ['show_phone_publicly' => 'contact', 'show_missing_placeholders' => 'general'];

    public const BLOCKS = [
        'about'        => 'About me',
        'currently'    => '“Currently” box (inside About)',
        'skills'       => 'Skills section',
        'experience'   => 'Experience section',
        'freelance'    => 'Freelance block',
        'education'    => 'Education section',
        'achievements' => 'Achievements section',
        'projects'     => 'Projects section',
        'resume'       => 'Resume & CV section',
        'reviews'      => 'Reviews section',
        'contact'      => 'Contact section',
    ];

    /** platform => [label, icon class] */
    public const PLATFORMS = [
        'github'    => ['GitHub', 'bi bi-github'],
        'linkedin'  => ['LinkedIn', 'bi bi-linkedin'],
        'facebook'  => ['Facebook', 'bi bi-facebook'],
        'instagram' => ['Instagram', 'bi bi-instagram'],
        'x'         => ['X (Twitter)', 'bi bi-twitter-x'],
        'youtube'   => ['YouTube', 'bi bi-youtube'],
        'tiktok'    => ['TikTok', 'bi bi-tiktok'],
        'telegram'  => ['Telegram', 'bi bi-telegram'],
        'whatsapp'  => ['WhatsApp', 'bi bi-whatsapp'],
        'discord'   => ['Discord', 'bi bi-discord'],
        'website'   => ['Website', 'bi bi-globe2'],
    ];

    private function __construct() {}

    /* ===================== Text cleaning ===================== */

    private static function oneLine(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        return trim((string) preg_replace('/\s{2,}/u', ' ', $value));
    }

    private static function text(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/[^\P{C}\n]+/u', '', $value) ?? '';
        return trim((string) preg_replace('/\n{3,}/', "\n\n", $value));
    }

    /* ===================== General settings ===================== */

    /** @return array<string,string> every row of the settings table */
    public static function values(): array
    {
        $out = [];
        foreach (Database::fetchAll('SELECT setting_key, setting_value FROM settings') as $row) {
            $out[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
        }
        return $out;
    }

    private static function groupOf(string $key): string
    {
        if (isset(self::TEXT_FIELDS[$key])) {
            return self::TEXT_FIELDS[$key][0];
        }
        if (isset(self::SWITCHES[$key])) {
            return self::SWITCHES[$key];
        }
        return match ($key) {
            'availability_status' => 'availability',
            'og_image'            => 'seo',
            'default_theme', 'follow_os_theme', 'admin_theme' => 'theme',
            default               => 'general',
        };
    }

    private static function upsert(string $key, string $value): void
    {
        Database::execute(
            'INSERT INTO settings (setting_key, setting_value, setting_group) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), setting_group = VALUES(setting_group)',
            [$key, $value, self::groupOf($key)]
        );
    }

    /**
     * Cleans and checks the general form. Nothing is saved here.
     * @param array<string,mixed> $in usually $_POST
     * @return array{values:array<string,string>,errors:array<string,string>}
     */
    public static function validateGeneral(array $in): array
    {
        $errors = [];
        $v      = [];

        foreach (self::TEXT_FIELDS as $key => [, $max]) {
            $v[$key] = self::oneLine($in[$key] ?? '');
            if (mb_strlen($v[$key]) > $max) {
                $errors[$key] = 'Use at most ' . $max . ' characters.';
            }
        }

        if (mb_strlen($v['full_name']) < 2) {
            $errors['full_name'] = 'Enter your name (2 to 120 characters).';
        }
        if ($v['public_email'] !== '' && filter_var($v['public_email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['public_email'] = 'Enter a valid email address.';
        }
        foreach (['phone_primary', 'phone_secondary'] as $key) {
            if ($v[$key] !== '' && preg_match('/^[0-9+()\s.-]+$/', $v[$key]) !== 1) {
                $errors[$key] = 'Use only digits, spaces, + ( ) . and -.';
            }
        }

        $status = self::oneLine($in['availability_status'] ?? 'available');
        if (!in_array($status, ['available', 'busy'], true)) {
            $errors['availability_status'] = 'Choose a valid availability.';
            $status = 'available';
        }
        $v['availability_status'] = $status;

        if (!in_array($v['hero_style'], ['wind', 'blob'], true)) {
            $v['hero_style'] = 'wind';
        }

        foreach (array_keys(self::SWITCHES) as $key) {
            $v[$key] = empty($in[$key]) ? '0' : '1';
        }

        return ['values' => $v, 'errors' => $errors];
    }

    /** @param array<string,string> $values validated values (may include og_image) */
    public static function saveGeneral(array $values): void
    {
        $allowed = array_merge(array_keys(self::TEXT_FIELDS), array_keys(self::SWITCHES), ['availability_status', 'og_image']);

        Database::transaction(static function () use ($values, $allowed): void {
            foreach ($values as $key => $value) {
                if (in_array($key, $allowed, true)) {
                    self::upsert((string) $key, (string) $value);
                }
            }
        });
    }

    /** Relative path (uploads/folder/file) of a media row, stored so the OG image survives a domain change. */
    public static function mediaPath(int $mediaId): ?string
    {
        $row = Database::fetchOne('SELECT folder, stored_name, visibility FROM media WHERE id = ? AND deleted_at IS NULL', [$mediaId]);
        if ($row === null || $row['visibility'] !== 'public') {
            return null;
        }
        return 'uploads/' . Uploader::folder((string) $row['folder']) . '/' . basename((string) $row['stored_name']);
    }

    /* ===================== Homepage text blocks ===================== */

    /** @return array<int,array<string,mixed>> */
    public static function blocks(): array
    {
        $rows = [];
        foreach (Database::fetchAll('SELECT content_key, title, subtitle, body, is_published FROM site_content ORDER BY id') as $row) {
            if (isset(self::BLOCKS[(string) $row['content_key']])) {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    /** @return array<string,mixed>|null */
    public static function block(string $key): ?array
    {
        return Database::fetchOne('SELECT content_key, title, subtitle, body, extra, is_published FROM site_content WHERE content_key = ?', [$key]);
    }

    /**
     * @param array<string,mixed> $in
     * @return array{fields:array<string,mixed>,errors:array<string,string>}
     */
    public static function validateBlock(array $in): array
    {
        $errors = [];
        $f      = [
            'title'        => self::oneLine($in['title'] ?? ''),
            'subtitle'     => self::oneLine($in['subtitle'] ?? ''),
            'body'         => self::text($in['body'] ?? ''),
            'is_published' => empty($in['is_published']) ? 0 : 1,
        ];

        if (mb_strlen($f['title']) > 255) {
            $errors['title'] = 'Use at most 255 characters.';
        }
        if (mb_strlen($f['subtitle']) > 255) {
            $errors['subtitle'] = 'Use at most 255 characters.';
        }
        if (mb_strlen($f['body']) > 8000) {
            $errors['body'] = 'The text is too long (maximum 8000 characters).';
        }

        // Quick facts (only the About block sends this field): "Label | Value" per line
        if (array_key_exists('extra', $in)) {
            $raw   = self::text($in['extra']);
            $lines = [];
            $bad   = '';
            foreach (preg_split('/\n/', $raw) ?: [] as $line) {
                $line = self::oneLine($line);
                if ($line === '') {
                    continue;
                }
                $parts = array_map('trim', explode('|', $line, 2));
                if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
                    $bad = 'Write every fact as: Label | Value';
                    continue;
                }
                if (mb_strlen($parts[0]) > 30 || mb_strlen($parts[1]) > 200) {
                    $bad = 'A label can have up to 30 characters and a value up to 200.';
                    continue;
                }
                $lines[] = $parts[0] . ' | ' . $parts[1];
            }
            if ($bad === '' && count($lines) > 8) {
                $bad = 'You can add up to 8 facts.';
            }
            if ($bad !== '') {
                $errors['extra'] = $bad;
                $f['extra']      = $raw;   // keep what was typed
            } else {
                $f['extra'] = implode("\n", $lines);
            }
        }

        return ['fields' => $f, 'errors' => $errors];
    }

    /** Empty fields are stored as NULL so the website falls back to its default text. */
    public static function saveBlock(string $key, array $f): bool
    {
        if (!isset(self::BLOCKS[$key])) {
            return false;
        }
        $null = static fn (string $v): ?string => $v === '' ? null : $v;

        $sql    = 'UPDATE site_content SET title = ?, subtitle = ?, body = ?, is_published = ?';
        $params = [$null((string) $f['title']), $null((string) $f['subtitle']), $null((string) $f['body']), (int) $f['is_published']];
        if (array_key_exists('extra', $f)) {
            $sql     .= ', extra = ?';
            $params[] = $null((string) $f['extra']);
        }
        $params[] = $key;

        Database::execute($sql . ' WHERE content_key = ?', $params);
        return self::block($key) !== null;
    }

    /* ===================== Social links ===================== */

    /** @return array<int,array<string,mixed>> */
    public static function socials(): array
    {
        return Database::fetchAll('SELECT id, platform, label, url, icon_class, sort_order, is_published FROM social_links ORDER BY sort_order, id');
    }

    /** @return array{platform:string,label:string,url:string,error:string} */
    private static function checkSocial(string $platform, string $label, string $url): array
    {
        $platform = self::oneLine($platform);
        $label    = self::oneLine($label);
        $url      = self::oneLine($url);

        $error = '';
        if (!isset(self::PLATFORMS[$platform])) {
            $error = 'Choose a platform.';
        } elseif (mb_strlen($label) > 120) {
            $error = 'The label can have at most 120 characters.';
        } elseif (ProjectsAdmin::cleanUrl($url) === null || mb_strlen($url) > 500) {
            $error = 'Enter a full web address starting with http:// or https://';
        }

        if ($label === '' && isset(self::PLATFORMS[$platform])) {
            $label = self::PLATFORMS[$platform][0];
        }
        return ['platform' => $platform, 'label' => $label, 'url' => $url, 'error' => $error];
    }

    /** @return string|null an error message, or null on success */
    public static function addSocial(string $platform, string $label, string $url): ?string
    {
        $c = self::checkSocial($platform, $label, $url);
        if ($c['error'] !== '') {
            return $c['error'];
        }

        Database::execute(
            'INSERT INTO social_links (platform, label, url, icon_class, sort_order) VALUES (?, ?, ?, ?, ?)',
            [$c['platform'], $c['label'], $c['url'], self::PLATFORMS[$c['platform']][1], (int) Database::fetchValue('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM social_links')]
        );
        return null;
    }

    /** @return string|null an error message, or null on success */
    public static function updateSocial(int $id, string $platform, string $label, string $url): ?string
    {
        $c = self::checkSocial($platform, $label, $url);
        if ($c['error'] !== '') {
            return $c['error'];
        }
        if ((int) Database::fetchValue('SELECT COUNT(*) FROM social_links WHERE id = ?', [$id]) === 0) {
            return 'That link no longer exists.';
        }

        Database::execute(
            'UPDATE social_links SET platform = ?, label = ?, url = ?, icon_class = ? WHERE id = ?',
            [$c['platform'], $c['label'], $c['url'], self::PLATFORMS[$c['platform']][1], $id]
        );
        return null;
    }

    public static function toggleSocial(int $id): bool
    {
        return Database::execute('UPDATE social_links SET is_published = 1 - is_published WHERE id = ?', [$id]) > 0;
    }

    public static function moveSocial(int $id, string $direction): bool
    {
        if ($direction !== 'up' && $direction !== 'down') {
            return false;
        }

        return (bool) Database::transaction(static function () use ($id, $direction): bool {
            $ids = array_map('intval', array_column(
                Database::fetchAll('SELECT id FROM social_links ORDER BY sort_order, id FOR UPDATE'),
                'id'
            ));

            $from = array_search($id, $ids, true);
            if ($from === false) {
                return false;
            }
            $to = $direction === 'up' ? $from - 1 : $from + 1;
            if ($to < 0 || $to >= count($ids)) {
                return false;
            }

            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
            foreach ($ids as $position => $rowId) {
                Database::execute('UPDATE social_links SET sort_order = ? WHERE id = ?', [($position + 1) * 10, $rowId]);
            }
            return true;
        });
    }

    public static function deleteSocial(int $id): bool
    {
        return Database::execute('DELETE FROM social_links WHERE id = ?', [$id]) > 0;
    }

    /* ===================== Themes ===================== */

    /** @return array<int,array<string,mixed>> */
    public static function themes(): array
    {
        return Database::fetchAll('SELECT id, slug, name, color_scheme, tokens, is_active, sort_order FROM themes ORDER BY sort_order, id');
    }

    public static function defaultThemeSlug(): string
    {
        return (string) Database::fetchValue("SELECT setting_value FROM settings WHERE setting_key = 'default_theme'");
    }

    public static function followOs(): bool
    {
        return (string) Database::fetchValue("SELECT setting_value FROM settings WHERE setting_key = 'follow_os_theme'") !== '0';
    }

    public static function setFollowOs(bool $on): void
    {
        self::upsert('follow_os_theme', $on ? '1' : '0');
    }

    /** @return string|null an error message, or null on success */
    public static function setDefaultTheme(string $slug): ?string
    {
        $theme = Database::fetchOne('SELECT id, name, is_active FROM themes WHERE slug = ?', [$slug]);
        if ($theme === null) {
            return 'That theme does not exist.';
        }
        if ((int) $theme['is_active'] !== 1) {
            return 'Make “' . $theme['name'] . '” available to visitors first, then set it as the default.';
        }

        Database::transaction(static function () use ($slug): void {
            self::upsert('default_theme', $slug);
            Database::execute('UPDATE themes SET is_default = IF(slug = ?, 1, 0)', [$slug]);
        });
        return null;
    }

    /** @return string|null an error message, or null on success */
    public static function toggleTheme(int $id): ?string
    {
        $theme = Database::fetchOne('SELECT id, slug, name, is_active FROM themes WHERE id = ?', [$id]);
        if ($theme === null) {
            return 'That theme does not exist.';
        }

        if ((int) $theme['is_active'] === 1) {
            if ($theme['slug'] === self::defaultThemeSlug()) {
                return '“' . $theme['name'] . '” is the default theme, so it has to stay available. Pick another default first.';
            }
            if ((int) Database::fetchValue('SELECT COUNT(*) FROM themes WHERE is_active = 1') <= 1) {
                return 'At least one theme must stay available.';
            }
        }

        Database::execute('UPDATE themes SET is_active = 1 - is_active WHERE id = ?', [$id]);
        return null;
    }

    /** @return string|null an error message, or null if the admin name is acceptable */
    public static function checkAdminName(string $name): ?string
    {
        $name = self::oneLine($name);
        return (mb_strlen($name) < 1 || mb_strlen($name) > 60) ? 'Enter a name (1 to 60 characters).' : null;
    }

    public static function saveAdminName(int $adminId, string $name): void
    {
        Database::execute('UPDATE admins SET display_name = ? WHERE id = ?', [self::oneLine($name), $adminId]);
    }

    public static function adminThemeSlug(): string
    {
        $slug = (string) Database::fetchValue("SELECT setting_value FROM settings WHERE setting_key = 'admin_theme'");
        return $slug !== '' ? $slug : self::defaultThemeSlug();
    }

    /** @return string|null an error message, or null on success */
    public static function setAdminTheme(string $slug): ?string
    {
        $theme = Database::fetchOne('SELECT name, is_active FROM themes WHERE slug = ?', [$slug]);
        if ($theme === null || (int) $theme['is_active'] !== 1) {
            return 'Choose one of the available themes.';
        }
        self::upsert('admin_theme', $slug);
        return null;
    }
}