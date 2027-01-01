<?php
/**
 * Creates an administrator, or promotes an existing account and sets a new password.
 *
 *   php database/create-admin.php
 *
 * Asks for name, e-mail and password. Command line only.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/includes/password.php';
$cfg = require APP_ROOT . '/config/database.php';

function ask(string $question): string
{
    fwrite(STDOUT, $question);
    return trim((string) fgets(STDIN));
}

$name     = ask('Name: ');
$email    = strtolower(ask('E-mail: '));
fwrite(STDOUT, "(the password is shown as you type; clear the terminal afterwards)\n");
$password = ask('Password (min. 8 characters): ');

if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "A name and a valid e-mail are required.\n");
    exit(1);
}
if ($problem = password_problem($password)) {
    fwrite(STDERR, "Password rejected: $problem\n");
    exit(1);
}

$pdo = new PDO(
    "mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['name']};charset={$cfg['charset']}",
    $cfg['user'], $cfg['pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$pdo->prepare(
    "INSERT INTO users (name, email, role, status, password_hash) VALUES (?, ?, 'admin', 'active', ?)
     ON DUPLICATE KEY UPDATE name = VALUES(name), role = 'admin', status = 'active', password_hash = VALUES(password_hash)"
)->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);

fwrite(STDOUT, "Administrator ready: $email\n");
