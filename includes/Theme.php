<?php
// includes/Theme.php

declare(strict_types=1);

/**
 * Theme helper. Used by every page:
 *   <html lang="en"<?= Theme::attributes() ?>>          public site
 *   <html lang="en"<?= Theme::attributes('admin') ?>>   admin area and sign-in pages
 *   <head> ... <?= Theme::bootScript() ?> <?= Theme::headAssets() ?> </head>
 * The two areas keep their OWN remembered choice (different browser storage keys), so a visitor
 * changing the theme never changes the dashboard, and the other way around.
 * Falls back to the five built-in themes if the database is unavailable.
 */
final class Theme
{
    public const KEY_PUBLIC = 'portfolio-theme';
    public const KEY_ADMIN  = 'portfolio-admin-theme';

    private const FALLBACK = [
        ['slug' => 'porcelain-light', 'name' => 'Porcelain Light', 'color_scheme' => 'light'],
        ['slug' => 'midnight-dark',   'name' => 'Midnight Dark',   'color_scheme' => 'dark'],
        ['slug' => 'lavender-dream',  'name' => 'Lavender Dream',  'color_scheme' => 'light'],
        ['slug' => 'ocean-blue',      'name' => 'Ocean Blue',      'color_scheme' => 'light'],
        ['slug' => 'warm-sand',       'name' => 'Warm Sand',       'color_scheme' => 'light'],
    ];

    /** @var array<int,array<string,string>>|null */
    private static ?array $all = null;

    private function __construct() {}

    /** @return array<int,array<string,string>> active themes: slug, name, color_scheme */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }

        try {
            $rows = Database::fetchAll(
                'SELECT slug, name, color_scheme FROM themes WHERE is_active = 1 ORDER BY sort_order, id'
            );
        } catch (Throwable) {
            $rows = [];
        }

        return self::$all = ($rows ?: self::FALLBACK);
    }

    /** The default theme of an area: 'public' (visitors) or 'admin' (falls back to the public default). */
    public static function defaultSlug(string $scope = 'public'): string
    {
        $slugs = array_column(self::all(), 'slug');
        $slug  = '';

        try {
            if ($scope === 'admin') {
                $slug = (string) Database::fetchValue("SELECT setting_value FROM settings WHERE setting_key = 'admin_theme'");
            }
            if (!in_array($slug, $slugs, true)) {
                $slug = (string) Database::fetchValue("SELECT setting_value FROM settings WHERE setting_key = 'default_theme'");
            }
        } catch (Throwable) {
            $slug = '';
        }

        return in_array($slug, $slugs, true) ? $slug : (string) ($slugs[0] ?? 'porcelain-light');
    }

    public static function followOs(string $scope = 'public'): bool
    {
        if ($scope === 'admin') {
            return false;   // the dashboard uses the admin default until you pick a theme yourself
        }
        try {
            $value = (string) Database::fetchValue("SELECT setting_value FROM settings WHERE setting_key = 'follow_os_theme'");
        } catch (Throwable) {
            return true;
        }
        return $value !== '0';
    }

    /** Attributes for the <html> tag (includes a leading space). */
    public static function attributes(string $scope = 'public'): string
    {
        $scope = $scope === 'admin' ? 'admin' : 'public';

        $map = [];
        foreach (self::all() as $theme) {
            $map[$theme['slug']] = $theme['color_scheme'];
        }

        $slug = self::defaultSlug($scope);

        return sprintf(
            ' data-theme="%s" data-bs-theme="%s" data-default-theme="%s" data-follow-os="%s" data-theme-map="%s" data-theme-key="%s"',
            e($slug),
            e($map[$slug] ?? 'light'),
            e($slug),
            self::followOs($scope) ? '1' : '0',
            e((string) json_encode($map)),
            $scope === 'admin' ? self::KEY_ADMIN : self::KEY_PUBLIC
        );
    }

    /**
     * Tiny inline script that runs BEFORE the page paints, so there is no flash of the wrong theme.
     * The saved choice of THIS area wins; otherwise the OS preference (first visit, public site only).
     */
    public static function bootScript(): string
    {
        return <<<'JS'
<script>
(function(){try{
var d=document.documentElement,m=JSON.parse(d.getAttribute('data-theme-map')||'{}'),t=null,K=d.getAttribute('data-theme-key')||'portfolio-theme';
d.classList.add('js');
try{t=localStorage.getItem(K);}catch(e){}
if(!t||!m[t]){
 t=d.getAttribute('data-default-theme')||'porcelain-light';
 if(d.getAttribute('data-follow-os')==='1'&&window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches){
  for(var k in m){if(m[k]==='dark'){t=k;break;}}
 }
}
d.setAttribute('data-theme',t);d.setAttribute('data-bs-theme',m[t]||'light');
}catch(e){}})();
</script>
JS;
    }

    /** Fonts, Bootstrap, icons and the site's own CSS (with cache-busting versions). */
    public static function headAssets(): string
    {
        $fonts = 'https://fonts.googleapis.com/css2?family=Chewy&family=JetBrains+Mono:wght@400..600&family=Manrope:wght@300..800&family=Playfair+Display:ital,wght@0,400..900;1,400..900&display=swap';

        $version = static fn (string $rel): string => (string) (@filemtime(BASE_PATH . '/assets/' . $rel) ?: 1);
        $css     = static fn (string $rel): string => '<link rel="stylesheet" href="' . e(asset($rel)) . '?v=' . $version($rel) . '">';

        $html  = '<meta name="theme-color" content="#FAF8F4">' . "\n";
        $html .= '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
        $html .= '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
        $html .= '<link rel="stylesheet" href="' . e($fonts) . '">' . "\n";
        $html .= '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">' . "\n";
        $html .= '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">' . "\n";
        $html .= '<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/devicons/devicon@v2.16.0/devicon.min.css">' . "\n";
        $html .= $css('css/theme.css') . "\n";
        $html .= $css('css/style.css') . "\n";
        $html .= $css('css/responsive.css') . "\n";

        return $html;
    }
}