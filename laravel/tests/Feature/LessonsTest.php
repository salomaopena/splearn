<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LessonsTest extends TestCase
{
    use RefreshDatabase;

    private function student(string $course = 'aberto'): User
    {
        $user = $this->user();
        DB::table('enrollments')->insert(['user_id' => $user->id, 'course_slug' => $course, 'status' => 'active']);
        $this->actingAs($user);

        return $user;
    }

    private function save(array $body): TestResponse
    {
        return $this->postJson('/api/progress', $body + ['course' => 'aberto', 'lesson' => 'L1']);
    }

    private function data(string $html): array
    {
        preg_match('#id="lessonData">(.*?)</script>#s', $html, $m);

        return json_decode($m[1], true);
    }

    public function test_opens_the_next_lesson_to_do(): void
    {
        $user = $this->student();
        $this->get('/courses/aberto/lessons')->assertRedirect('/courses/aberto/lessons/L1');
        DB::table('lesson_progress')->insert(['user_id' => $user->id, 'course_slug' => 'aberto', 'lesson_id' => 'L1', 'completed_at' => now()]);
        $this->get('/courses/aberto/lessons')->assertRedirect('/courses/aberto/lessons/L2');
        $this->get('/courses/aberto/lessons/nao-existe')->assertNotFound();
        $this->get('/courses/aberto/lessons/L2')->assertOk()->assertSee('Aula 2 de 4')->assertSee('lessons/L1"', false)->assertSee('lessons/L3"', false)
            ->assertSee('https://example.org/v.mp4')->assertSee('<h2 class="drawer-heading">Aberto PT</h2>', false);
    }

    public function test_only_who_is_enrolled_sees_lessons(): void
    {
        $this->actingAs($this->user())->get('/courses/aberto/lessons/L1')->assertRedirect('/courses/aberto');
        $this->get('/courses/rascunho/lessons')->assertNotFound();
        $this->save(['action' => 'complete', 'done' => true])->assertForbidden()->assertJson(['error' => 'not_enrolled']);
        $this->assertSame(0, DB::table('lesson_progress')->count());
        $this->flushSession()->actingAs($this->user('teacher'))->get('/courses/aberto/lessons/L1')->assertOk();
    }

    public function test_video_audio_and_text(): void
    {
        $this->student();
        $this->get('/courses/aberto/lessons/L1')->assertSee('<track kind="captions"', false)->assertSee('Olá &amp; bem-vindos', false)
            ->assertSee('data-t="3602.5"', false)->assertSee('Segunda frase')->assertSee('1:00:02');
        $this->get('/courses/aberto/lessons/L1?mode=audio')->assertRedirect('/courses/aberto/lessons/L1')->assertPlainCookie('sp_media', 'audio');
        $this->withUnencryptedCookie('sp_media', 'audio')->get('/courses/aberto/lessons/L1')->assertSee('media/l1.m4a"', false)->assertSee('type="audio/mp4"', false)->assertSee('data-size="42"', false);
        $this->get('/courses/aberto/lessons/L2')->assertSee('https://example.org/v.mp4')->assertDontSee('mode=audio');
        $this->withUnencryptedCookie('sp_media', 'text')->get('/courses/aberto/lessons/L1')->assertSee('transcript--read', false)->assertDontSee('<source', false);
        $this->get('/courses/aberto/lessons/L1?mode=outro')->assertOk();
    }

    public function test_youtube_is_not_asked_for_anything_and_cannot_be_saved(): void
    {
        $this->student();
        $html = $this->get('/courses/aberto/lessons/L3')->assertSee('data-youtube="aqz-KE-bpKQ"', false)->assertSee('js/youtube.js')
            ->assertDontSee('<iframe', false)->assertDontSee('btnOfflineModule')->getContent();
        $this->assertMatchesRegularExpression('/id="btnOffline"[^>]* hidden/', $html);
    }

    public function test_position_and_completion(): void
    {
        $user = $this->student();
        $this->save(['action' => 'position', 't' => 12.5, 'duration' => 65, 'watched' => 9999])->assertOk()->assertExactJson(['ok' => true]);
        $this->save(['action' => 'position', 't' => 20, 'watched' => 10])->assertOk();
        $row = DB::table('lesson_progress')->where('user_id', $user->id)->first();
        $this->assertEquals([20, 65, 40], [$row->position_seconds, $row->duration_seconds, $row->watched_seconds]);

        $this->save(['action' => 'complete', 'done' => true])->assertExactJson(['ok' => true, 'done' => ['L1']]);
        $this->save(['action' => 'complete', 'done' => true]);
        $day = DB::table('activity_daily')->first();
        $this->assertEquals([40, 1], [$day->seconds, $day->completed]);
        $this->assertSame(now()->toDateString(), $day->day);

        $saved = $this->data($this->get('/courses/aberto/lessons/L1')->getContent())['saved'];
        $this->assertSame(['L1'], $saved['done']);
        $this->assertEquals(20, $saved['position']);
        $this->save(['action' => 'complete', 'done' => false])->assertJson(['done' => []]);
    }

    public function test_notes_belong_to_one_person(): void
    {
        $this->student();
        $note = $this->save(['action' => 'note_add', 't' => 7, 'text' => ' </script><b>nota</b> '])->assertCreated()->json('note');
        $this->assertSame('</script><b>nota</b>', $note['text']);
        $html = $this->get('/courses/aberto/lessons/L1')->assertDontSee('<b>nota</b>', false)->getContent();
        $this->assertSame([$note], $this->data($html)['saved']['notes']);

        $this->flushSession();
        $this->student();
        $this->save(['action' => 'note_delete', 'id' => $note['id']])->assertNotFound();
        $this->assertSame(1, DB::table('lesson_notes')->count());
    }

    public function test_player_settings(): void
    {
        $this->student();
        foreach ([0.4, 0.55] as $volume) {
            $this->save(['action' => 'prefs', 'volume' => $volume, 'muted' => true, 'rate' => 1.25, 'captions' => true])->assertOk();
        }
        $this->assertSame(['volume' => 0.55, 'muted' => true, 'rate' => 1.25, 'captions' => true], $this->data($this->get('/courses/aberto/lessons/L1')->getContent())['saved']['prefs']);
    }

    public function test_refuses_what_makes_no_sense(): void
    {
        $this->save(['action' => 'complete'])->assertUnauthorized();
        $this->student();
        foreach ([
            [['action' => 'outra'], 400, 'unknown_action'],
            [['action' => ['position']], 400, 'unknown_action'],
            [['action' => 'position'], 400, 'missing_t'],
            [['action' => 'position', 't' => '12'], 400, 'invalid_t'],
            [['action' => 'complete', 'lesson' => 'nope'], 404, 'unknown_lesson'],
            [['action' => 'complete', 'lesson' => ['L1']], 404, 'unknown_lesson'],
            [['action' => 'complete', 'course' => 'rascunho'], 404, 'unknown_lesson'],
            [['action' => 'note_add', 't' => 1, 'text' => '  '], 400, 'invalid_text'],
            [['action' => 'note_add', 't' => 1, 'text' => str_repeat('a', 2001)], 400, 'invalid_text'],
            [['action' => 'note_add', 't' => 1, 'text' => str_repeat('a', 20000)], 400, 'invalid_json'],
            [['action' => 'note_delete', 'id' => 'x'], 400, 'invalid_id'],
            [['action' => 'prefs', 'volume' => 1, 'rate' => 3], 400, 'invalid_rate'],
        ] as [$body, $status, $error]) {
            $this->save($body)->assertStatus($status)->assertExactJson(['ok' => false, 'error' => $error]);
        }
        $this->get('/api/progress')->assertStatus(405);
    }

    public function test_disabled_account_cannot_save(): void
    {
        $user = $this->student();
        $user->forceFill(['status' => 'disabled'])->save();
        $this->save(['action' => 'complete', 'done' => true])->assertUnauthorized();
    }

    public function test_offline_files_and_data_saver(): void
    {
        $this->get('/sw.js')->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8');
        $this->get('/offline.html')->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $this->get('/manifest.webmanifest')->assertOk()->assertJson(['lang' => 'pt', 'display' => 'standalone', 'scope' => 'http://localhost/']);

        $user = $this->student();
        $this->get('/device')->assertOk()->assertSee('Aulas guardadas')->assertSee('<meta name="user" content="'.$user->id.'">', false)->assertSee('fonts.googleapis.com');
        $this->withUnencryptedCookie('sp_save_data', '1')->get('/courses/aberto/lessons/L1')->assertSee(' data-save-data', false)
            ->assertSee('preload="none"', false)->assertDontSee('fonts.googleapis.com');
    }

    public function test_search(): void
    {
        $user = $this->student();
        $this->get('/search?q=a')->assertSee('pelo menos 2 letras');
        $this->get('/search?q=PROGRAMACAO')->assertSee('Aberto PT')->assertSee('1 resultado(s)');
        $this->get('/search?q=tres')->assertSee('lessons/L3"', false);
        $this->get('/search?q='.urlencode('dois'))->assertSee('<mark>Dois</mark>', false);
        $this->get('/search?q='.urlencode('<script>x'))->assertSee('value="&lt;script&gt;x"', false)->assertDontSee('<script>x', false);
        $this->get('/search?q[]=x')->assertOk();
        $this->get('/search?q=Rascunho')->assertSee('Nada encontrado');

        DB::table('lesson_notes')->insert([
            ['user_id' => $user->id, 'course_slug' => 'aberto', 'lesson_id' => 'L1', 'time_seconds' => 65, 'body' => 'rever <b>ciclos</b> 100%'],
            ['user_id' => $this->user()->id, 'course_slug' => 'aberto', 'lesson_id' => 'L1', 'time_seconds' => 1, 'body' => 'ciclos de outra pessoa'],
        ]);
        $this->get('/search?q=CICLOS')->assertSee('Um · 1:05')->assertSee('&lt;b&gt;<mark>ciclos</mark>', false)->assertDontSee('outra pessoa');
        $this->get('/search?q=10%25')->assertSee('Nada encontrado');
    }
}
