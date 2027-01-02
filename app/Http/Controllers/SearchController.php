<?php

namespace App\Http\Controllers;

use App\Courses\CourseRepository;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Courses, modules, lessons, quizzes and the user's own notes. Capitals and accents do not count. */
class SearchController extends Controller
{
    private const MIN = 2;

    private const MAX_RESULTS = 200;

    public function __construct(private readonly CourseRepository $courses) {}

    public function __invoke(Request $request): View
    {
        $query = trim(mb_substr(self::text($request, 'q'), 0, 100));
        $wanted = normalize_text($query);
        $ready = mb_strlen($wanted) >= self::MIN;
        $results = $ready ? array_slice([...$this->inCourses($request->user(), $wanted), ...$this->inNotes($request->user(), $query)], 0, self::MAX_RESULTS) : [];

        return view('search', ['query' => $query, 'ready' => $ready, 'total' => count($results), 'groups' => collect($results)->groupBy('group')]);
    }

    /** @return list<array{group: string, icon: string, title: string, text: string, url: string}> */
    private function inCourses(User $user, string $wanted): array
    {
        $found = [[], [], []];
        $hit = fn (?string ...$texts) => (bool) array_filter($texts, fn ($t) => str_contains(normalize_text((string) $t), $wanted));
        foreach ($this->courses->visibleTo($user) as $course) {
            if ($hit($course->title(), $course->lead(), implode(' ', $course->tags()), $course->instructor())) {
                $found[0][] = ['group' => 'search.g_courses', 'icon' => 'bi-mortarboard', 'title' => $course->title(), 'text' => (string) $course->lead(), 'url' => route('courses.show', $course->slug)];
            }
            $module = 0;
            foreach ($course->lessons() as $lesson) {
                $url = route('lessons.show', [$course->slug, $lesson->id]);
                if ($lesson->module !== $module) {
                    $module = $lesson->module;
                    if ($hit($lesson->moduleTitle())) {
                        $found[1][] = ['group' => 'search.g_lessons', 'icon' => 'bi-collection', 'title' => $lesson->moduleTitle(), 'text' => __('lesson.module_n', ['n' => $module]).' · '.$course->title(), 'url' => $url];
                    }
                }
                if ($hit($lesson->title())) {
                    $found[1][] = ['group' => 'search.g_lessons', 'icon' => 'bi-play-btn', 'title' => $lesson->title(), 'text' => $lesson->moduleTitle().' · '.$course->title(), 'url' => $url];
                }
            }
            foreach ($course->quizzes() as $quiz) {
                if ($hit($quiz->title())) {
                    $found[2][] = ['group' => 'search.g_quizzes', 'icon' => 'bi-patch-question', 'title' => $quiz->title(), 'text' => $quiz->moduleTitle().' · '.$course->title(), 'url' => route('quizzes.show', [$course->slug, $quiz->id])];
                }
            }
        }

        return array_merge(...$found);
    }

    /** The database already ignores capitals and accents. */
    private function inNotes(User $user, string $query): array
    {
        $courses = $this->courses->visibleTo($user);
        $results = [];
        $notes = DB::table('lesson_notes')->where('user_id', $user->id)->whereLike('body', '%'.addcslashes($query, '%_\\').'%')
            ->orderByDesc('created_at')->limit(30)->get();
        foreach ($notes as $note) {
            $course = $courses[$note->course_slug] ?? null;
            if ($lesson = $course?->lessons()[$note->lesson_id] ?? null) {
                $results[] = ['group' => 'search.g_notes', 'icon' => 'bi-journal-text', 'title' => $lesson->title().' · '.fmt_clock($note->time_seconds), 'text' => Str::limit($note->body, 160, '…'), 'url' => route('lessons.show', [$course->slug, $lesson->id])];
            }
        }

        return $results;
    }

    /** The first match between <mark> tags, as safe HTML. */
    public static function mark(string $text, string $query): string
    {
        $at = $query === '' ? false : mb_stripos($text, $query);
        if ($at === false) {
            return e($text);
        }
        $length = mb_strlen($query);

        return e(mb_substr($text, 0, $at)).'<mark>'.e(mb_substr($text, $at, $length)).'</mark>'.e(mb_substr($text, $at + $length));
    }
}
