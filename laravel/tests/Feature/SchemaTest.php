<?php

namespace Tests\Feature;

use App\Support\SqlMigrations;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use DatabaseMigrations;

    public function test_a_database_of_the_plain_php_version_keeps_its_data(): void
    {
        $user = $this->user('teacher');
        $files = count(glob(config('splearn.paths.sql').'/*.sql'));
        $this->assertSame($files, DB::table('migrations')->count());

        // As the plain PHP version leaves it: its own tables, none of Laravel's.
        foreach (['laravel_migrations', 'password_reset_tokens', 'cache', 'cache_locks'] as $table) {
            Schema::drop($table);
        }
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame($files, DB::table('migrations')->count());
        $this->assertSame('teacher', $user->fresh()->role);
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));
        $this->assertSame([], SqlMigrations::apply(config('splearn.paths.sql')));
    }
}
