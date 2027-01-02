<?php

namespace Tests\Feature;

use App\Support\Installer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The installation itself is tested over HTTP: tests/install-http.php. */
class InstallGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->detectEnvironment(fn () => 'production');
        config(['splearn.installed' => null, 'splearn.db_configured' => true]);
    }

    public function test_a_new_copy_goes_to_the_installer(): void
    {
        config(['splearn.db_configured' => false]);
        $this->assertSame('http://localhost/install/', $this->get('/login')->assertStatus(302)->headers->get('Location'));
        $this->get('/install')->assertOk()->assertSee('name="db_name"', false);
        $this->get('/themes/savana/theme.css')->assertOk();
    }

    public function test_the_site_is_blocked_while_the_folder_is_there(): void
    {
        $this->user('admin');
        $this->get('/login')->assertStatus(503)->assertSee('public/install/');
        $this->get('/install')->assertStatus(503)->assertDontSee('<form', false);
        $this->app->detectEnvironment(fn () => 'testing');                       // without the form token
        $this->post('/install', ['db_name' => 'x'])->assertForbidden();
        $this->delete('/install-folder')->assertForbidden();
        $this->assertTrue(Installer::present());
    }

    public function test_a_database_that_does_not_answer_never_opens_the_installer(): void
    {
        $this->assertSame('new', Installer::state());                            // tables, but no administrator yet
        $db = config('database.connections.mysql');
        config(['database.connections.mysql.port' => '1']);
        DB::purge();
        $this->assertSame('locked', Installer::state());
        $this->get('/install')->assertStatus(503)->assertSee('.env')->assertDontSee('<form', false);
        config(['database.connections.mysql' => $db]);
        DB::purge();
    }
}
