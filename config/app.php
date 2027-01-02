<?php

$development = env('SP_ENV') === 'development';

return [
    'name' => 'SP.learn',
    'env' => env('APP_ENV') ?: (env('SP_ENV') ?: 'production'),
    'debug' => $development,                             // on a real site an error shows a plain page
    'url' => env('SP_PUBLIC_URL') ?: 'http://localhost',
    'timezone' => env('SP_TIMEZONE') ?: date_default_timezone_get(),
    'locale' => 'pt',
    'fallback_locale' => 'en',
    'cipher' => 'AES-256-CBC',
    'key' => env('APP_KEY'),
    'previous_keys' => array_filter(explode(',', (string) env('APP_PREVIOUS_KEYS', ''))),
    'maintenance' => ['driver' => 'file'],
];
