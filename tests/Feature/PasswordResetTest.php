<?php

namespace Tests\Feature;

use App\Mail\PasswordLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function link(User $user): string
    {
        Mail::fake();
        $this->withoutDefer()->post('/forgot-password', ['email' => strtoupper($user->email)])->assertRedirect('/forgot-password');
        $link = null;
        Mail::assertSent(PasswordLink::class, function (PasswordLink $mail) use (&$link, $user) {
            $mail->assertSeeInText($user->name);
            $mail->assertSeeInText($link = $mail->link());

            return $mail->hasTo($user->email);
        });

        return $link;
    }

    public function test_the_link_changes_the_password_once(): void
    {
        $user = $this->user();
        $link = $this->link($user);
        $this->get($link)->assertOk()->assertSee('name="password"', false)->assertHeader('Referrer-Policy', 'no-referrer');
        $token = basename(parse_url($link, PHP_URL_PATH));
        $form = ['token' => $token, 'email' => $user->email, 'password' => 'vento-de-maio-3', 'password_confirmation' => 'vento-de-maio-3'];
        $this->post('/reset-password', ['password' => '123'] + $form)->assertSessionHasErrors('password');
        $this->post('/reset-password', $form)->assertRedirect('/login');
        $this->assertTrue(Hash::check('vento-de-maio-3', $user->fresh()->password_hash));
        $this->get($link)->assertSee(__('auth.reset_invalid'));
        $this->post('/reset-password', ['password' => 'terceira-vez-5', 'password_confirmation' => 'terceira-vez-5'] + $form)->assertRedirect('/forgot-password');
        $this->assertTrue(Hash::check('vento-de-maio-3', $user->fresh()->password_hash));
    }

    public function test_the_link_expires_and_belongs_to_one_account(): void
    {
        $link = $this->link($this->user());
        $other = $this->user();
        $this->get(strtok($link, '?').'?email='.$other->email)->assertSee(__('auth.reset_invalid'));
        $this->travel(61)->minutes();
        $this->get($link)->assertSee(__('auth.reset_invalid'));
    }

    public function test_unknown_and_disabled_accounts_get_the_same_page_and_no_mail(): void
    {
        Mail::fake();
        $disabled = $this->user(with: ['status' => 'disabled']);
        foreach ([$disabled->email, 'ninguem@escola.local'] as $email) {
            $this->withoutDefer()->post('/forgot-password', ['email' => $email])->assertRedirect('/forgot-password')->assertSessionHas('flash.type', 'success');
        }
        Mail::assertNothingSent();
    }

    public function test_the_address_in_the_mail_does_not_come_from_the_request(): void
    {
        config(['splearn.public_url' => 'https://escola.ao/ead']);
        $link = (new PasswordLink($this->user(), 'abc'))->link();
        $this->assertStringStartsWith('https://escola.ao/ead/reset-password/abc?email=', $link);
    }
}
