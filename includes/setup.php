<?php
/**
 * Installation steps, shared by the web installer (install/index.php) and the command line (database/install.php),
 * and the guard that blocks the site while the folder install/ is still on the server.
 */
require_once __DIR__ . '/env.php';
require_once __DIR__ . '/migrate.php';

const MYSQL_UNKNOWN_DATABASE = 1049;

/** Connects to the database in $cfg. Creates it when it does not exist (if the MySQL user may). Throws PDOException. */
function setup_connect(array $cfg, bool $create = true): PDO
{
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5];
    $server  = "mysql:host={$cfg['host']};port={$cfg['port']};charset=" . ($cfg['charset'] ?? 'utf8mb4');
    try {
        return new PDO($server . ";dbname={$cfg['name']}", $cfg['user'], $cfg['pass'], $options);
    } catch (PDOException $e) {
        if (!$create || (int) $e->getCode() !== MYSQL_UNKNOWN_DATABASE || !preg_match('/^[A-Za-z0-9_-]+$/', $cfg['name'])) {
            throw $e;
        }
    }
    $pdo = new PDO($server, $cfg['user'], $cfg['pass'], $options);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$cfg['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$cfg['name']}`");
    return $pdo;
}

/** Applies the new migrations of the core and of the enabled plugins. Returns their names. */
function setup_migrate(PDO $pdo): array
{
    $root = dirname(__DIR__);
    $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
        name       VARCHAR(190) NOT NULL PRIMARY KEY,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    // Databases created before migrations existed already have the 001 tables.
    if (!$pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn()
        && in_array('lesson_progress', $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), true)) {
        $pdo->exec("INSERT INTO migrations (name) VALUES ('001_initial.sql')");
    }
    $done = migrate_dir($pdo, $root . '/database/migrations');
    foreach ($pdo->query('SELECT id FROM plugins WHERE enabled = 1')->fetchAll(PDO::FETCH_COLUMN) as $id) {
        if (preg_match('/^[a-z][a-z0-9-]{1,39}$/', $id) && is_dir("$root/plugins/$id/migrations")) {
            array_push($done, ...migrate_dir($pdo, "$root/plugins/$id/migrations", "$id/"));
        }
    }
    return $done;
}

/** Creates an administrator, or promotes an existing account and sets its password. */
function setup_admin(PDO $pdo, string $name, string $email, string $password): void
{
    $pdo->prepare(
        "INSERT INTO users (name, email, role, status, password_hash) VALUES (?, ?, 'admin', 'active', ?)
         ON DUPLICATE KEY UPDATE name = VALUES(name), role = 'admin', status = 'active', password_hash = VALUES(password_hash)"
    )->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
}

function setup_has_admin(PDO $pdo): bool
{
    try {
        return (bool) $pdo->query("SELECT 1 FROM users WHERE role = 'admin' AND status = 'active' LIMIT 1")->fetchColumn();
    } catch (PDOException) {
        return false;                                  // no tables yet
    }
}

/**
 * installed  the installer finished, or the database already has an administrator
 * locked     there are settings but the database does not answer: never let a visitor replace them
 * new        ready to be installed
 */
function setup_state(): string
{
    static $state = null;
    if ($state !== null) {
        return $state;
    }
    if (env('SP_INSTALLED')) {
        return $state = 'installed';
    }
    $configured = env('SP_DB_NAME') !== null || is_file(dirname(__DIR__) . '/config/database.local.php');
    try {
        return $state = setup_has_admin(setup_connect(config('database'), false)) ? 'installed' : 'new';
    } catch (PDOException $e) {
        return $state = $configured && (int) $e->getCode() !== MYSQL_UNKNOWN_DATABASE ? 'locked' : 'new';
    }
}

/**
 * Called on every request while install/ exists. Not installed: go to the installer. Installed: the site stays blocked
 * until the administrator deletes the folder. SP_ENV=development turns this off (git checkouts always have the folder).
 */
function setup_guard(): void
{
    if (env('SP_ENV') === 'development') {
        return;
    }
    $api   = str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/');
    $state = setup_state();
    if ($state === 'locked') {
        return;                                        // the page shows "database not reachable"
    }
    if ($state === 'new' && !$api) {
        header('Location: ' . url('install/'), true, 302);
        exit;
    }
    http_response_code(503);
    header('Retry-After: 300');
    header('Cache-Control: no-store');
    if ($api) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'install_folder']);
        exit;
    }
    render_setup_page('setup.blocked_title', 'setup.blocked_text', 'install/');
}
