<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_accounts_only_on_a_test_computer(): void
    {
        config(['splearn.default_course' => 'aberto']);
        $this->app->detectEnvironment(fn () => 'production');
        $this->artisan('splearn:demo')->assertFailed();
        $this->assertSame(0, User::count());

        $this->app->detectEnvironment(fn () => 'development');
        $this->artisan('splearn:demo')->assertSuccessful();
        $this->artisan('splearn:demo')->assertSuccessful();                      // again: nothing twice
        $this->assertSame(3, User::count());
        $this->assertSame(4, DB::table('lesson_progress')->count());
        $this->app->detectEnvironment(fn () => 'testing');                       // without the form token
        $this->post('/login', ['email' => 'aluno@demo.local', 'password' => 'demo-1234']);
        $this->get('/courses/aberto')->assertOk();
        $this->assertAuthenticated();
    }

    public function test_check_finds_what_is_wrong(): void
    {
        config(['splearn.paths.courses' => base_path('courses')]);
        $this->artisan('splearn:check')->expectsOutputToContain('All checks passed')->assertSuccessful();

        config(['splearn.paths.courses' => base_path('tests/courses'), 'splearn.default_course' => 'aberto']);
        $this->artisan('splearn:check')->expectsOutputToContain('courses/partido/course.json')->assertFailed();
    }
}
