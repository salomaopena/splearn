<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDOException;

/** The steps of the web installer, and the state of this installation. */
class Installer
{
    private const UNKNOWN_DATABASE = 1049;

    /** Keys of .env, by field of the form. */
    public const DB_KEYS = ['db_host' => 'SP_DB_HOST', 'db_port' => 'SP_DB_PORT', 'db_name' => 'SP_DB_NAME', 'db_user' => 'SP_DB_USER', 'db_pass' => 'SP_DB_PASS'];

    public static function folder(): string
    {
        return public_path('install');
    }

    /** Is the installer folder still on the server? */
    public static function present(): bool
    {
        return is_dir(self::folder());
    }

    /**
     * installed  the installer finished, or the database already has an administrator
     * locked     there are settings but the database does not answer: never let a visitor replace them
     * new        ready to be installed
     */
    public static function state(): string
    {
        if (config('splearn.installed')) {
            return 'installed';
        }
        if (! config('splearn.db_configured')) {
            return 'new';
        }
        try {
            return self::hasAdmin() ? 'installed' : 'new';
        } catch (PDOException $e) {
            return self::code($e) === self::UNKNOWN_DATABASE ? 'new' : 'locked';
        }
    }

    /** Connects with these settings for the rest of the request. Creates the database when the MySQL user may. */
    public static function connect(array $db): void
    {
        config(['database.connections.mysql' => array_merge(config('database.connections.mysql'), $db)]);
        DB::purge();
        try {
            DB::connection()->getPdo();
        } catch (PDOException $e) {
            if (self::code($e) !== self::UNKNOWN_DATABASE || ! preg_match('/^[A-Za-z0-9_-]+$/', $db['database'])) {
                throw $e;
            }
            config(['database.connections.mysql.database' => null]);
            DB::purge();
            DB::statement("CREATE DATABASE IF NOT EXISTS `{$db['database']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            config(['database.connections.mysql.database' => $db['database']]);
            DB::purge();
        }
    }

    public static function migrate(): void
    {
        Artisan::call('migrate', ['--force' => true]);
    }

    public static function hasAdmin(): bool
    {
        try {
            return User::where('role', 'admin')->where('status', 'active')->exists();
        } catch (QueryException $e) {
            if ($e->getCode() === '42S02') {              // no tables yet
                return false;
            }
            throw $e;
        }
    }

    /** Creates an administrator, or promotes an existing account and sets its password. */
    public static function admin(string $name, string $email, string $password): User
    {
        $user = User::firstOrNew(['email' => strtolower($email)]);
        $user->forceFill(['name' => $name, 'role' => 'admin', 'status' => 'active', 'password_hash' => $password])->save();

        return $user;
    }

    /** MySQL error number. */
    public static function code(PDOException $e): int
    {
        return (int) ($e->errorInfo[1] ?? $e->getPrevious()?->getCode() ?: $e->getCode());
    }
}
