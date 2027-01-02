<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SignInTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_ask_to_sign_in_and_then_open_the_page_asked_for(): void
    {
        $user = $this->user();
        $this->get('/courses/aberto')->assertRedirect('/login');
        $this->followingRedirects()->get('/courses')->assertSee('Entra para continuar.');
        $this->get('/courses/aberto');
        $this->post('/login', ['email' => strtoupper($user->email), 'password' => self::PASSWORD])->assertRedirect('/courses/aberto');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_passwords_of_the_plain_php_version_keep_working(): void
    {
        $user = $this->user();
        $user->newQuery()->whereKey($user->id)->toBase()->update(['password_hash' => password_hash('senha da escola', PASSWORD_BCRYPT, ['cost' => 5])]);
        $this->post('/login', ['email' => $user->email, 'password' => 'senha da escola'])->assertRedirect('/courses');
        $this->assertTrue(Hash::check('senha da escola', $user->fresh()->password_hash));
    }

    public function test_wrong_password_and_unknown_account_get_the_same_answer(): void
    {
        $user = $this->user();
        $wrong = __('auth.err_credentials');
        $this->post('/login', ['email' => $user->email, 'password' => 'x'])->assertSessionHasErrors(['form' => $wrong]);
        $this->post('/login', ['email' => 'ninguem@escola.local', 'password' => 'x'])->assertSessionHasErrors(['form' => $wrong]);
        $this->post('/login', ['email' => ['a'], 'password' => ['b']])->assertSessionHasErrors('form');
        foreach (['/login', '/register', '/forgot-password', '/reset-password'] as $path) {
            $this->followingRedirects()->post($path, ['name' => ['a'], 'email' => ['a'], 'password' => ['b'], 'token' => ['c']])->assertOk();
        }
        $this->assertGuest();
    }

    public function test_an_account_without_password_cannot_sign_in(): void
    {
        $user = $this->user(with: ['password_hash' => null]);
        $this->post('/login', ['email' => $user->email, 'password' => ''])->assertSessionHasErrors('form');
        $this->assertGuest();
    }

    public function test_disabled_accounts_stay_out_and_are_signed_out(): void
    {
        $user = $this->user(with: ['status' => 'disabled']);
        $this->post('/login', ['email' => $user->email, 'password' => 'x'])->assertSessionHasErrors(['form' => __('auth.err_credentials')]);
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertSessionHasErrors(['form' => __('auth.err_disabled')]);
        $this->assertGuest();
        $this->actingAs($user)->get('/courses')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_too_many_tries_lock_the_account_for_a_while(): void
    {
        $user = $this->user();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'x']);
        }
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['form' => __('auth.err_throttled', ['n' => 15])]);
        $this->assertGuest();
        $this->travel(16)->minutes();
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/courses');
    }

    public function test_a_class_behind_one_address_can_sign_in(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $this->post('/login', ['email' => $this->user()->email, 'password' => self::PASSWORD])->assertRedirect('/courses');
            $this->post('/logout');
        }
    }

    public function test_a_new_password_signs_out_the_other_devices(): void
    {
        $user = $this->user();
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->get('/courses')->assertOk();
        $user->fresh()->forceFill(['password_hash' => 'outra-palavra-7'])->save();
        $this->app['auth']->forgetGuards();
        $this->get('/courses')->assertRedirect('/login');
    }

    public function test_sign_out(): void
    {
        $this->actingAs($this->user())->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/logout')->assertStatus(405);
    }

    public function test_security_headers_and_language(): void
    {
        $this->get('/login')->assertOk()->assertSee('Entrar')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/login', ['Accept-Language' => 'en-GB,pt;q=0.5'])->assertSee('Sign in');
        $this->get('/login?lang=en&x=1')->assertRedirect('/login?x=1')->assertPlainCookie('lang', 'en');
        $this->withUnencryptedCookie('lang', 'en')->get('/login', ['Accept-Language' => 'pt'])->assertSee('Sign in');
    }
}
