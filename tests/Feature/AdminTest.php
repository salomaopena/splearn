<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_for_administrators(): void
    {
        $other = $this->user();
        $this->get('/admin/users')->assertRedirect('/login');
        foreach (['student', 'teacher'] as $role) {
            $this->flushSession()->actingAs($this->user($role));
            $this->get('/admin/users')->assertForbidden();
            $this->post('/admin/users', ['name' => 'Intruso', 'email' => 'i@escola.local', 'role' => 'admin'])->assertForbidden();
            $this->put("/admin/users/$other->id", ['role' => 'admin', 'status' => 'active'])->assertForbidden();
            $this->get('/admin/mail')->assertForbidden();
            $this->post('/admin/mail', ['to' => $other->email])->assertForbidden();
            $this->get('/courses')->assertDontSee('/admin/');
        }
        $this->assertSame(0, User::where('role', 'admin')->count());
    }

    public function test_search_and_pages(): void
    {
        $this->actingAs($this->user('admin'));
        $ana = $this->user('teacher', ['name' => 'Ana 100%']);
        for ($i = 0; $i < 51; $i++) {
            $this->user();
        }
        $this->get('/admin/users')->assertOk()->assertSee('53 utilizadores')->assertSee('Página 1 de 2')->assertSee('/admin/mail');
        $this->get('/admin/users?page=2')->assertSee($ana->email);
        $this->get('/admin/users?q='.urlencode('100%'))->assertSee($ana->email)->assertSee('1 utilizadores');
        $this->get('/admin/users?role=teacher')->assertSee($ana->email)->assertSee('1 utilizadores');
        $this->get('/admin/users?q[]=x&role[]=y')->assertOk()->assertSee('53 utilizadores');
    }

    public function test_role_and_status(): void
    {
        $admin = $this->user('admin');
        $ana = $this->user();
        $this->actingAs($admin)->put("/admin/users/$ana->id", ['role' => 'teacher', 'status' => 'disabled', 'email' => 'x@y.z', 'password_hash' => 'x']);
        $this->assertSame(['teacher', 'disabled', $ana->email, $ana->password_hash], array_values($ana->fresh()->only(['role', 'status', 'email', 'password_hash'])));
        $this->put("/admin/users/$ana->id", ['role' => 'deus', 'status' => 'active'])->assertSessionHasErrors('role');
        $this->put("/admin/users/$ana->id", ['role' => ['admin'], 'status' => 'active'])->assertSessionHasErrors('role');
        $this->put("/admin/users/$admin->id", ['role' => 'student', 'status' => 'disabled']);
        $this->assertSame(['admin', 'active'], [$admin->fresh()->role, $admin->fresh()->status]);
        $this->assertSame('teacher', $ana->fresh()->role);
        $this->flushSession()->actingAs($ana->fresh())->get('/courses')->assertRedirect('/login');
    }

    public function test_create_an_account(): void
    {
        Mail::fake();
        $this->actingAs($admin = $this->user('admin'));
        $this->post('/admin/users', ['name' => 'X', 'email' => $admin->email, 'role' => 'deus'])->assertSessionHasErrors(['name', 'email', 'role']);
        $this->post('/admin/users', ['name' => ['x'], 'email' => ['y']])->assertSessionHasErrors(['name', 'email', 'role']);
        $this->assertSame(1, DB::table('users')->count());
        $this->followingRedirects()->post('/admin/users', ['name' => 'Eva Zua', 'email' => 'eva@escola.local', 'role' => 'student'])->assertSee('O convite segue para eva@escola.local');
    }

    public function test_mail_page_and_test_message(): void
    {
        $log = storage_path('framework/testing/mail.log');
        @unlink($log);
        config(['logging.channels.mail.path' => $log, 'mail.default' => 'log']);
        $this->actingAs($this->user('admin'));
        $this->get('/admin/mail')->assertOk()->assertSee('Ainda não há mensagens no registo');
        $this->followingRedirects()->post('/admin/mail', ['to' => 'direcao@escola.local'])->assertSee('Mensagem enviada para direcao@escola.local')->assertSee('Teste de e-mail · SP.learn → direcao@escola.local');
        $this->post('/admin/mail', ['to' => 'x'])->assertSessionHasErrors('to');

        config(['mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'smtp', 'scheme' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'username' => 'ead', 'password' => 'segredo-smtp', 'timeout' => 1]]);
        $this->get('/admin/mail')->assertSee('127.0.0.1:1')->assertSee('definida')->assertDontSee('segredo-smtp');
        $this->followingRedirects()->post('/admin/mail', ['to' => 'direcao@escola.local'])->assertSee('Não foi possível enviar')->assertDontSee('segredo-smtp');
    }
}
