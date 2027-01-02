<?php
/**
 * Dropout risk alerts, explainable: every alert says why, with figures the teacher can check.
 * Simple rules on data the platform already keeps (no model, nothing leaves the server):
 *
 *   never_started   enrolled for 7+ days and no lesson started            +3
 *   idle            no activity for 7+ days (+2) or 14+ days (+3)
 *   behind          course with dates: progress 25+ points below the expected one     +2
 *   quiz_failed     a quiz failed with no attempts left                               +2
 *   quiz_low        course grade below the certificate minimum (lessons done)         +1
 *
 * Level: 4+ high, 2–3 medium, 1 low. Students who finished the course are not at risk.
 * The rules and weights are the constants below, so a school can tune them.
 */
const RISK_IDLE_DAYS      = 7;
const RISK_IDLE_HIGH_DAYS = 14;
const RISK_BEHIND_POINTS  = 25;

/** Progress (0–100) a student should have today, from the course dates; null without dates. */
function risk_expected_progress(array $course, ?int $userId = null): ?int
{
    $dates = course_dates($course, $userId);           // a class group may have its own dates
    if (!$dates) {
        return null;
    }
    $start = strtotime($dates['starts']);
    $end   = strtotime($dates['ends']);
    if (!$start || !$end || $end <= $start) {
        return null;
    }
    return (int) round(max(0, min(1, (time() - $start) / ($end - $start))) * 100);
}

/**
 * Risk of each student (from report_students()). Returns the students at risk, highest first:
 * [... student fields, 'level' => high|medium|low, 'score' => n, 'reasons' => [[key, params], ...]].
 */
function risk_assess(array $course, array $students, array $gradebook = []): array
{
    $quizzes  = course_quizzes($course);
    $minGrade = quiz_certificate_grade($course);
    $out      = [];
    foreach ($students as $s) {
        if ($s['progress'] >= 100 && (!$minGrade || (quiz_course_grade($course, (int) $s['id'], $gradebook[$s['id']] ?? []) ?? 100) >= $minGrade)) {
            continue;
        }
        $score   = 0;
        $reasons = [];
        $since   = report_days_since($s['enrolled_at']);
        $idle    = report_days_since($s['last_at']);

        if ((int) $s['started'] === 0 && $since !== null && $since >= RISK_IDLE_DAYS) {
            $score += 3;
            $reasons[] = ['risk.r_never_started', ['n' => $since]];
        } elseif ($idle !== null && $idle >= RISK_IDLE_DAYS) {
            $score += $idle >= RISK_IDLE_HIGH_DAYS ? 3 : 2;
            $reasons[] = ['risk.r_idle', ['n' => $idle]];
        }
        $expected = risk_expected_progress($course, (int) $s['id']);
        if ($expected !== null && $expected - $s['progress'] >= RISK_BEHIND_POINTS) {
            $score += 2;
            $reasons[] = ['risk.r_behind', ['p' => $s['progress'], 'e' => $expected]];
        }
        foreach ($quizzes as $q) {
            $r = $gradebook[$s['id']][$q['id']] ?? null;
            if ($r && !$r['passed'] && quiz_attempts_left($q, $r) === 0) {
                $score += 2;
                $reasons[] = ['risk.r_quiz_failed', ['quiz' => tr($q['title']), 'score' => fmt_number($r['best'])]];
            }
        }
        if ($minGrade && $s['progress'] >= 100) {
            $grade = quiz_course_grade($course, (int) $s['id'], $gradebook[$s['id']] ?? []);
            $score += 1;
            $reasons[] = ['risk.r_grade', ['g' => fmt_number($grade), 'min' => fmt_number($minGrade)]];
        }
        if ($score > 0) {
            $out[] = $s + ['score' => $score, 'level' => $score >= 4 ? 'high' : ($score >= 2 ? 'medium' : 'low'), 'reasons' => $reasons];
        }
    }
    usort($out, fn($a, $b) => [$b['score'], (string) $a['last_at']] <=> [$a['score'], (string) $b['last_at']]);
    return $out;
}

/** Whether the student already got a reminder for this course today (one a day at most). */
function risk_reminded_today(int $userId, string $slug): bool
{
    try {
        $stmt = db()->prepare("SELECT 1 FROM notifications WHERE user_id = ? AND type = 'reminder' AND link LIKE ? AND created_at >= CURDATE() LIMIT 1");
        $stmt->execute([$userId, '%course=' . rawurlencode($slug)]);
        return (bool) $stmt->fetchColumn();
    } catch (PDOException) {
        return false;
    }
}
