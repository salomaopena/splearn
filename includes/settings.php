<?php
/**
 * Settings stored in the database (table `settings`), changed from the admin pages.
 * Defaults stay in config/*.php; a missing table or database simply gives the default.
 */

function settings_all(bool $refresh = false): array
{
    static $all = null;
    if ($all === null || $refresh) {
        try {
            $all = db() ? db()->query('SELECT name, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR) : [];
        } catch (PDOException) {
            $all = [];                                    // table not created yet: run database/install.php
        }
    }
    return $all;
}

function setting_get(string $name, ?string $default = null): ?string
{
    return settings_all()[$name] ?? $default;
}

function setting_set(string $name, string $value): void
{
    db()->prepare('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')
        ->execute([$name, $value]);
    settings_all(true);
}
