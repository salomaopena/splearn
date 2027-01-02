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
 * Command line only. In the browser, the installer is install/index.php; both use includes/setup.php.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/includes/setup.php';
$cfg   = require APP_ROOT . '/config/database.php';
$app   = require APP_ROOT . '/config/app.php';
$fresh = in_array('--fresh', $argv, true);
$demo  = in_array('--demo', $argv, true);

function out(string $msg): void { fwrite(STDOUT, $msg . PHP_EOL); }
function fail(string $msg): never { fwrite(STDERR, $msg . PHP_EOL); exit(1); }

try {
    $pdo = setup_connect($cfg);
} catch (PDOException $e) {
    fail("Cannot open the database {$cfg['name']} at {$cfg['host']}:{$cfg['port']}: {$e->getMessage()}");
}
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

/* ---------- Migrations (core and enabled plugins) ---------- */
foreach (setup_migrate($pdo) as $name) {
    out("Applied $name");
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

if (!setup_has_admin($pdo)) {
    out('No administrator yet. Create one with: php database/create-admin.php');
}
if (is_dir(APP_ROOT . '/install') && env('SP_ENV') !== 'development') {
    out('Delete the folder install/ (the site stays blocked while it exists), or set SP_ENV=development in .env on a test computer.');
}
out('Done. Open http://localhost/splearn/');
