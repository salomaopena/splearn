<?php

namespace App\Courses;

use App\Models\Certificate;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** The figures of one course. Only active enrolments count as students. */
class Reports
{
    /** In the charts of each student, a completed lesson weighs as much as these minutes of video. */
    private const LESSON_MINUTES = 10;

    /**
     * Each student with enrolled_at, done, started, seconds, last_at (null = never), progress (%) and certificate (code or null).
     *
     * @return Collection<int, User>
     */
    public function students(Course $course): Collection
    {
        $lessons = $course->lessonIds();
        $progress = DB::table('lesson_progress')->where('course_slug', $course->slug)->whereIn('lesson_id', $lessons)->groupBy('user_id')
            ->selectRaw('user_id, COUNT(completed_at) AS done, COUNT(*) AS started, SUM(watched_seconds) AS seconds, MAX(updated_at) AS last_at');
        $activity = DB::table('activity_daily')->where('course_slug', $course->slug)->groupBy('user_id')->selectRaw('user_id, MAX(day) AS last_day');

        return User::query()
            ->join('enrollments AS e', 'e.user_id', '=', 'users.id')
            ->leftJoinSub($progress, 'p', 'p.user_id', '=', 'users.id')
            ->leftJoinSub($activity, 'a', 'a.user_id', '=', 'users.id')
            ->leftJoin('certificates AS c', fn ($join) => $join->on('c.user_id', '=', 'users.id')->on('c.course_slug', '=', 'e.course_slug')->whereNull('c.revoked_at'))
            ->where('e.course_slug', $course->slug)->where('e.status', 'active')
            ->select('users.id', 'users.name', 'users.email', 'users.status', 'e.created_at AS enrolled_at', 'p.done', 'p.started', 'p.seconds', 'p.last_at', 'a.last_day', 'c.code AS certificate')
            ->get()
            ->each(function (User $s) use ($lessons) {
                $s->setAttribute('done', (int) $s->getAttribute('done'));
                $s->setAttribute('started', (int) $s->getAttribute('started'));
                $s->setAttribute('seconds', (int) $s->getAttribute('seconds'));
                $s->setAttribute('last_at', max($s->getAttribute('last_at'), $s->getAttribute('last_day')));
                $s->setAttribute('progress', (int) round($s->getAttribute('done') / count($lessons) * 100));
            })
            ->sortBy(fn (User $s) => normalize_text($s->name))->values();
    }

    /** @return list<string> the last Mondays, oldest first, as Y-m-d */
    public static function weeks(int $number): array
    {
        $monday = now()->startOfWeek(CarbonInterface::MONDAY);

        return array_map(fn (int $ago) => $monday->copy()->subWeeks($ago)->toDateString(), range($number - 1, 0));
    }

    /**
     * Activity in each of these weeks.
     *
     * @param  list<string>  $weeks  Mondays
     * @return array{active: list<int>, minutes: list<int>, completed: list<int>, students: array<int, list<int>>}
     */
    public function weekly(Course $course, array $weeks): array
    {
        $none = array_fill(0, count($weeks), 0);
        $out = ['active' => $none, 'minutes' => $none, 'completed' => $none, 'students' => []];
        $position = array_flip($weeks);
        $rows = $this->ofStudents('activity_daily', $course)->where('t.day', '>=', $weeks[0])->groupBy('t.user_id', 'week')
            ->selectRaw('t.user_id, DATE_SUB(t.day, INTERVAL WEEKDAY(t.day) DAY) AS week, SUM(t.seconds) AS seconds, SUM(t.completed) AS completed')->get();
        foreach ($rows as $r) {
            if (! isset($position[$r->week])) {
                continue;
            }
            $i = $position[$r->week];
            $minutes = (int) round($r->seconds / 60);
            $out['active'][$i]++;
            $out['minutes'][$i] += $minutes;
            $out['completed'][$i] += (int) $r->completed;
            $out['students'][$r->user_id] ??= $none;
            $out['students'][$r->user_id][$i] = $minutes + self::LESSON_MINUTES * (int) $r->completed;
        }

        return $out;
    }

    /**
     * How many students opened and completed each lesson. "stuck": opened and did not complete.
     *
     * @return array<string, array{started: int, done: int, stuck: int}> every lesson of the course, by id
     */
    public function lessons(Course $course): array
    {
        $found = $this->ofStudents('lesson_progress', $course)->groupBy('t.lesson_id')
            ->selectRaw('t.lesson_id, COUNT(*) AS started, COUNT(t.completed_at) AS done')->get()->keyBy('lesson_id');
        $out = [];
        foreach ($course->lessonIds() as $id) {
            $started = (int) ($found[$id]->started ?? 0);
            $done = (int) ($found[$id]->done ?? 0);
            $out[$id] = ['started' => $started, 'done' => $done, 'stuck' => $started - $done];
        }

        return $out;
    }

    /** @return Collection<int, Certificate> newest first, the revoked ones too */
    public function certificates(Course $course): Collection
    {
        return Certificate::with('user')->where('course_slug', $course->slug)->orderByDesc('issued_at')->get();
    }

    /** Rows of a table that belong to who is enrolled now. */
    private function ofStudents(string $table, Course $course): Builder
    {
        return DB::table("$table AS t")
            ->join('enrollments AS e', fn ($join) => $join->on('e.user_id', '=', 't.user_id')->on('e.course_slug', '=', 't.course_slug')->where('e.status', 'active'))
            ->where('t.course_slug', $course->slug);
    }
}
