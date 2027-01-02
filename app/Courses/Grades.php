<?php

namespace App\Courses;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Attempts at the quizzes (table "quiz_attempts") and the grades that come from them. The best attempt counts. */
class Grades
{
    /** @var array<string, array<string, array>> */
    private array $results = [];

    public function __construct(private readonly Progress $progress) {}

    /** @return array<string, array{best: float, passed: bool, count: int, last: int}> by quiz id */
    public function results(User $user, Course $course): array
    {
        return $this->results["$user->id/$course->slug"] ??= $this->summary($course, $user)[$user->id] ?? [];
    }

    /** @return array<int, array<string, array{best: float, passed: bool, count: int, last: int}>> by student and quiz */
    public function gradebook(Course $course): array
    {
        return $this->summary($course);
    }

    private function summary(Course $course, ?User $only = null): array
    {
        $book = [];
        $rows = DB::table('quiz_attempts')->where('course_slug', $course->slug)
            ->when($only, fn ($query) => $query->where('user_id', $only->id))
            ->groupBy('user_id', 'quiz_id')
            ->selectRaw('user_id, quiz_id, MAX(score) AS best, MAX(passed) AS passed, COUNT(*) AS n, MAX(id) AS last')->get();
        foreach ($rows as $r) {
            $book[$r->user_id][$r->quiz_id] = ['best' => (float) $r->best, 'passed' => (bool) $r->passed, 'count' => (int) $r->n, 'last' => (int) $r->last];
        }

        return $book;
    }

    /** Grades and saves the answers. Returns the id of the attempt, or null when there are no attempts left. */
    public function submit(User $user, Course $course, Quiz $quiz, array $posted): ?int
    {
        $graded = $quiz->grade($posted);
        $id = DB::transaction(function () use ($user, $course, $quiz, $graded) {
            // One at a time for each student: two tabs cannot both use the last attempt.
            DB::table('users')->where('id', $user->id)->lockForUpdate()->value('id');
            $count = DB::table('quiz_attempts')->where(['user_id' => $user->id, 'course_slug' => $course->slug, 'quiz_id' => $quiz->id])->count();

            return $quiz->attemptsLeft(['count' => $count]) === 0 ? null : DB::table('quiz_attempts')->insertGetId([
                'user_id' => $user->id, 'course_slug' => $course->slug, 'quiz_id' => $quiz->id,
                'answers' => json_encode($graded['answers'], JSON_UNESCAPED_UNICODE), 'correct' => json_encode($graded['correct']),
                'score' => $graded['score'], 'passed' => $graded['passed'],
            ]);
        });
        unset($this->results["$user->id/$course->slug"]);
        if ($id) {
            $this->progress->addActivity($user, $course);
        }

        return $id;
    }

    /** One of the user's own attempts, or null. */
    public function attempt(User $user, Course $course, Quiz $quiz, int $id): ?object
    {
        $row = DB::table('quiz_attempts')->where(['id' => $id, 'user_id' => $user->id, 'course_slug' => $course->slug, 'quiz_id' => $quiz->id])->first();
        if ($row) {
            $row->answers = json_decode($row->answers, true) ?: [];
            $row->correct = json_decode($row->correct, true) ?: [];
        }

        return $row;
    }

    /** @return list<Quiz> quizzes the user has not passed yet */
    public function pending(User $user, Course $course): array
    {
        $results = $this->results($user, $course);

        return array_values(array_filter($course->quizzes(), fn (Quiz $q) => empty($results[$q->id]['passed'])));
    }

    /** Course grade: the average of the best score in each quiz. One not taken counts 0. Null when the course has no quizzes. */
    public static function average(Course $course, array $results): ?float
    {
        $quizzes = $course->quizzes();

        return $quizzes ? round(array_sum(array_map(fn (Quiz $q) => $results[$q->id]['best'] ?? 0, $quizzes)) / count($quizzes), 1) : null;
    }
}
