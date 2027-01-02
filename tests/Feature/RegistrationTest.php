<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private array $form = ['name' => 'Ana Ventura', 'email' => 'Ana@Escola.local', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];

    public function test_creates_a_student_and_signs_in(): void
    {
        $this->post('/register', $this->form + ['role' => 'admin', 'status' => 'disabled'])->assertRedirect('/courses');
        $user = User::where('email', 'ana@escola.local')->sole();
        $this->assertSame(['student', 'active'], [$user->role, $user->status]);
        $this->assertNotSame(self::PASSWORD, $user->password_hash);
        $this->assertAuthenticatedAs($user);
    }

    public function test_each_mistake_has_its_message(): void
    {
        $this->user(with: ['email' => 'ja@existe.local']);
        $cases = [
            [['name' => 'A'], 'name', 'auth.err_name'],
            [['email' => 'sem-arroba'], 'email', 'auth.err_email'],
            [['email' => 'JA@existe.local'], 'email', 'auth.err_email_taken'],
            [['password' => ''], 'password', 'auth.err_password_short'],
            [['password' => '1234567'], 'password', 'auth.err_password_short'],
            [['password' => str_repeat('ã', 37)], 'password', 'auth.err_password_long'],
            [['password' => 'Angola123'], 'password', 'auth.err_password_common'],
            [['email' => 'ventura@x.local', 'password' => 'ventura-2026'], 'password', 'auth.err_password_common'],
            [['password_confirmation' => 'outra'], 'password_confirmation', 'auth.err_password_match'],
        ];
        foreach ($cases as [$change, $field, $key]) {
            $this->post('/register', $change + $this->form)->assertSessionHasErrors([$field => __($key)]);
        }
        $this->assertGuest();
        $this->assertSame(1, User::count());
    }

    public function test_limit_of_new_accounts_from_one_address(): void
    {
        config(['splearn.throttle.register' => 1]);
        $this->post('/register', $this->form);
        $this->post('/logout');
        $this->post('/register', ['email' => 'b@escola.local'] + $this->form)->assertSessionHasErrors(['form' => __('auth.err_register_limit')]);
        $this->assertSame(1, User::count());
    }

    public function test_registration_can_be_turned_off(): void
    {
        config(['splearn.allow_registration' => false]);
        $this->get('/register')->assertNotFound();
        $this->post('/register', $this->form)->assertNotFound();
        $this->get('/login')->assertDontSee('/register');
    }
}
