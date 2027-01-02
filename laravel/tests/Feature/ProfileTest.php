<?php

namespace Tests\Feature;

use App\Support\Avatar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_details(): void
    {
        $user = $this->user('student', ['lang' => 'pt']);
        $taken = $this->user();
        $this->actingAs($user)->get('/profile')->assertOk()->assertSee($user->email);
        $this->put('/profile', ['name' => ' Novo Nome ', 'email' => $user->email, 'lang' => 'en', 'role' => 'admin'])
            ->assertRedirect('/profile')->assertPlainCookie('lang', 'en')->assertSessionHas('flash.message', 'Changes saved.');
        $user->refresh();
        $this->assertSame(['Novo Nome', 'en', 'student'], [$user->name, $user->lang, $user->role]);

        $this->put('/profile', ['name' => 'x', 'email' => $user->email, 'lang' => 'pt'])->assertSessionHasErrors('name');
        $this->put('/profile', ['name' => 'Ana', 'email' => $taken->email, 'lang' => 'pt'])->assertSessionHasErrors('email');
        $this->put('/profile', ['name' => 'Ana', 'email' => 'nova@escola.local', 'lang' => 'pt'])->assertSessionHasErrors('current');
        $this->put('/profile', ['name' => 'Ana', 'email' => 'nova@escola.local', 'lang' => 'pt', 'current' => ['x']])->assertSessionHasErrors('current');
        $this->assertNotSame('nova@escola.local', $user->fresh()->email);
        $this->put('/profile', ['name' => 'Ana', 'email' => 'Nova@escola.local', 'lang' => 'pt', 'current' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->assertSame('nova@escola.local', $user->fresh()->email);
    }

    public function test_password_signs_out_the_other_devices_only(): void
    {
        $user = $this->user();
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->get('/profile')->assertOk();
        $old = session()->all();

        $new = 'outra-frase-comprida';
        $this->put('/profile/password', ['current_password' => 'errada', 'password' => $new, 'password_confirmation' => $new])->assertSessionHasErrors('current_password');
        $this->put('/profile/password', ['current_password' => self::PASSWORD, 'password' => '123', 'password_confirmation' => '123'])->assertSessionHasErrors('password');
        $this->put('/profile/password', ['current_password' => self::PASSWORD, 'password' => $new, 'password_confirmation' => 'x'])->assertSessionHasErrors('password_confirmation');
        $this->put('/profile/password', ['current_password' => self::PASSWORD, 'password' => $new, 'password_confirmation' => $new])->assertSessionHasNoErrors()->assertRedirect('/profile');
        $this->assertTrue(Hash::check($new, $user->fresh()->password_hash));
        $this->app['auth']->forgetGuards();
        $this->get('/profile')->assertOk();

        $this->flushSession()->app['auth']->forgetGuards();
        $this->withSession($old)->get('/profile')->assertRedirect('/login');
    }

    public function test_guessing_the_current_password_is_limited(): void
    {
        $this->actingAs($this->user());
        $try = fn (string $password) => $this->put('/profile/password', ['current_password' => $password, 'password' => 'outra-frase-comprida', 'password_confirmation' => 'outra-frase-comprida']);
        for ($i = 0; $i < 5; $i++) {
            $try('errada');
        }
        $try(self::PASSWORD)->assertSessionHasErrors('current_password');
    }

    public function test_photo(): void
    {
        Storage::fake('local');
        $user = $this->user();
        $this->actingAs($user)->post('/profile/photo', ['photo' => UploadedFile::fake()->image('eu.jpg', 600, 400)])->assertSessionHas('flash.type', 'success');
        $url = Avatar::url($user);
        $this->get('/courses')->assertSee(e($url), false);
        $image = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp')->baseResponse->getFile()->getPathname();
        $this->assertSame([256, 256, IMAGETYPE_WEBP], array_slice(getimagesize($image), 0, 3));
        $this->get("/avatars/$user->id")->assertForbidden();
        $this->get(str_replace("avatars/$user->id", 'avatars/'.($user->id + 1), $url))->assertForbidden();

        $this->post('/profile/photo', ['photo' => UploadedFile::fake()->createWithContent('eu.jpg', '<?php echo 1;')])->assertSessionHas('flash.message', __('avatar.err_type'));
        $this->post('/profile/photo', ['photo' => UploadedFile::fake()->create('eu.jpg', 6000)])->assertSessionHas('flash.message', __('avatar.err_size'));
        $this->post('/profile/photo')->assertSessionHas('flash.type', 'danger');
        $this->get($url)->assertOk();
        $this->delete('/profile/photo');
        $this->assertNull(Avatar::url($user));
    }

    public function test_notification_emails_and_own_data(): void
    {
        $user = $this->user();
        $other = $this->user();
        foreach ([$user, $other] as $who) {
            DB::table('lesson_notes')->insert(['user_id' => $who->id, 'course_slug' => 'aberto', 'lesson_id' => 'L1', 'body' => "nota de $who->email"]);
            DB::table('notifications')->insert(['user_id' => $who->id, 'type' => 'enroll_added', 'params' => '{"course":"aberto"}']);
        }
        $this->actingAs($user)->put('/profile/notifications', []);
        $this->assertFalse($user->fresh()->notify_email);
        $data = $this->get('/profile/data')->assertOk()->assertHeader('Content-Disposition')->assertDontSee($other->email)->assertDontSee('password')->json();
        $this->assertSame($user->email, $data['account']['email']);
        $this->assertSame("nota de $user->email", $data['notes'][0]['body']);
        $this->assertSame(['course' => 'aberto'], $data['notifications'][0]['params']);
        $this->put('/profile/notifications', ['notify_email' => '1']);
        $this->assertTrue($user->fresh()->notify_email);
    }
}
