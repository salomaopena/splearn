<?php

namespace App\Courses;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Where each student is in the lessons, their notes and player settings. Callers check that the lesson exists. */
class Progress
{
    public const RATES = [0.75, 1.0, 1.25, 1.5, 1.75, 2.0];

    /** Second where the student stopped. */
    public function position(User $user, Course $course, string $lesson): float
    {
        return (float) DB::table('lesson_progress')->where('user_id', $user->id)->where('course_slug', $course->slug)
            ->where('lesson_id', $lesson)->value('position_seconds');
    }

    /** Saves where the student is and adds the seconds watched since the last time. */
    public function savePosition(User $user, Course $course, string $lesson, float $position, ?float $duration, int $watched): void
    {
        DB::statement('INSERT INTO lesson_progress (user_id, course_slug, lesson_id, position_seconds, duration_seconds, watched_seconds)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE position_seconds = VALUES(position_seconds),
                duration_seconds = COALESCE(VALUES(duration_seconds), duration_seconds),
                watched_seconds = watched_seconds + VALUES(watched_seconds)',
            [$user->id, $course->slug, $lesson, $position, $duration, $watched]);
        $this->addActivity($user, $course, $watched, 0);
    }

    public function setDone(User $user, Course $course, string $lesson, bool $done): void
    {
        $changed = DB::affectingStatement('INSERT INTO lesson_progress (user_id, course_slug, lesson_id, completed_at)
            VALUES (?, ?, ?, IF(?, NOW(), NULL))
            ON DUPLICATE KEY UPDATE completed_at = IF(?, COALESCE(completed_at, NOW()), NULL)',
            [$user->id, $course->slug, $lesson, (int) $done, (int) $done]);
        if ($changed && $done) {                          // not when it was already completed
            $this->addActivity($user, $course, 0, 1);
        }
    }

    /** The day's activity, used by the reports. Opening a lesson or answering a quiz counts, even with 0 seconds. */
    public function addActivity(User $user, Course $course, int $seconds = 0, int $completed = 0): void
    {
        DB::statement('INSERT INTO activity_daily (user_id, course_slug, day, seconds, completed) VALUES (?, ?, CURDATE(), ?, ?)
            ON DUPLICATE KEY UPDATE seconds = seconds + VALUES(seconds), completed = completed + VALUES(completed)',
            [$user->id, $course->slug, $seconds, $completed]);
    }

    /** @return list<array{id: int, t: int, text: string}> */
    public function notes(User $user, Course $course, string $lesson): array
    {
        return DB::table('lesson_notes')->where('user_id', $user->id)->where('course_slug', $course->slug)->where('lesson_id', $lesson)
            ->orderBy('time_seconds')->orderBy('id')->get()
            ->map(fn ($n) => ['id' => (int) $n->id, 't' => (int) $n->time_seconds, 'text' => $n->body])->all();
    }

    /** @return array{id: int, t: int, text: string} */
    public function addNote(User $user, Course $course, string $lesson, int $time, string $text): array
    {
        $id = DB::table('lesson_notes')->insertGetId([
            'user_id' => $user->id, 'course_slug' => $course->slug, 'lesson_id' => $lesson, 'time_seconds' => $time, 'body' => $text,
        ]);

        return ['id' => $id, 't' => $time, 'text' => $text];
    }

    /** Only the user's own notes. False when there is none with this id. */
    public function deleteNote(User $user, int $id): bool
    {
        return DB::table('lesson_notes')->where('id', $id)->where('user_id', $user->id)->delete() > 0;
    }

    /** @return array{volume: float, muted: bool, rate: float, captions: bool} player settings, the same on every device */
    public function preferences(User $user): array
    {
        $row = DB::table('user_preferences')->where('user_id', $user->id)->first();

        return [
            'volume' => (float) ($row->volume ?? 1),
            'muted' => (bool) ($row->muted ?? false),
            'rate' => (float) ($row->playback_rate ?? 1),
            'captions' => (bool) ($row->captions ?? false),
        ];
    }

    public function savePreferences(User $user, float $volume, bool $muted, float $rate, bool $captions): void
    {
        $values = ['volume' => $volume, 'muted' => $muted, 'playback_rate' => $rate, 'captions' => $captions];
        DB::table('user_preferences')->upsert([['user_id' => $user->id] + $values], ['user_id'], array_keys($values));
    }
}
