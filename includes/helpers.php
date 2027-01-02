<?php
/**
 * Small helpers shared by every page.
 */

define('APP_ROOT', dirname(__DIR__));
require_once __DIR__ . '/env.php';
require_once __DIR__ . '/errors.php';

/** Project settings and menus, loaded once. */
function config(string $file): array
{
    static $cache = [];
    return $cache[$file] ??= require APP_ROOT . "/config/{$file}.php";
}

/** HTML escape. */
/**
 * A random secret kept in storage/<name>.key (created on first use, never served, not in git).
 * For signing things that must not be guessed: photo file names, calendar links…
 */
function secret_key(string $name): string
{
    static $keys = [];
    if (isset($keys[$name])) {
        return $keys[$name];
    }
    $file = dirname(__DIR__) . '/storage/' . preg_replace('/[^a-z0-9_-]/', '', $name) . '.key';
    $key  = is_file($file) ? trim((string) file_get_contents($file)) : '';
    if (strlen($key) < 32) {
        $key = bin2hex(random_bytes(32));
        if (@file_put_contents($file, $key, LOCK_EX) !== false) {
            @chmod($file, 0600);
        }
    }
    return $keys[$name] = $key;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Base URL of the project, worked out from the running script,
 * so the platform works in any folder (http://localhost/splearn/, /, ...).
 */
function base_url(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $script = str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '');
    $root   = str_replace('\\', '/', APP_ROOT);
    $rel    = ltrim(substr($script, strlen($root)), '/');               // e.g. pages/insights.php
    $name   = $_SERVER['SCRIPT_NAME'] ?? '/';                            // e.g. /splearn/pages/insights.php
    $base   = rtrim(substr($name, 0, strlen($name) - strlen($rel)), '/') . '/';
    return $base;
}

/** URL of a path relative to the project root. */
function url(string $path = ''): string
{
    return base_url() . ltrim($path, '/');
}

/**
 * URL of a local CSS / JS file with its modification time (?v=...), so browsers fetch it again after an update
 * instead of showing the old version from their cache.
 */
function asset_url(string $path): string
{
    $file = APP_ROOT . '/' . ltrim(strtok($path, '?'), '/');
    return url($path) . (is_file($file) ? (str_contains($path, '?') ? '&' : '?') . 'v=' . filemtime($file) : '');
}

/** Current URL with some query parameters changed (null removes one). */
function current_url_with(array $params): string
{
    $query = array_merge($_GET, $params);
    $query = array_filter($query, fn($v) => $v !== null);
    $path  = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
    return $path . ($query ? '?' . http_build_query($query) : '');
}

/**
 * Reads a translation file: a flat JSON object {"key": "text"} (lang/<code>.json, plugins/<id>/lang/<code>.json).
 * JSON so that any implementation (PHP now, Python later) and translation tools read the same files.
 * A missing or broken file is logged and gives [] (keys then fall back to the other language).
 */
function lang_read(string $file): array
{
    if (!is_file($file)) {
        return [];
    }
    $data = json_decode((string) file_get_contents($file), true);
    if (!is_array($data)) {
        error_log("[i18n] invalid JSON in $file: " . json_last_error_msg());
        return [];
    }
    return array_filter($data, 'is_string');
}

/** Translation lookup with :placeholders, falling back to the fallback language, then to the key. */
function t(string $key, array $replace = []): string
{
    $text = $GLOBALS['__i18n'][$key] ?? $GLOBALS['__i18n_fallback'][$key] ?? $key;
    foreach ($replace as $name => $value) {
        $text = str_replace(':' . $name, (string) $value, $text);
    }
    return $text;
}

/**
 * Picks the current language from a content value such as ['pt' => '...', 'en' => '...'].
 * Plain strings are returned unchanged.
 */
function tr(string|array $value): string
{
    if (is_string($value)) {
        return $value;
    }
    return $value[current_lang()] ?? $value[config('app')['fallback_lang']] ?? (string) reset($value);
}

function current_lang(): string
{
    return $GLOBALS['__lang'] ?? config('app')['default_lang'];
}

/** Locale-aware number. */
function fmt_number(int|float $n): string
{
    if (class_exists(NumberFormatter::class)) {
        return (new NumberFormatter(current_lang(), NumberFormatter::DECIMAL))->format($n);
    }
    return current_lang() === 'pt' ? number_format($n, 0, ',', ' ') : number_format($n);
}

/** Locale-aware date, e.g. "13 dez. 2026" / "Dec 13, 2026". */
function fmt_date(DateTimeInterface $date): string
{
    if (class_exists(IntlDateFormatter::class)) {
        return (new IntlDateFormatter(current_lang(), IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE))->format($date);
    }
    return $date->format('Y-m-d');
}

/** aria-current / CSS class helpers for menus. */
function is_active(string $id, ?string $active): bool
{
    return $id === $active;
}

/** Is this menu address the page being shown? Same file, and the same values for the parameters the menu sets. */
function menu_is_here(string $href): bool
{
    $parts = parse_url($href);
    parse_str($parts['query'] ?? '', $params);
    return ($_SERVER['SCRIPT_NAME'] ?? '') === url($parts['path'] ?? '') && array_intersect_key($_GET, $params) == $params
        && !isset($params['course']);
}

/**
 * Form field with label, error message and ARIA wiring.
 * $error is a translation key or null. Password fields get a show/hide button.
 */
function form_field(string $name, string $label, string $type = 'text', string $value = '', ?string $error = null, array $attrs = []): string
{
    $id    = 'f_' . $name;
    $extra = '';
    foreach ($attrs as $k => $v) {
        $extra .= $v === true ? ' ' . e($k) : ' ' . e($k) . '="' . e((string) $v) . '"';
    }
    $hintId = isset($attrs['data-hint']) ? $id . '_hint' : null;
    $desc   = trim(($error ? $id . '_err ' : '') . ($hintId ?? ''));
    $html   = '<div class="field' . ($error ? ' has-error' : '') . '">'
            . '<label class="field__label" for="' . $id . '">' . e($label) . '</label>'
            . '<div class="field__control">'
            . '<input class="field__input" id="' . $id . '" name="' . e($name) . '" type="' . e($type) . '"'
            . ($type === 'password' ? '' : ' value="' . e($value) . '"')
            . ($error ? ' aria-invalid="true"' : '') . ($desc ? ' aria-describedby="' . $desc . '"' : '') . $extra . '>';
    if ($type === 'password') {
        $html .= '<button class="field__toggle" type="button" data-toggle-password="' . $id . '" aria-label="' . e(t('auth.show_password')) . '" data-hide-label="' . e(t('auth.hide_password')) . '" aria-pressed="false">'
               . '<i class="bi bi-eye" aria-hidden="true"></i></button>';
    }
    $html .= '</div>';
    if ($hintId) {
        $html .= '<small class="field__hint" id="' . $hintId . '">' . e($attrs['data-hint']) . '</small>';
    }
    if ($error) {
        $html .= '<small class="field__error" id="' . $id . '_err"><i class="bi bi-exclamation-circle" aria-hidden="true"></i> ' . e(t($error)) . '</small>';
    }
    return $html . '</div>';
}

/**
 * Data saver: on when this device chose it (cookie sp_save_data, set on the profile page)
 * or when the browser asks for it (Save-Data: on, e.g. Chrome's "Lite mode" or Android data saver).
 * Pages then skip web fonts and do not preload videos.
 */
function save_data(): bool
{
    return ($_COOKIE['sp_save_data'] ?? '') === '1' || strtolower($_SERVER['HTTP_SAVE_DATA'] ?? '') === 'on';
}
