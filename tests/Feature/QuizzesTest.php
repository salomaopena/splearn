<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QuizzesTest extends TestCase
{
    use RefreshDatabase;

    private const RIGHT = ['a' => '1', 'b' => ['2', '0'], 'c' => '0', 'd' => ' SEGREDO-luanda. '];

    private const URL = '/courses/aberto/quizzes/q1';

    private function student(): User
    {
        $user = $this->user();
        DB::table('enrollments')->insert(['user_id' => $user->id, 'course_slug' => 'aberto', 'status' => 'active']);
        $this->flushSession()->actingAs($user);

        return $user;
    }

    private function answer(array $answers, string $url = self::URL): string
    {
        return (string) $this->post($url, ['a' => $answers])->assertRedirect()->headers->get('Location');
    }

    public function test_answers_never_reach_the_form(): void
    {
        $this->student();
        $html = $this->get(self::URL)->assertOk()->assertSee('Escolhe &lt;b&gt;', false)->assertSee('name="a[b][]"', false)->getContent();
        $this->assertStringNotContainsString('segredo', $html);
        $this->assertStringNotContainsString('explica', $html);
        $this->assertStringNotContainsString('checked', $html);
        $this->get('/courses/aberto/quizzes')->assertOk()->assertSee('Prova um')->assertSee('Prova dois')->assertSee('Nota mínima para o certificado: 60%');
        $this->get('/courses/aberto/quizzes/nada')->assertNotFound();
    }

    public function test_every_type_of_question_is_graded(): void
    {
        $user = $this->student();
        $this->get($this->answer(self::RIGHT))->assertOk()->assertSee('Aprovado!')->assertSee('4 de 4')->assertSee('explica-a');
        $row = DB::table('quiz_attempts')->where('user_id', $user->id)->first();
        $this->assertSame(['100.0', 1, ['a' => 1, 'b' => [2, 0], 'c' => false, 'd' => 'SEGREDO-luanda.']], [(string) $row->score, $row->passed, json_decode($row->answers, true)]);
        $this->assertSame(1, DB::table('activity_daily')->where('user_id', $user->id)->count());
    }

    public function test_right_answers_stay_hidden_while_they_can_help(): void
    {
        $this->student();
        $wrong = ['a' => '0', 'b' => ['0'], 'c' => '0', 'd' => 'x'];
        $first = $this->answer($wrong);
        $this->get($first)->assertOk()->assertSee('1 de 4')->assertSee('restam 1 de 2')->assertDontSee('certa-a')->assertDontSee('segredo')->assertDontSee('explica');

        $second = $this->answer($wrong);
        $this->get($second)->assertSee('certa-a')->assertSee('segredo-Luanda')->assertSee('b0 · b2')->assertSee('explica-a');
        $this->get(self::URL)->assertRedirect($second);                          // no attempts left: the last result
        $this->followingRedirects()->post(self::URL, ['a' => self::RIGHT])->assertSee('Já não tens tentativas');
        $this->assertSame(2, DB::table('quiz_attempts')->count());
    }

    public function test_answers_made_up_on_purpose_count_as_empty(): void
    {
        $this->student();
        $this->answer(['a' => ['1'], 'b' => '0', 'c' => 'sim', 'd' => ['segredo-Luanda'], 'zz' => '1']);
        $this->post(self::URL, ['a' => 'x'])->assertRedirect();
        $this->assertSame([0.0, 0.0], DB::table('quiz_attempts')->pluck('score')->map(floatval(...))->all());
        $this->assertSame(['a' => null, 'b' => null, 'c' => null, 'd' => null], json_decode(DB::table('quiz_attempts')->value('answers'), true));
    }

    public function test_only_for_who_is_enrolled_and_only_their_own_results(): void
    {
        $this->student();
        $result = $this->answer(self::RIGHT);
        $this->student();
        $this->get($result)->assertNotFound();
        $this->flushSession()->actingAs($this->user());
        $this->get(self::URL)->assertRedirect('/courses/aberto');
        $this->post(self::URL, ['a' => self::RIGHT])->assertRedirect('/courses/aberto');
        $this->assertSame(1, DB::table('quiz_attempts')->count());
    }

    public function test_pending_quizzes_in_the_menu_course_page_and_search(): void
    {
        $this->student();
        $this->get('/courses/aberto')->assertSee('Próximas atividades')->assertSee('Prova um')->assertSee('Prova dois');
        $this->answer(self::RIGHT);
        $this->get('/courses/aberto')->assertDontSee('Prova um')->assertSee('Prova dois');
        $this->assertMatchesRegularExpression('#Avaliações</span><span class="counter">1</span>#', $this->get('/courses/aberto')->getContent());
        $this->get('/search?q=prova')->assertSee('courses/aberto/quizzes/q2"', false);
    }

    public function test_gradebook(): void
    {
        $ana = $this->student();
        $this->answer(self::RIGHT);
        $this->get('/courses/aberto/grades')->assertForbidden();
        $ana->forceFill(['name' => '=HYPERLINK("x")'])->save();
        $this->user();                                                           // not enrolled: not in the list

        $this->flushSession()->actingAs($this->user('teacher'));
        $this->get('/courses/aberto/grades')->assertOk()->assertSee($ana->email)->assertDontSee('p'.($ana->id + 1).'@')->assertSee('50%')->assertSee('1 de 1 aprovados');
        $csv = $this->get('/courses/aberto/grades?export=csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8')->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFAluno;E-mail;\"Prova um\";\"Prova dois\"", $csv);
        $this->assertStringContainsString("\"'=HYPERLINK(\"\"x\"\")\";$ana->email;100;;50", $csv);
    }
}
