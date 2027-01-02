<?php

namespace Tests\Feature;

use App\Http\Controllers\ReportController;
use App\Mail\NotificationMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/courses/aberto/reports';

    /** @param list<string> $done */
    private function student(string $name, int $enrolledDays, array $done = [], ?int $lastDays = null, array $open = []): User
    {
        $user = $this->user('student', ['name' => $name]);
        DB::table('enrollments')->insert(['user_id' => $user->id, 'course_slug' => 'aberto', 'status' => 'active', 'created_at' => now()->subDays($enrolledDays)]);
        foreach ([...$done, ...$open] as $lesson) {
            DB::table('lesson_progress')->insert(['user_id' => $user->id, 'course_slug' => 'aberto', 'lesson_id' => $lesson, 'watched_seconds' => 600,
                'completed_at' => in_array($lesson, $done, true) ? now()->subDays($lastDays) : null, 'updated_at' => now()->subDays($lastDays)]);
        }
        if ($lastDays !== null) {
            DB::table('activity_daily')->insert(['user_id' => $user->id, 'course_slug' => 'aberto', 'day' => today()->subDays($lastDays), 'seconds' => 600, 'completed' => count($done)]);
        }

        return $user;
    }

    public function test_only_for_who_may_see_reports(): void
    {
        $this->get(self::URL)->assertRedirect('/login');
        $this->actingAs($this->student('Ana', 1))->get(self::URL)->assertForbidden();
        $this->post(self::URL.'/reminders/1')->assertForbidden();
        $this->get('/courses/aberto')->assertDontSee('/reports');
    }

    public function test_every_section_opens_with_and_without_students(): void
    {
        $this->actingAs($this->user('teacher'));
        foreach (ReportController::SECTIONS as $section) {
            $this->get(self::URL."/$section")->assertOk();
        }
        $this->get(self::URL)->assertSee('Ainda não há alunos inscritos');
        $this->student('Ana', 3, ['L1'], 0);
        foreach (ReportController::SECTIONS as $section) {
            $this->get(self::URL."/$section?period=1m&sort=last")->assertOk()->assertSee('class="is-active" aria-current="page"', false);
        }
        $this->get(self::URL.'/nada')->assertNotFound();
        $this->get(self::URL.'?period[]=x&sort[]=y')->assertOk();
    }

    public function test_figures(): void
    {
        $this->student('Zé', 40, ['L1', 'L2', 'L3', 'L4'], 1);
        $this->student('Álvaro', 40, ['L1'], 20, ['L2']);
        $gone = $this->student('Saiu', 40, ['L1'], 1);
        DB::table('enrollments')->where('user_id', $gone->id)->delete();
        $this->actingAs($this->user('teacher'));

        $html = $this->get(self::URL)->assertSee('63%')->assertSee('1 de 2 aluno(s) abriram e não concluíram')->assertDontSee('Saiu')->getContent();
        $this->assertSame(1, preg_match('#id="reportData">(.*?)</script>#s', $html, $m));
        $data = json_decode($m[1], true);
        $this->assertCount(20, $data['labels']);
        $this->assertSame(5, array_sum($data['charts']['activity'][1]['values']));
        $this->assertSame(20, array_sum($data['charts']['minutes'][0]['values']));

        $this->get(self::URL.'/progress?sort=name')->assertSeeInOrder(['Álvaro', 'Zé']);
        $this->get(self::URL.'/progress')->assertSeeInOrder(['Zé', 'Álvaro']);
        $this->get(self::URL.'/lessons')->assertSee('2/2 · 100%')->assertSee('1/2 · 50%');
        $csv = $this->get(self::URL.'/progress?export=csv')->assertOk()->getContent();
        $this->assertStringContainsString('1/4;25%;20;'.today()->subDays(20)->toDateString(), $csv);
    }

    public function test_risk_has_reasons_and_one_reminder_a_day(): void
    {
        Mail::fake();
        $never = $this->student('Nunca', 10);
        $this->student('Recente', 2);
        $this->student('Parado', 40, ['L1'], 9);
        $failed = $this->student('Chumbado', 40, ['L1', 'L2', 'L3', 'L4'], 20);
        foreach ([1, 2] as $try) {
            DB::table('quiz_attempts')->insert(['user_id' => $failed->id, 'course_slug' => 'aberto', 'quiz_id' => 'q1', 'answers' => '{}', 'correct' => '{}', 'score' => 20, 'passed' => 0]);
        }
        $this->actingAs($this->user('teacher'));
        $this->get(self::URL.'/risk')->assertSeeInOrder(['Chumbado', 'Risco alto', 'Não abre o curso há 20 dias', 'Não passou em «Prova um»', 'nota do curso (10%)',
            'Nunca', 'Risco médio', 'Inscreveu-se há 10 dias', 'Parado', 'há 9 dias'])->assertDontSee('Recente');

        $this->post(self::URL."/reminders/$never->id")->assertRedirect(self::URL.'/risk');
        $this->followingRedirects()->post(self::URL."/reminders/$never->id")->assertSee('já recebeu um lembrete hoje');
        $this->assertSame(1, DB::table('notifications')->where('user_id', $never->id)->count());
        Mail::assertSentCount(1);
        Mail::assertSent(NotificationMail::class, $never->email);
        $this->post(self::URL.'/reminders/'.$this->user()->id)->assertNotFound();      // not a student of this course
    }
}
