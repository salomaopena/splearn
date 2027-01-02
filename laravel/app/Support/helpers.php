<?php

use Illuminate\Support\Number;
use Symfony\Component\HttpFoundation\Cookie;

/** The current language of a text such as ['pt' => '...', 'en' => '...']; plain texts stay as they are. */
function tr(string|array $value): string
{
    return is_string($value) ? $value : ($value[app()->getLocale()] ?? $value[config('app.fallback_locale')] ?? (string) reset($value));
}

/** Address of a shared CSS, JS or image file with its version, so browsers fetch it again after an update. */
function shared_asset(string $path): string
{
    return url('assets/'.$path).'?v='.@filemtime(config('splearn.paths.assets').'/'.$path);
}

/** The page being shown with some query parameters changed. */
function here_with(array $query): string
{
    return request()->fullUrlWithQuery($query);
}

/**
 * Address of a page for an e-mail. With SP_PUBLIC_URL it never comes from the request: the Host header can be forged.
 */
function mail_route(string $name, array $parameters = []): string
{
    $path = route($name, $parameters, false);
    $public = config('splearn.public_url');

    return $public ? $public.$path : url($path);
}

/** A choice kept in this browser for a year, only for this site. Not encrypted: the scripts of the page read it too. */
function preference_cookie(string $name, string $value): Cookie
{
    return Cookie::create($name, $value, now()->addYear(), request()->getBasePath() ?: '/', null, request()->isSecure(), false, false, 'lax');
}

/** Did the student, or the browser, ask to save data? Then no web fonts, and videos only load when they are played. */
function save_data(): bool
{
    return request()->cookies->get('sp_save_data') === '1' || strtolower((string) request()->header('Save-Data')) === 'on';
}

/** Text without capitals, accents, repeated spaces and final punctuation, to compare what people write. */
function normalize_text(string $text): string
{
    if (class_exists(Normalizer::class)) {
        $text = (string) preg_replace('/\p{Mn}+/u', '', (string) Normalizer::normalize($text, Normalizer::FORM_D));
    }

    return rtrim((string) preg_replace('/\s+/u', ' ', mb_strtolower(trim($text))), ' .!?;:');
}

/** Seconds as 1:05 or 1:02:03. */
function fmt_clock(float $seconds): string
{
    $s = (int) $seconds;

    return $s >= 3600 ? sprintf('%d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60) : sprintf('%d:%02d', intdiv($s, 60), $s % 60);
}

/** E.g. "1,1 MB". */
function fmt_mb(int $bytes): string
{
    return fmt_number(round($bytes / 1048576, 1)).' MB';
}

function fmt_number(int|float $n): string
{
    return extension_loaded('intl') ? (string) Number::format($n, locale: app()->getLocale()) : (string) $n;
}

/** E.g. "13/12/2026" in Portuguese, "Dec 13, 2026" in English. */
function fmt_date(DateTimeInterface $date): string
{
    return extension_loaded('intl')
        ? (string) (new IntlDateFormatter(app()->getLocale(), IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE))->format($date)
        : $date->format('Y-m-d');
}
