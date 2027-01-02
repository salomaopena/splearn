<?php
/**
 * Database connection.
 * Do not put real passwords here: they go in .env (SP_DB_HOST, SP_DB_PORT, SP_DB_NAME, SP_DB_USER, SP_DB_PASS; see .env.example)
 * or in environment variables with the same names. An older config/database.local.php still works and wins.
 */
require_once dirname(__DIR__) . '/includes/env.php';
$defaults = [
    'host'    => env('SP_DB_HOST', '127.0.0.1'),
    'port'    => (int) env('SP_DB_PORT', '3306'),
    'name'    => env('SP_DB_NAME', 'sp_elearning'),
    'user'    => env('SP_DB_USER', 'root'),          // XAMPP default
    'pass'    => env('SP_DB_PASS', ''),
    'charset' => 'utf8mb4',
];

$local = __DIR__ . '/database.local.php';
return is_file($local) ? array_merge($defaults, require $local) : $defaults;
