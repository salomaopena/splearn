<?php
/**
 * Database connection.
 * Do not put real passwords here: create config/database.local.php (ignored by git) returning the same keys,
 * or set the environment variables SP_DB_HOST, SP_DB_PORT, SP_DB_NAME, SP_DB_USER, SP_DB_PASS.
 */
$defaults = [
    'host'    => getenv('SP_DB_HOST') ?: '127.0.0.1',
    'port'    => (int) (getenv('SP_DB_PORT') ?: 3306),
    'name'    => getenv('SP_DB_NAME') ?: 'sp_elearning',
    'user'    => getenv('SP_DB_USER') ?: 'root',          // XAMPP default
    'pass'    => getenv('SP_DB_PASS') ?: '',
    'charset' => 'utf8mb4',
];

$local = __DIR__ . '/database.local.php';
return is_file($local) ? array_merge($defaults, require $local) : $defaults;
