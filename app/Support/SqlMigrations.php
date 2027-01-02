<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Applies the .sql files of a folder in name order, each once, recorded in the table "migrations" of SP.learn. */
class SqlMigrations
{
    /** @return list<string> names applied now */
    public static function apply(string $dir): array
    {
        $hasTables = Schema::hasTable('lesson_progress');
        DB::statement('CREATE TABLE IF NOT EXISTS migrations (
            name       VARCHAR(190) NOT NULL PRIMARY KEY,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        $applied = DB::table('migrations')->pluck('name')->all();
        if (! $applied && $hasTables) {                   // databases older than the "migrations" table
            DB::table('migrations')->insert(['name' => $applied[] = '001_initial.sql']);
        }

        $done = [];
        foreach (glob($dir.'/*.sql') ?: [] as $file) {    // glob() sorts by name
            $name = basename($file);
            if (in_array($name, $applied, true)) {
                continue;
            }
            $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                DB::unprepared($statement);
            }
            DB::table('migrations')->insert(['name' => $done[] = $name]);
        }

        return $done;
    }
}
