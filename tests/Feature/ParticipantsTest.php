<?php

namespace Tests\Feature;

use App\Mail\Invitation;
use App\Mail\NotificationMail;
use App\Models\Certificate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ParticipantsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/courses/pedido/participants';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutDefer();
    }

    private function enrol(User $user, string $status = 'active'): User
    {
        DB::table('enrollments')->insert(['user_id' => $user->id, 'course_slug' => 'pedido', 'status' => $status]);

        return $user;
    }

    private function enrolment(User $user): ?string
    {
        return DB::table('enrollments')->where('user_id', $user->id)->where('course_slug', 'pedido')->value('status');
    }

    public function test_students_cannot_see_or_change_anything(): void
    {
        $waiting = $this->enrol($this->user(), 'pending');
        $this->actingAs($waiting)->get(self::URL)->assertForbidden();
        $this->post(self::URL, ['emails' => $waiting->email])->assertForbidden();
        $this->post(self::URL.'/import', ['rows' => $waiting->email])->assertForbidden();
        $this->post(self::URL.'/approve')->assertForbidden();
        $this->put(self::URL."/$waiting->id")->assertForbidden();
        $this->delete(self::URL."/$waiting->id")->assertForbidden();
        $this->put(self::URL."/$waiting->id/certificate")->assertForbidden();
        $this->delete(self::URL."/$waiting->id/certificate")->assertForbidden();
        $this->assertSame('pending', $this->enrolment($waiting));
    }

    public function test_requests(): void
    {
        [$ana, $rui, $zita, $ines] = [$this->user('student', ['name' => 'Ana']), $this->user('student', ['name' => 'Rui']), $this->user(), $this->user('student', ['name' => 'Inês Lã'])];
        foreach ([$ana, $rui, $zita] as $u) {
            $this->enrol($u, 'pending');
        }
        $this->actingAs($teacher = $this->user('teacher'));
        $this->get(self::URL)->assertOk()->assertSee('Ana')->assertSee('Aprovar todos')->assertSee('Participantes</span><span class="counter">3</span>', false);
        $this->put(self::URL."/$ana->id")->assertRedirect(self::URL);
        $this->assertSame(['active', $teacher->id], [$this->enrolment($ana), DB::table('enrollments')->where('user_id', $ana->id)->value('approved_by')]);
        $this->put(self::URL."/$ana->id")->assertNotFound();                      // no request any more
        $this->put(self::URL."/$ines->id")->assertNotFound();                     // never asked
        $this->followingRedirects()->delete(self::URL."/$rui->id")->assertSee('Pedido recusado');
        $this->followingRedirects()->post(self::URL.'/approve')->assertSee('1 inscrição(ões) aprovada(s)');
        $this->assertSame([null, 'active', null], [$this->enrolment($rui), $this->enrolment($zita), $this->enrolment($ines)]);
        $this->assertSame(['enroll_added', 'enroll_removed', 'enroll_added'], DB::table('notifications')->orderBy('id')->pluck('type')->all());

        $this->enrol($ines);
        $this->get(self::URL.'?q=INES+la')->assertSee($ines->email)->assertDontSee($zita->email);
        $this->followingRedirects()->delete(self::URL."/$ines->id")->assertSee('O progresso fica guardado');
        $this->delete(self::URL."/$ines->id")->assertNotFound();
    }

    public function test_enrol_by_email(): void
    {
        [$new, $in, $off] = [$this->user(), $this->enrol($this->user()), $this->user('student', ['status' => 'disabled'])];
        $this->actingAs($this->user('teacher'));
        $this->followingRedirects()->post(self::URL, ['emails' => strtoupper($new->email).", $in->email;\n$off->email nada@escola.local"])
            ->assertSee('1 aluno(s) inscrito(s); 1 já estavam inscritos')->assertSee("Sem conta ativa com estes e-mails: $off->email, nada@escola.local");
        $this->assertSame(['active', null], [$this->enrolment($new), $this->enrolment($off)]);
        $this->post(self::URL, ['emails' => ['x']])->assertRedirect();
    }

    public function test_import_creates_accounts_only_for_who_may(): void
    {
        $known = $this->user();
        $csv = "Nome;E-mail\r\nJosé Gonçalves;JOSE@escola.local\r\n$known->email\tQualquer\r\nsem-nome@escola.local\r\nlinha sem correio\r\n";
        $file = fn () => UploadedFile::fake()->createWithContent('turma.csv', mb_convert_encoding($csv, 'Windows-1252', 'UTF-8'));

        $this->actingAs($this->user('teacher'));
        $this->followingRedirects()->post(self::URL.'/import', ['csv' => $file()])->assertSee('Inscritos: 1 (contas novas: 0)')->assertSee('jose@escola.local');
        $this->assertFalse(User::where('email', 'jose@escola.local')->exists());

        $this->flushSession()->actingAs($this->user('admin', ['name' => 'Direção']));
        $this->followingRedirects()->post(self::URL.'/import', ['csv' => $file(), 'rows' => '<b>x</b>'])->assertSee('Inscritos: 1 (contas novas: 1). Já estavam inscritos: 1')
            ->assertSee('sem-nome@escola.local (falta o nome)')->assertSee('linha sem correio')->assertSee('&lt;b&gt;x', false);
        $jose = User::where('email', 'jose@escola.local')->firstOrFail();
        $this->assertSame(['José Gonçalves', 'student', 'active'], [$jose->name, $jose->role, $this->enrolment($jose)]);
        Mail::assertSent(Invitation::class, 1);
        Mail::assertNotSent(NotificationMail::class, fn ($mail) => $mail->hasTo($jose->email));       // one e-mail is enough

        $this->post(self::URL.'/import', ['csv' => UploadedFile::fake()->create('grande.csv', 1001)])->assertSessionHasErrors('csv');
    }

    public function test_invitation_link_works_for_days_and_only_once(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post('/admin/users', ['name' => 'Eva Zua', 'email' => 'EVA@escola.local', 'role' => 'teacher'])->assertRedirect('/admin/users');
        $link = '';
        Mail::assertSent(Invitation::class, function (Invitation $mail) use (&$link, $admin) {
            $mail->assertSeeInText($admin->name)->assertSeeInText('válida durante 7 dias');
            $link = $mail->link();

            return $mail->hasTo('eva@escola.local');
        });
        $eva = User::where('email', 'eva@escola.local')->firstOrFail();
        $this->assertSame('teacher', $eva->role);
        $token = basename(parse_url($link, PHP_URL_PATH));
        $form = ['token' => $token, 'email' => $eva->email, 'password' => 'lagoa-azul-77', 'password_confirmation' => 'lagoa-azul-77'];

        $this->travel(6)->days();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get($link)->assertOk()->assertSee('name="password"', false);
        $this->post('/reset-password', ['token' => str_repeat('a', 64)] + $form)->assertRedirect('/forgot-password');
        $this->post('/reset-password', $form)->assertRedirect('/login');
        $this->assertTrue(Hash::check('lagoa-azul-77', $eva->fresh()->password_hash));
        $this->assertSame(0, DB::table('invitation_tokens')->count());
        $this->post('/reset-password', ['password' => 'outra-lagoa-8', 'password_confirmation' => 'outra-lagoa-8'] + $form)->assertRedirect('/forgot-password');
        $this->assertTrue(Hash::check('lagoa-azul-77', $eva->fresh()->password_hash));
    }

    public function test_an_old_invitation_does_not_work(): void
    {
        $this->actingAs($this->user('admin'))->post('/admin/users', ['name' => 'Eva Zua', 'email' => 'eva@escola.local', 'role' => 'student']);
        $link = Mail::sent(Invitation::class)->first()->link();
        $this->travel(8)->days();
        $this->get($link)->assertOk()->assertDontSee('name="password"', false);
    }

    public function test_certificate_revoked_and_restored(): void
    {
        $ana = $this->enrol($this->user());
        $certificate = Certificate::create(['code' => 'ABCDEFGH2345', 'user_id' => $ana->id, 'course_slug' => 'pedido', 'student_name' => 'Ana', 'course_title' => '"X"', 'hours' => 2, 'lessons' => 1, 'issued_at' => now()]);
        $this->actingAs($teacher = $this->user('teacher'));
        $this->get(self::URL)->assertSee('Revogar certificado')->assertDontSee('Repor certificado');
        $this->delete(self::URL."/$ana->id/certificate")->assertRedirect(self::URL);
        $this->delete(self::URL."/$ana->id/certificate")->assertRedirect(self::URL);           // twice changes nothing
        $this->assertSame($teacher->id, $certificate->fresh()->revoked_by);
        $this->get('/certificate/ABCD-EFGH-2345')->assertSee('foi revogado');
        $this->get(self::URL)->assertSee('Repor certificado');
        $this->put(self::URL."/$ana->id/certificate")->assertRedirect(self::URL);
        $this->get('/certificate/ABCD-EFGH-2345')->assertSee('Certificado válido');
        $this->assertSame(['cert_revoked', 'cert_restored'], DB::table('notifications')->orderBy('id')->pluck('type')->all());
        $this->delete(self::URL.'/'.$this->user()->id.'/certificate')->assertNotFound();
    }
}
