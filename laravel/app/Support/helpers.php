<?php

use Illuminate\Support\Number;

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
