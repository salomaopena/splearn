<?php

namespace App\Http\Controllers;

use App\Courses\Course;
use App\Courses\CourseRepository;
use App\Courses\Enrolments;
use App\Courses\Progress;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the player saves (assets/js/player.js). POST api/progress with JSON: {"action": "...", "course": "<slug>", ...}
 *
 *   position      lesson, t, duration, watched
 *   complete      lesson, done                   → {done: [ids of the completed lessons]}
 *   note_add      lesson, t, text                → {note: {id, t, text}}
 *   note_delete   id
 *   prefs         volume, muted, rate, captions
 *
 * Answers {"ok": true, ...} or {"ok": false, "error": "..."}. Same contract as api/progress.php of the plain PHP version.
 */
class ProgressController extends Controller
{
    private const MAX_BYTES = 16384;

    private const MAX_WATCHED = 30;                       // the player saves every 10 s: a request cannot claim hours

    public function __construct(
        private readonly Progress $progress,
        private readonly CourseRepository $courses,
        private readonly Enrolments $enrolments,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->can('progress.own')) {
            self::fail(403, 'forbidden');
        }
        $in = strlen($request->getContent()) <= self::MAX_BYTES ? json_decode($request->getContent(), true) : null;
        if (! is_array($in)) {
            self::fail(400, 'invalid_json');
        }

        switch ($in['action'] ?? null) {
            case 'position':
                [$course, $lesson] = $this->lesson($request, $in);
                $this->progress->savePosition($user, $course, $lesson, self::number($in, 't', 86400), self::number($in, 'duration', 86400, true),
                    (int) self::number($in, 'watched', self::MAX_WATCHED, true));

                return response()->json(['ok' => true]);

            case 'complete':
                [$course, $lesson] = $this->lesson($request, $in);
                $this->progress->setDone($user, $course, $lesson, (bool) ($in['done'] ?? false));

                return response()->json(['ok' => true, 'done' => $this->enrolments->lessonsDone($user, $course)]);

            case 'note_add':
                [$course, $lesson] = $this->lesson($request, $in);
                $text = is_string($in['text'] ?? null) ? trim($in['text']) : '';
                if ($text === '' || mb_strlen($text) > 2000) {
                    self::fail(400, 'invalid_text');
                }

                return response()->json(['ok' => true, 'note' => $this->progress->addNote($user, $course, $lesson, (int) self::number($in, 't', 86400), $text)], 201);

            case 'note_delete':
                $id = filter_var($in['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: self::fail(400, 'invalid_id');
                if (! $this->progress->deleteNote($user, $id)) {
                    self::fail(404, 'note_not_found');
                }

                return response()->json(['ok' => true]);

            case 'prefs':
                $rate = self::number($in, 'rate', 4);
                if (! in_array($rate, Progress::RATES, true)) {
                    self::fail(400, 'invalid_rate');
                }
                $this->progress->savePreferences($user, round(self::number($in, 'volume', 1), 2), (bool) ($in['muted'] ?? false), $rate, (bool) ($in['captions'] ?? false));

                return response()->json(['ok' => true]);
        }

        self::fail(400, 'unknown_action');
    }

    /** @return array{Course, string} the lesson of the request, when the user may follow the course */
    private function lesson(Request $request, array $in): array
    {
        $course = is_string($in['course'] ?? null) ? $this->courses->visibleTo($request->user())[$in['course']] ?? null : null;
        if (! $course || ! is_string($in['lesson'] ?? null) || ! in_array($in['lesson'], $course->lessonIds(), true)) {
            self::fail(404, 'unknown_lesson');
        }
        if (! $this->enrolments->hasAccess($request->user(), $course)) {
            self::fail(403, 'not_enrolled');
        }

        return [$course, $in['lesson']];
    }

    /** A number of the request, kept between 0 and the limit. */
    private static function number(array $in, string $key, float $max, bool $optional = false): ?float
    {
        $value = $in[$key] ?? null;
        if ($value === null && $optional) {
            return null;
        }
        if (! is_int($value) && ! is_float($value)) {
            self::fail(400, ($value === null ? 'missing_' : 'invalid_').$key);
        }

        return max(0.0, min($max, (float) $value));
    }

    private static function fail(int $status, string $error): never
    {
        throw new HttpResponseException(response()->json(['ok' => false, 'error' => $error], $status));
    }
}
