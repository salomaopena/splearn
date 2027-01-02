<?php

namespace App\Courses;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who follows which course (table "enrollments"), and how far they are.
 * Leaving a course keeps the progress: enrolling again brings it back.
 */
class Enrolments
{
    /** @var array<int, array<string, string>> */
    private array $statuses = [];

    /** @var array<int, array<string, list<string>>> */
    private array $done = [];

    /** "active", "pending" or null. */
    public function status(User $user, Course $course): ?string
    {
        $this->statuses[$user->id] ??= DB::table('enrollments')->where('user_id', $user->id)->pluck('status', 'course_slug')->all();

        return $this->statuses[$user->id][$course->slug] ?? null;
    }

    /** May the user follow the course? Teachers and admins open every course without enrolling. */
    public function hasAccess(User $user, Course $course): bool
    {
        return $this->isStaff($user) || $this->status($user, $course) === 'active';
    }

    public function isStaff(User $user): bool
    {
        return $user->can('enrollments.manage') || $user->can('course.edit');
    }

    /** The user joins a course, or asks to. Returns the status now, or null when the course does not take enrolments. */
    public function join(User $user, Course $course): ?string
    {
        if ($now = $this->status($user, $course)) {
            return $now;
        }
        if ($course->enrollmentMode() === 'closed') {
            return null;
        }
        $active = $course->enrollmentMode() === 'open';
        DB::table('enrollments')->insertOrIgnore([
            'user_id' => $user->id,
            'course_slug' => $course->slug,
            'status' => $active ? 'active' : 'pending',
            'created_at' => now(),
            'approved_at' => $active ? now() : null,
        ]);
        unset($this->statuses[$user->id]);

        return $this->status($user, $course);
    }

    /** Leaves the course or cancels the request. Returns the status it had, or null. */
    public function leave(User $user, Course $course): ?string
    {
        $was = $this->status($user, $course);
        DB::table('enrollments')->where('user_id', $user->id)->where('course_slug', $course->slug)->delete();
        unset($this->statuses[$user->id]);

        return $was;
    }

    /** @return list<string> ids of the lessons of the course the user completed */
    public function lessonsDone(User $user, Course $course): array
    {
        $this->done[$user->id] ??= DB::table('lesson_progress')->where('user_id', $user->id)->whereNotNull('completed_at')
            ->get(['course_slug', 'lesson_id'])->groupBy('course_slug')->map(fn ($rows) => $rows->pluck('lesson_id')->all())->all();

        return array_values(array_intersect($course->lessonIds(), $this->done[$user->id][$course->slug] ?? []));
    }

    /** Percent of these lessons that are done. */
    public static function percent(array $lessonIds, array $done): int
    {
        return $lessonIds ? (int) round(count(array_intersect($lessonIds, $done)) / count($lessonIds) * 100) : 0;
    }
}
