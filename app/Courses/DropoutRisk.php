<?php

namespace App\Courses;

use App\Models\User;

/**
 * Students who may give up, each with the reasons, in figures the teacher can check. Simple rules on data the platform already
 * has; nothing leaves the server:
 *
 *   enrolled for 7+ days and no lesson opened                     +3
 *   no activity for 7+ days (+2) or 14+ days (+3)
 *   course with dates: 25+ points below the progress expected     +2
 *   a quiz not passed and no attempts left                        +2
 *   lessons done, grade below the minimum for the certificate     +1
 *
 * 4 or more: high; 2 or 3: medium; 1: low. Who finished the course is not at risk.
 */
class DropoutRisk
{
    private const IDLE_DAYS = 7;

    private const LONG_IDLE_DAYS = 14;

    private const BEHIND_POINTS = 25;

    /**
     * @param  iterable<User>  $students  from Reports::students()
     * @param  array<int, array>  $gradebook  from Grades::gradebook()
     * @return list<array{student: User, score: int, level: string, reasons: list<string>}> highest risk first
     */
    public static function assess(Course $course, iterable $students, array $gradebook): array
    {
        $minimum = $course->certificateGrade();
        $expected = self::expectedProgress($course);
        $out = [];
        foreach ($students as $s) {
            $results = $gradebook[$s->id] ?? [];
            $progress = $s->getAttribute('progress');
            $lowGrade = $minimum !== null && Grades::average($course, $results) < $minimum;
            if ($progress >= 100 && ! $lowGrade) {
                continue;
            }
            $score = 0;
            $reasons = [];
            $add = function (int $points, string $key, array $params) use (&$score, &$reasons) {
                $score += $points;
                $reasons[] = __("risk.$key", $params);
            };

            $enrolled = self::daysSince($s->getAttribute('enrolled_at'));
            $idle = self::daysSince($s->getAttribute('last_at'));
            if ($s->getAttribute('started') === 0 && $enrolled >= self::IDLE_DAYS) {
                $add(3, 'r_never_started', ['n' => $enrolled]);
            } elseif ($idle !== null && $idle >= self::IDLE_DAYS) {
                $add($idle >= self::LONG_IDLE_DAYS ? 3 : 2, 'r_idle', ['n' => $idle]);
            }
            if ($expected !== null && $expected - $progress >= self::BEHIND_POINTS) {
                $add(2, 'r_behind', ['p' => $progress, 'e' => $expected]);
            }
            foreach ($course->quizzes() as $quiz) {
                $r = $results[$quiz->id] ?? null;
                if ($r && ! $r['passed'] && $quiz->attemptsLeft($r) === 0) {
                    $add(2, 'r_quiz_failed', ['quiz' => $quiz->title(), 'score' => fmt_number($r['best'])]);
                }
            }
            if ($progress >= 100) {
                $add(1, 'r_grade', ['g' => fmt_number(Grades::average($course, $results)), 'min' => fmt_number($minimum)]);
            }
            if ($score) {
                $out[] = ['student' => $s, 'score' => $score, 'level' => $score >= 4 ? 'high' : ($score >= 2 ? 'medium' : 'low'), 'reasons' => $reasons];
            }
        }
        usort($out, fn ($a, $b) => [$b['score'], (string) $a['student']->getAttribute('last_at')] <=> [$a['score'], (string) $b['student']->getAttribute('last_at')]);

        return $out;
    }

    /** Percentage a student should have today by the dates of the course; null without dates. */
    private static function expectedProgress(Course $course): ?int
    {
        [$start, $end] = [$course->starts()?->getTimestamp(), $course->ends()?->getTimestamp()];

        return $start && $end && $end > $start ? (int) round(max(0, min(1, (now()->getTimestamp() - $start) / ($end - $start))) * 100) : null;
    }

    public static function daysSince(?string $date): ?int
    {
        return $date ? (int) (new \DateTimeImmutable($date))->setTime(0, 0)->diff(new \DateTimeImmutable('today'))->days : null;
    }
}
