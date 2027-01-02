<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CoursesTest extends TestCase
{
    use RefreshDatabase;

    private function enrolled(User $user, string $course): ?string
    {
        return DB::table('enrollments')->where('user_id', $user->id)->where('course_slug', $course)->value('status');
    }

    public function test_catalogue_shows_what_each_role_may_see(): void
    {
        $this->actingAs($this->user())->get('/courses')->assertOk()->assertSee('Aberto PT')->assertSee('Inscrever-me')->assertSee('Pedir inscrição')
            ->assertDontSee('Rascunho PT')->assertDontSee('partido');
        $this->get('/courses/rascunho')->assertNotFound();
        $this->get('/courses/partido')->assertNotFound();
        $this->get('/courses/nao-existe')->assertNotFound();
        $this->flushSession()->actingAs($this->user('teacher'))->get('/courses')->assertSee('Rascunho PT')->assertDontSee('Inscrever-me');
        $this->get('/courses/rascunho')->assertOk();
    }

    public function test_enrol_and_leave_keeping_the_progress(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get('/courses/aberto')->assertSee('Inscreve-te')->assertDontSee('O teu progresso')->assertDontSee('lessons/L1');
        $this->post('/courses/aberto/enrollment')->assertRedirect('/courses/aberto');
        $this->assertSame('active', $this->enrolled($user, 'aberto'));
        DB::table('lesson_progress')->insert(['user_id' => $user->id, 'course_slug' => 'aberto', 'lesson_id' => 'L1', 'completed_at' => now()]);
        DB::table('lesson_progress')->insert(['user_id' => $user->id, 'course_slug' => 'aberto', 'lesson_id' => 'retirada', 'completed_at' => now()]);
        $this->get('/courses/aberto')->assertSee('25%')->assertSee('1/4 aulas')->assertSee('50%')->assertSee('/courses/aberto/lessons/L2"', false);
        $this->get('/courses')->assertSee('25% concluído');
        $this->delete('/courses/aberto/enrollment')->assertRedirect('/courses');
        $this->assertNull($this->enrolled($user, 'aberto'));
        $this->assertSame(2, DB::table('lesson_progress')->count());
    }

    public function test_courses_with_approval_or_closed(): void
    {
        $user = $this->user();
        $this->actingAs($user)->post('/courses/pedido/enrollment');
        $this->assertSame('pending', $this->enrolled($user, 'pedido'));
        $this->post('/courses/pedido/enrollment');
        $this->assertSame('pending', $this->enrolled($user, 'pedido'));
        $this->get('/courses/pedido')->assertSee('Cancelar pedido')->assertDontSee('O teu progresso');
        $this->delete('/courses/pedido/enrollment')->assertSessionHas('flash.message', __('enroll.request_cancelled'));
        $this->post('/courses/fechado/enrollment')->assertSessionHas('flash.type', 'danger');
        $this->assertNull($this->enrolled($user, 'fechado'));
        $this->post('/courses/rascunho/enrollment')->assertNotFound();
    }

    public function test_menu_keeps_the_course_opened_last(): void
    {
        $this->actingAs($this->user('teacher'))->get('/courses/pedido')->assertSee('is-active', false);
        $this->get('/courses')->assertSee('<h2 class="drawer-heading">Pedido PT</h2>', false)->assertSee('Catálogo de cursos');
    }

    public function test_course_files_and_styles(): void
    {
        $this->get('/course-files/aberto/media/l1.vtt')->assertOk()->assertHeader('Content-Type', 'text/vtt; charset=utf-8');
        $this->get('/course-files/aberto/course.json')->assertNotFound();
        $this->get('/course-files/aberto/../aberto/course.json')->assertNotFound();
        $this->get('/course-files/aberto/../../TestCase.php')->assertNotFound();
        $this->get('/course-files/aberto/media')->assertNotFound();
        $this->get('/themes/savana/theme.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
        $this->get('/themes/..%2fconfig/app.php')->assertNotFound();
        $this->get('/themes/sp-cyber/theme.json')->assertNotFound();
    }
}
