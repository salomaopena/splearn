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

    public function test_a_database_from_before_laravel_keeps_its_data(): void
    {
        $user = $this->user('teacher');
        $files = count(glob(database_path('migrations/*.sql')));
        $this->assertSame($files, DB::table('migrations')->count());

        // As the version before Laravel leaves it: its own tables, none of Laravel's.
        foreach (['laravel_migrations', 'password_reset_tokens', 'cache', 'cache_locks', 'invitation_tokens'] as $table) {
            Schema::drop($table);
        }
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame($files, DB::table('migrations')->count());
        $this->assertSame('teacher', $user->fresh()->role);
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));
        $this->assertSame([], SqlMigrations::apply(database_path('migrations')));
    }
}
