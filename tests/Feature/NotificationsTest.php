<?php

namespace Tests\Feature;

use App\Mail\NotificationMail;
use App\Support\Notifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_teachers_hear_about_a_request_in_their_language(): void
    {
        Mail::fake();
        $teacher = $this->user('teacher', ['lang' => 'en']);
        $quiet = $this->user('admin', ['notify_email' => false]);
        $this->user('teacher', ['status' => 'disabled']);
        $student = $this->user('student', ['name' => 'Ana :course']);
        $this->actingAs($student)->post('/courses/pedido/enrollment');
        $this->post('/courses/pedido/enrollment');                                   // asking again does not repeat it

        $this->assertEqualsCanonicalizing([$teacher->id, $quiet->id], DB::table('notifications')->pluck('user_id')->all());
        Mail::assertSentCount(1);
        Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($teacher) {
            $mail->assertSeeInText('Ana :course')->assertSeeInText('http://localhost/courses/pedido')->assertSeeInText('http://localhost/profile');

            return $mail->hasTo($teacher->email) && $mail->locale === 'en';
        });
        $this->flushSession()->actingAs($teacher)->get('/notifications')->assertSee('Ana :course pediu para entrar em «Pedido PT»')->assertSee('bell-btn__count', false);
    }

    public function test_open_and_mark_as_read(): void
    {
        $user = $this->user();
        $other = $this->user();
        foreach ([$user, $user, $other] as $to) {
            DB::table('notifications')->insert(['user_id' => $to->id, 'type' => 'enroll_added', 'params' => '{"course":"aberto"}', 'link' => 'https://example.org/']);
        }
        [$first, $second, $foreign] = DB::table('notifications')->orderBy('id')->pluck('id')->all();
        $this->actingAs($user)->get("/notifications/$first")->assertRedirect('/courses/aberto');
        $this->assertSame(1, Notifications::unread($user));
        $this->get("/notifications/$foreign")->assertNotFound();
        $this->post('/notifications/read')->assertRedirect('/notifications');
        $this->assertSame([0, 1], [Notifications::unread($user), Notifications::unread($other)]);
        $this->get('/notifications')->assertDontSee('is-unread')->assertDontSee('bell-btn__count');
    }

    public function test_types_of_the_plain_php_version_and_unknown_ones(): void
    {
        $user = $this->user();
        foreach (['cert_issued' => '{"course":"aberto","code":"AB"}', 'reminder' => '{"teacher":"Rui","course":"aberto"}', 'payments.paid' => '{"x":[1]}', 'enroll_added' => 'null'] as $type => $params) {
            DB::table('notifications')->insert(['user_id' => $user->id, 'type' => $type, 'params' => $params, 'link' => 'certificate.php?c=AB']);
        }
        $this->actingAs($user)->get('/notifications')->assertOk()->assertSee('(código AB)')->assertSee('Rui lembra-te');
        $goes = ['cert_issued' => '/courses/aberto', 'reminder' => '/courses/aberto/lessons', 'payments.paid' => '/notifications', 'enroll_added' => '/notifications'];
        foreach ($goes as $type => $to) {
            $this->get('/notifications/'.DB::table('notifications')->where('type', $type)->value('id'))->assertRedirect($to);
        }
    }
}
