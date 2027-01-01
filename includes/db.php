<?php
/**
 * PDO connection, opened on first use.
 * Returns null when the database is not reachable, so pages still render
 * (the player then keeps progress in the browser).
 */
function db(): ?PDO
{
    static $pdo = false;
    if ($pdo !== false) {
        return $pdo;
    }
    $cfg = config('database');
    try {
        $pdo = new PDO(
            "mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['name']};charset={$cfg['charset']}",
            $cfg['user'],
            $cfg['pass'],
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_TIMEOUT            => 3,
            ]
        );
    } catch (PDOException $e) {
        error_log('[splearn] database unavailable: ' . $e->getMessage());
        $pdo = null;
    }
    return $pdo;
}
