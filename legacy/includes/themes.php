<?php
/**
 * Visual themes. A theme is a folder themes/<id>/ with a theme.json (see docs/THEMES.md and
 * themes/theme.schema.json) and CSS that sets the design tokens of assets/css/app.css.
 * One theme is active for the whole site; administrators choose it in Admin → Appearance.
 * Pro themes ("edition": "pro") need a licence feature, like paid plugins. When the licence ends,
 * the site falls back to the default theme: nothing breaks and no data is touched.
 */
require_once __DIR__ . '/plugins.php';
require_once __DIR__ . '/settings.php';

const THEME_FILE_RE  = '#^[A-Za-z0-9_\-/]+\.(css|svg|png|webp|ico)$#';
const THEME_COLOR_RE = '/^#[0-9A-Fa-f]{6}$/';

function themes_dir(): string
{
    return APP_ROOT . '/themes';
}

/** Problems in a theme.json (empty = valid). */
function theme_manifest_errors(mixed $m, string $folder): array
{
    $err = manifest_common_errors($m, $folder, 'theme.json');
    if (!is_array($m)) {
        return $err;
    }
    $file = function ($path, string $field, string $ext) use ($folder, &$err) {
        if (!is_string($path) || !preg_match(THEME_FILE_RE, $path) || str_contains($path, '..') || !preg_match("/\\.($ext)$/", $path)) {
            $err[] = "$field: a .$ext path inside the theme folder";
        } elseif (!is_file(themes_dir() . "/$folder/$path")) {
            $err[] = "$field: $path not found";
        }
    };
    foreach ((array) ($m['styles'] ?? []) as $css) {
        $file($css, 'styles', 'css');
    }
    foreach ((array) ($m['fonts'] ?? []) as $font) {
        if (!is_string($font) || !str_starts_with($font, 'https://fonts.googleapis.com/') && !str_starts_with($font, 'https://fonts.bunny.net/')) {
            $err[] = 'fonts: stylesheet URLs from https://fonts.googleapis.com/ or https://fonts.bunny.net/';
        }
    }
    if (isset($m['logo']))         $file($m['logo'], 'logo', 'svg|png|webp');
    if (isset($m['logo_dark']))    $file($m['logo_dark'], 'logo_dark', 'svg|png|webp');
    if (isset($m['favicon']))      $file($m['favicon'], 'favicon', 'svg|png|ico');
    if (isset($m['theme_color']) && !preg_match(THEME_COLOR_RE, (string) $m['theme_color'])) $err[] = 'theme_color: #RRGGBB';
    if (isset($m['default_scheme']) && !in_array($m['default_scheme'], ['dark', 'light'], true)) $err[] = 'default_scheme: "dark" or "light"';
    foreach (['dark', 'light'] as $scheme) {
        foreach ((array) ($m['swatches'][$scheme] ?? []) as $color) {
            if (!is_string($color) || !preg_match(THEME_COLOR_RE, $color)) { $err[] = "swatches.$scheme: #RRGGBB colours"; break; }
        }
    }
    return $err;
}

/** Every theme folder found, keyed by id, with '_dir' and '_errors'. */
function themes_discover(): array
{
    static $found = null;
    if ($found !== null) {
        return $found;
    }
    $found = [];
    foreach (glob(themes_dir() . '/*/theme.json') ?: [] as $file) {
        $folder = basename(dirname($file));
        $m      = json_decode((string) file_get_contents($file), true);
        $errors = theme_manifest_errors($m, $folder);
        $m      = is_array($m) ? $m : [];
        $m['id']      = $folder;
        $m['_dir']    = dirname($file);
        $m['_errors'] = $errors;
        $found[$folder] = $m;
    }
    ksort($found);
    return $found;
}

/** invalid | incompatible | needs_license | available */
function theme_state(array $m): string
{
    return match (true) {
        (bool) $m['_errors']                                   => 'invalid',
        !plugin_compatible($m)                                 => 'incompatible',
        $m['edition'] === 'pro' && !license_has($m['feature']) => 'needs_license',
        default                                                => 'available',
    };
}

/** Theme chosen by an administrator (or the default), even if it cannot be used right now. */
function theme_chosen_id(): string
{
    return setting_get('theme', config('app')['default_theme'] ?? 'sp-cyber');
}

/**
 * Theme used on this request: the chosen one if available, otherwise the default theme,
 * otherwise none (the base tokens of app.css).
 */
function theme_active(): ?array
{
    static $active = false;
    if ($active !== false) {
        return $active;
    }
    $themes = themes_discover();
    foreach ([theme_chosen_id(), config('app')['default_theme'] ?? 'sp-cyber'] as $id) {
        if (isset($themes[$id]) && theme_state($themes[$id]) === 'available') {
            return $active = $themes[$id];
        }
    }
    return $active = null;
}

function theme_asset(array $theme, string $path): string
{
    return url('themes/' . $theme['id'] . '/' . ltrim($path, '/'));
}

/**
 * Inside of the logo link: the theme's logo image (with an optional version for dark mode),
 * or the <SP/> text logo.
 */
function brand_html(): string
{
    $theme = theme_active();
    if ($theme && isset($theme['logo'])) {
        $alt = e(config('app')['name']);
        if (!isset($theme['logo_dark'])) {
            return '<img class="brand__logo" src="' . e(theme_asset($theme, $theme['logo'])) . '" alt="' . $alt . '">';
        }
        return '<img class="brand__logo brand__logo--light" src="' . e(theme_asset($theme, $theme['logo'])) . '" alt="' . $alt . '">'
             . '<img class="brand__logo brand__logo--dark" src="' . e(theme_asset($theme, $theme['logo_dark'])) . '" alt="' . $alt . '">';
    }
    return '<span class="mono">&lt;</span>SP<span class="mono">/&gt;</span>';
}
