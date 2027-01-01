<?php
/**
 * Creates the database and applies the migrations in database/migrations (in name order, each once).
 *
 *   php database/install.php            create / update (safe to run again)
 *   php database/install.php --demo     also create demo accounts and some progress (local testing only)
 *   php database/install.php --fresh    drop every table first (deletes all data)
 *
 * Then create the first administrator:  php database/create-admin.php
 * Plugins: php tools/plugins.php list | enable <id> | disable <id>  (or the Plugins page, as admin)
 * Command line only.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('APP_ROOT', dirname(__DIR__));
$cfg   = require APP_ROOT . '/config/database.php';
$app   = require APP_ROOT . '/config/app.php';
$fresh = in_array('--fresh', $argv, true);
$demo  = in_array('--demo', $argv, true);

function out(string $msg): void { fwrite(STDOUT, $msg . PHP_EOL); }
function fail(string $msg): never { fwrite(STDERR, $msg . PHP_EOL); exit(1); }

try {
    $pdo = new PDO(
        "mysql:host={$cfg['host']};port={$cfg['port']};charset={$cfg['charset']}",
        $cfg['user'], $cfg['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    fail("Cannot connect to MySQL at {$cfg['host']}:{$cfg['port']}: {$e->getMessage()}");
}
if (!preg_match('/^[A-Za-z0-9_]+$/', $cfg['name'])) {
    fail("Invalid database name: {$cfg['name']}");
}
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$cfg['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `{$cfg['name']}`");
out("Database: {$cfg['name']}");

$tables = fn() => $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

if ($fresh) {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($tables() as $table) {
        $pdo->exec("DROP TABLE `$table`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    out('Dropped all tables (--fresh).');
}

/* ---------- Migrations ---------- */
require APP_ROOT . '/includes/migrate.php';

// Databases created before migrations existed already have the 001 tables.
$pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
    name       VARCHAR(190) NOT NULL PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
if (!$pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn() && in_array('lesson_progress', $tables(), true)) {
    $pdo->exec("INSERT INTO migrations (name) VALUES ('001_initial.sql')");
}

foreach (migrate_dir($pdo, __DIR__ . '/migrations') as $name) {
    out("Applied $name");
}

// Enabled plugins: apply new migrations shipped with an updated plugin.
foreach ($pdo->query('SELECT id FROM plugins WHERE enabled = 1')->fetchAll(PDO::FETCH_COLUMN) as $id) {
    if (preg_match('/^[a-z][a-z0-9-]{1,39}$/', $id) && is_dir(APP_ROOT . "/plugins/$id/migrations")) {
        foreach (migrate_dir($pdo, APP_ROOT . "/plugins/$id/migrations", "$id/") as $name) {
            out("Applied $name");
        }
    }
}
out('Schema up to date.');

/* ---------- Demo data (local testing only) ---------- */
if ($demo) {
    $password = password_hash('demo-1234', PASSWORD_DEFAULT);
    $accounts = [
        ['Ana Ventura (aluna)',     'aluno@demo.local',    'student'],
        ['Salomão Pena (formador)', 'formador@demo.local', 'teacher'],
        ['Administração',           'admin@demo.local',    'admin'],
    ];
    $stmt = $pdo->prepare('INSERT INTO users (name, email, role, password_hash) VALUES (?, ?, ?, ?)
                           ON DUPLICATE KEY UPDATE role = VALUES(role), password_hash = VALUES(password_hash), status = \'active\'');
    foreach ($accounts as [$name, $email, $role]) {
        $stmt->execute([$name, $email, $role, $password]);
    }

    $studentId = (int) $pdo->query("SELECT id FROM users WHERE email = 'aluno@demo.local'")->fetchColumn();
    $slug      = $app['default_course'];
    $course    = json_decode((string) @file_get_contents(APP_ROOT . "/courses/$slug/course.json"), true) ?: ['modules' => []];
    $ids       = [];
    foreach ($course['modules'] as $module) {
        foreach ($module['lessons'] as $lesson) {
            $ids[] = $lesson['id'];
        }
    }
    $stmt = $pdo->prepare('INSERT IGNORE INTO lesson_progress (user_id, course_slug, lesson_id, completed_at, watched_seconds)
                           VALUES (?, ?, ?, NOW() - INTERVAL ? DAY, 600)');
    foreach (array_slice($ids, 0, 12) as $i => $id) {
        $stmt->execute([$studentId, $slug, $id, 30 - $i * 2]);
    }
    // The demo student follows the default course; the other courses show the "Enroll" button.
    $pdo->prepare("INSERT IGNORE INTO enrollments (user_id, course_slug, status, approved_at) VALUES (?, ?, 'active', NOW())")
        ->execute([$studentId, $slug]);
    out('Demo accounts (password: demo-1234): aluno@demo.local, formador@demo.local, admin@demo.local');
    out('Do not use --demo on a public server.');
}

$admins = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'")->fetchColumn();
if (!$admins) {
    out('No administrator yet. Create one with: php database/create-admin.php');
}
out('Done. Open http://localhost/splearn/');
