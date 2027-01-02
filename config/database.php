<?php

return [
    'default' => 'mysql',

    'connections' => [
        // MySQL 8 or MariaDB 10.6+
        'mysql' => [
            'driver' => 'mysql',
            'host' => env('SP_DB_HOST') ?: '127.0.0.1',
            'port' => env('SP_DB_PORT') ?: '3306',
            'database' => env('SP_DB_NAME') ?: 'sp_elearning',
            'username' => env('SP_DB_USER') ?: 'root',
            'password' => (string) env('SP_DB_PASS'),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => 'InnoDB',
            // The same clock as PHP, for the dates MySQL fills in by itself.
            'timezone' => (new DateTime('now', new DateTimeZone(env('SP_TIMEZONE') ?: date_default_timezone_get())))->format('P'),
            'options' => [PDO::ATTR_TIMEOUT => 5],
        ],
    ],

    // The table "migrations" records the .sql files and has other columns (App\Support\SqlMigrations).
    'migrations' => ['table' => 'laravel_migrations', 'update_date_on_publish' => false],
];
