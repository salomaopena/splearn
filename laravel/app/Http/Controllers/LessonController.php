<?php

namespace App\Http\Controllers;

use App\Courses\Course;
use App\Courses\Enrolments;
use App\Courses\Lesson;
use App\Courses\LessonMedia;
use App\Courses\Progress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The lesson: player, notes, transcript, and the list of lessons of the course. Without a lesson it opens the next one to do. */
class LessonController extends Controller
{
    public function __construct(private readonly Enrolments $enrolments, private readonly Progress $progress) {}

    public function show(Request $request, Course $course, ?string $lesson = null): View|RedirectResponse
    {
        $user = $request->user();
        $request->session()->put('course', $course->slug);
        if (! $this->enrolments->hasAccess($user, $course)) {
            return to_route('courses.show', $course->slug);      // it has the button to enrol
        }

        $done = $this->enrolments->lessonsDone($user, $course);
        if ($lesson === null) {
            return to_route('lessons.show', [$course->slug, $course->nextLesson($done)]);
        }
        $lessons = $course->lessons();
        $current = $lessons[$lesson] ?? abort(404);

        // Video, sound or text: chosen once, remembered on this device.
        if (in_array($mode = $request->query('mode'), LessonMedia::MODES, true)) {
            return to_route('lessons.show', [$course->slug, $lesson])->withCookie(preference_cookie('sp_media', $mode));
        }
        $mode = (string) $request->cookies->get('sp_media');
        $media = new LessonMedia($course, $current, $mode);

        $ordered = array_values($lessons);
        $next = $ordered[$current->position] ?? null;
        $position = $this->progress->position($user, $course, $lesson);

        return view('lessons.show', [
            'course' => $course,
            'lesson' => $current,
            'lessons' => $ordered,
            'previous' => $ordered[$current->position - 2] ?? null,
            'next' => $next,
            'media' => $media,
            'position' => $position,
            'transcript' => $media->transcript(),
            'module' => $this->offlineModule($course, $current, $ordered, $mode),
            'script' => [
                'id' => $current->id,
                'course' => $course->slug,
                'api' => route('progress'),
                'csrf' => csrf_token(),
                'saved' => [
                    'done' => $done,
                    'position' => $position,
                    'notes' => $this->progress->notes($user, $course, $lesson),
                    'prefs' => $this->progress->preferences($user),
                ],
                'total' => count($ordered),
                'next' => $next ? ['url' => route('lessons.show', [$course->slug, $next->id]), 'title' => $next->title()] : null,
                'i18n' => self::scriptTexts(),
            ],
        ]);
    }

    /**
     * What "save the whole module" keeps on the device. A file used by several lessons is downloaded, and counted, once.
     *
     * @param  list<Lesson>  $lessons
     * @return array{lessons: list<array<string, mixed>>, bytes: int}
     */
    private function offlineModule(Course $course, Lesson $current, array $lessons, string $mode): array
    {
        $module = [];
        $files = [];
        foreach ($lessons as $lesson) {
            $media = new LessonMedia($course, $lesson, $mode);
            if ($lesson->module !== $current->module || ! $media->canSave()) {
                continue;
            }
            $module[] = [
                'id' => $lesson->id,
                'url' => route('lessons.show', [$course->slug, $lesson->id]),
                'title' => $lesson->title(),
                'urls' => $media->files(),
                'bytes' => $media->bytes(),
            ];
            $files[(string) $media->url()] = (int) $media->bytes();
        }

        return ['lessons' => $module, 'bytes' => (int) array_sum($files)];
    }

    /** @return array<string, string> texts of assets/js/player.js */
    private static function scriptTexts(): array
    {
        return array_map(__(...), [
            'play' => 'player.play', 'pause' => 'player.pause', 'mute' => 'player.mute', 'unmute' => 'player.unmute',
            'fullscreen' => 'player.fullscreen', 'exitFullscreen' => 'player.exit_fullscreen', 'normal' => 'player.normal',
            'resumed' => 'lesson.resumed', 'nextIn' => 'lesson.next_in', 'completed' => 'lesson.completed_toast',
            'done' => 'lesson.done', 'markDone' => 'lesson.mark_done', 'progress' => 'lesson.progress',
            'notesDelete' => 'lesson.notes_delete', 'notesGoto' => 'lesson.notes_goto',
            'saveFailed' => 'lesson.save_failed', 'queued' => 'offline.queued',
            'offlineSave' => 'offline.save', 'offlineRemove' => 'offline.remove', 'offlineSaved' => 'offline.saved',
            'offlineSaving' => 'offline.saving', 'offlineDone' => 'offline.done', 'offlineFailed' => 'offline.failed',
            'offlineSize' => 'offline.size', 'offlineConfirm' => 'offline.confirm',
            'moduleSave' => 'offline.module_save', 'moduleRemove' => 'offline.module_remove', 'moduleSaving' => 'offline.module_saving',
            'moduleSome' => 'offline.module_some', 'moduleDone' => 'offline.module_done', 'moduleFailed' => 'offline.module_failed',
        ]);
    }
}
