<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CertificatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['splearn.badge_key' => storage_path('framework/testing/badge-key.pem')]);      // never the real one
        Mail::fake();
    }

    private function graduate(float $score = 90): User
    {
        $user = $this->user('student', ['name' => 'Ana <i>Ventura</i>']);
        DB::table('enrollments')->insert(['user_id' => $user->id, 'course_slug' => 'aberto', 'status' => 'active']);
        foreach (['L1', 'L2', 'L3', 'L4'] as $lesson) {
            DB::table('lesson_progress')->insert(['user_id' => $user->id, 'course_slug' => 'aberto', 'lesson_id' => $lesson, 'completed_at' => now()]);
        }
        foreach (['q1', 'q2'] as $quiz) {
            DB::table('quiz_attempts')->insert(['user_id' => $user->id, 'course_slug' => 'aberto', 'quiz_id' => $quiz, 'answers' => '{}', 'correct' => '{}', 'score' => $score, 'passed' => $score >= 50]);
        }
        $this->actingAs($user);

        return $user;
    }

    private function issue(): Certificate
    {
        $this->post('/courses/aberto/certificate')->assertRedirect();

        return Certificate::firstOrFail();
    }

    public function test_what_is_missing(): void
    {
        $user = $this->graduate(59);
        $this->get('/courses/aberto')->assertSee('precisas de 60% de nota nas avaliações; tens 59%');
        $this->followingRedirects()->post('/courses/aberto/certificate')->assertSee('ainda não chega ao mínimo');
        DB::table('lesson_progress')->where('lesson_id', 'L4')->delete();
        $this->get('/courses/aberto')->assertSee('Faltam 1 aula(s)');
        $this->followingRedirects()->post('/courses/aberto/certificate')->assertSee('Ainda há aulas por concluir');
        DB::table('enrollments')->where('user_id', $user->id)->delete();
        $this->followingRedirects()->post('/courses/aberto/certificate')->assertSee('Precisas de estar inscrito');
        $this->assertSame(0, Certificate::count());
    }

    public function test_issued_once_and_checked_by_anyone(): void
    {
        $user = $this->graduate();
        $this->get('/courses/aberto')->assertSee('Obter certificado');
        $certificate = $this->issue();
        $this->assertSame($certificate->id, $this->issue()->id);
        $this->assertSame(1, Certificate::count());
        $this->assertSame(1, DB::table('notifications')->where('type', 'cert_issued')->count());

        // What is printed stays the same when the account changes.
        $user->forceFill(['name' => 'Outro Nome'])->save();
        $code = $certificate->formattedCode();
        $this->assertMatchesRegularExpression('/^[2-9A-HJKMNP-Z]{4}(-[2-9A-HJKMNP-Z]{4}){2}$/', $code);
        $this->get('/certificates')->assertSee($code)->assertSee('Aberto PT');
        $this->get("/certificate/$code")->assertSee('Open Badge')->assertSee('Podes partilhar');

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $page = $this->get("/certificate/$code")->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertSee('Certificado válido')->assertSee('Ana &lt;i&gt;Ventura', false)
            ->assertSee('Prof. Teste')->assertSee('<svg class="cert__qr"', false)->assertSee("http://localhost/certificate/$code")->assertDontSee('Podes partilhar')->assertDontSee($user->email);
        $this->assertStringNotContainsString('badges/'.$code.'/download', $page->getContent());
        $this->get('/certificate?c='.strtolower($certificate->code))->assertRedirect("/certificate/$code");
        $this->get("/certificate.php?c=$code")->assertRedirect("/certificate/$code");       // printed before Laravel
        $this->get('/certificate')->assertOk()->assertSee('name="c"', false);
        $this->get('/certificate/2222-2222-2222')->assertNotFound()->assertSee('Não existe nenhum certificado');
        $this->get('/certificate?c='.urlencode('../<x>'))->assertRedirect();
        $this->get('/certificates')->assertRedirect('/login');
    }

    public function test_a_revoked_one_says_so_and_does_not_come_back(): void
    {
        $this->graduate();
        $certificate = $this->issue();
        $certificate->update(['revoked_at' => now()]);
        $code = $certificate->formattedCode();
        $this->get("/certificate/$code")->assertOk()->assertSee('foi revogado')->assertDontSee('Certificado válido')->assertDontSee('onclick="print()"', false);
        $this->get('/courses/aberto')->assertSee('foi revogado. Fala com o formador');
        $this->followingRedirects()->post('/courses/aberto/certificate')->assertSee('foi revogado');
        $this->get("/badges/$code")->assertStatus(410);
        $this->get("/badges/$code/download")->assertStatus(410);
    }

    public function test_open_badge_is_signed_and_hides_the_email(): void
    {
        $user = $this->graduate();
        $code = $this->issue()->formattedCode();
        $bin = fn (string $s) => base64_decode(strtr($s, '-_', '+/'));

        $response = $this->withHeader('Accept-Language', 'en')->get("/badges/$code/download")->assertOk()->assertHeader('Access-Control-Allow-Origin', '*');
        $this->assertStringContainsString("open-badge-$code.jwt", $response->headers->get('Content-Disposition'));
        [$head, $claims, $signature] = explode('.', $response->getContent());
        $this->assertSame(1, openssl_verify("$head.$claims", $bin($signature), openssl_pkey_get_private(file_get_contents(config('splearn.badge_key'))) ? openssl_pkey_get_details(openssl_pkey_get_private(file_get_contents(config('splearn.badge_key'))))['key'] : '', OPENSSL_ALGO_SHA256));

        $head = json_decode($bin($head), true);
        $key = $this->get('/badges/keys')->assertOk()->assertHeader('Content-Type', 'application/jwk-set+json; charset=utf-8')->json('keys.0');
        $this->assertSame("http://localhost/badges/keys#{$key['kid']}", $head['kid']);
        $this->assertSame($key['n'], $head['jwk']['n']);
        $this->assertArrayNotHasKey('d', $key);

        $claims = json_decode($bin($claims), true);
        $identity = $claims['credentialSubject']['identifier'][0];
        $this->assertStringNotContainsString($user->email, json_encode($claims));
        $this->assertSame('sha256$'.hash('sha256', $user->email.$identity['salt']), $identity['identityHash']);
        $this->assertSame(['OpenBadgeCredential', 'Aberto PT', "http://localhost/certificate/$code"], [$claims['type'][1], $claims['name'], $claims['id']]);

        foreach ([$claims['issuer']['id'], $claims['credentialSubject']['achievement']['id']] as $id) {
            $this->assertSame($id, $this->get($id)->assertOk()->json('id'));
        }
        $this->get("/badges/$code")->assertOk()->assertJsonPath('credentialSubject.identifier.0.salt', $identity['salt']);
        $this->get('/badges/2222-2222-2222')->assertNotFound();
        $this->get('/badges/courses/rascunho')->assertNotFound();

        $this->get('/badge.php?jwks')->assertRedirect('/badges/keys');
        $this->get('/badge.php?issuer')->assertRedirect('/badges/issuer');
        $this->get("/badge.php?c=$code&format=jwt")->assertRedirect("/badges/$code/download");
        $this->get('/badge.php')->assertNotFound();
    }
}
