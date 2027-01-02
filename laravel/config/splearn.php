<?php

/*
 * Settings of SP.learn. What is different in each school (addresses, names, passwords) is read from .env:
 * see .env.example. Empty values in .env count as "not set", hence the ?: below.
 */

$root = dirname(base_path());

return [
    'name' => 'SP.learn',
    'version' => '0.11.0',          // core version: themes and plugins declare the one they need

    // AGPL-3.0 §13: if you run a modified version for others, link to its source code here.
    'source_url' => null,

    // While both versions live side by side, courses, texts, themes and styles are shared with the folder above.
    'paths' => [
        'courses' => env('SP_COURSES_PATH') ?: $root.'/courses',
        'lang' => $root.'/lang',
        'themes' => $root.'/themes',
        'assets' => $root.'/assets',
        'offline' => $root,              // sw.js and offline.html
        'sql' => $root.'/database/migrations',
    ],

    'installed' => env('SP_INSTALLED') ?: null,         // date, written by the installer
    'db_configured' => (bool) env('SP_DB_NAME'),

    'public_url' => rtrim((string) env('SP_PUBLIC_URL'), '/') ?: null,
    'institution' => env('SP_INSTITUTION') ?: 'splearn',
    'institution_url' => env('SP_INSTITUTION_URL') ?: 'https://salomaopena.github.io/',

    'default_course' => 'programacao-web',
    'default_theme' => 'sp-cyber',

    'languages' => ['pt' => 'PT', 'en' => 'EN'],        // a file lang/<code>.json must exist for each one

    'allow_registration' => true,                       // false: only an admin creates accounts

    // Failed sign-ins allowed in "window" minutes; new accounts per hour from one address (a class may share it).
    'throttle' => ['email' => 5, 'ip' => 20, 'window' => 15, 'register' => 60],

    'menu_bar_max' => 6,
];
