<?php
/**
 * Applies the .sql files of a folder in name order, each once, and records them in the `migrations` table.
 * Used for the core (database/migrations, names "001_initial.sql") and for each plugin
 * (plugins/<id>/migrations, names "<id>/001_x.sql").
 * Returns the names applied now.
 */
function migrate_dir(PDO $pdo, string $dir, string $prefix = ''): array
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
        name       VARCHAR(190) NOT NULL PRIMARY KEY,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    $applied = $pdo->query('SELECT name FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
    $files   = glob(rtrim($dir, '/\\') . '/*.sql') ?: [];
    sort($files);
    $done = [];
    foreach ($files as $file) {
        $name = $prefix . basename($file);
        if (in_array($name, $applied, true)) {
            continue;
        }
        $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            $pdo->exec($statement);           // DDL commits on its own in MySQL: keep each migration small
        }
        $pdo->prepare('INSERT INTO migrations (name) VALUES (?)')->execute([$name]);
        $done[] = $name;
    }
    return $done;
}
