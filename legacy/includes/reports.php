<?php
/**
 * Report queries for one course: real data from enrollments, lesson_progress, activity_daily and certificates.
 * Used by pages/reports.php. Only active enrollments count as students of the course.
 */

/** Monday of the week of a date (reports group by ISO weeks). */
function report_week_start(DateTimeImmutable $d): DateTimeImmutable
{
    return $d->modify('monday this week')->setTime(0, 0);
}

/** The last $weeks Mondays, oldest first, as Y-m-d. */
function report_weeks(int $weeks): array
{
    $monday = report_week_start(new DateTimeImmutable('today'));
    $out    = [];
    for ($i = $weeks - 1; $i >= 0; $i--) {
        $out[] = $monday->modify("-$i weeks")->format('Y-m-d');
    }
    return $out;
}

/**
 * Enrolled students with their progress in the course.
 * Each row: id, name, email, enrolled_at, done, started, seconds, last_at, cert (code or null), cert_revoked.
 */
function report_students(string $slug, array $lessonIds): array
{
    if (!db()) {
        return [];
    }
    $in   = $lessonIds ? implode(',', array_fill(0, count($lessonIds), '?')) : "''";
    $stmt = db()->prepare(
        "SELECT u.id, u.name, u.email, e.created_at AS enrolled_at,
                COALESCE(p.done, 0) AS done, COALESCE(p.started, 0) AS started, COALESCE(p.seconds, 0) AS seconds,
                GREATEST(COALESCE(p.last_at, '1970-01-01'), COALESCE(a.last_day, '1970-01-01')) AS last_at,
                c.code AS cert, c.revoked_at AS cert_revoked
           FROM enrollments e
           JOIN users u ON u.id = e.user_id
           LEFT JOIN (SELECT user_id, COUNT(completed_at) AS done, COUNT(*) AS started,
                             SUM(watched_seconds) AS seconds, MAX(updated_at) AS last_at
                        FROM lesson_progress WHERE course_slug = ? AND lesson_id IN ($in) GROUP BY user_id) p ON p.user_id = u.id
           LEFT JOIN (SELECT user_id, MAX(day) AS last_day FROM activity_daily WHERE course_slug = ? GROUP BY user_id) a ON a.user_id = u.id
           LEFT JOIN certificates c ON c.user_id = u.id AND c.course_slug = e.course_slug
          WHERE e.course_slug = ? AND e.status = 'active'
          ORDER BY u.name"
    );
    $stmt->execute([$slug, ...$lessonIds, $slug, $slug]);
    $rows  = $stmt->fetchAll();
    $total = count($lessonIds);
    foreach ($rows as &$r) {
        $r['progress'] = $total ? (int) round($r['done'] / $total * 100) : 0;
        $r['last_at']  = str_starts_with((string) $r['last_at'], '1970') ? null : $r['last_at'];
    }
    return $rows;
}

/**
 * Weekly activity of the course for the given Mondays:
 * ['active' => [...], 'minutes' => [...], 'completed' => [...], 'students' => [user_id => [minutes per week]]].
 */
function report_weekly(string $slug, array $weeks): array
{
    $out = ['active' => [], 'minutes' => [], 'completed' => [], 'students' => []];
    $pos = array_flip($weeks);
    $n   = count($weeks);
    foreach (['active', 'minutes', 'completed'] as $k) {
        $out[$k] = array_fill(0, $n, 0);
    }
    if (!db() || !$weeks) {
        return $out;
    }
    $stmt = db()->prepare(
        "SELECT a.user_id, DATE_SUB(a.day, INTERVAL WEEKDAY(a.day) DAY) AS week,
                SUM(a.seconds) AS seconds, SUM(a.completed) AS completed
           FROM activity_daily a
           JOIN enrollments e ON e.user_id = a.user_id AND e.course_slug = a.course_slug AND e.status = 'active'
          WHERE a.course_slug = ? AND a.day >= ?
          GROUP BY a.user_id, week"
    );
    $stmt->execute([$slug, $weeks[0]]);
    foreach ($stmt->fetchAll() as $r) {
        $i = $pos[$r['week']] ?? null;
        if ($i === null) {
            continue;
        }
        $minutes = (int) round($r['seconds'] / 60);
        $out['active'][$i]++;
        $out['minutes'][$i]   += $minutes;
        $out['completed'][$i] += (int) $r['completed'];
        $out['students'][$r['user_id']] ??= array_fill(0, $n, 0);
        $out['students'][$r['user_id']][$i] += $minutes + 10 * (int) $r['completed'];   // a completed lesson weighs 10 min
    }
    return $out;
}

/** Per lesson: how many enrolled students opened it and completed it ([lesson_id => ['started' => n, 'done' => n]]). */
function report_lessons(string $slug): array
{
    if (!db()) {
        return [];
    }
    $stmt = db()->prepare(
        "SELECT p.lesson_id, COUNT(*) AS started, COUNT(p.completed_at) AS done
           FROM lesson_progress p
           JOIN enrollments e ON e.user_id = p.user_id AND e.course_slug = p.course_slug AND e.status = 'active'
          WHERE p.course_slug = ?
          GROUP BY p.lesson_id"
    );
    $stmt->execute([$slug]);
    $out = [];
    foreach ($stmt->fetchAll() as $r) {
        $out[$r['lesson_id']] = ['started' => (int) $r['started'], 'done' => (int) $r['done']];
    }
    return $out;
}

/** Certificates of the course, newest first. */
function report_certificates(string $slug): array
{
    if (!db()) {
        return [];
    }
    $stmt = db()->prepare('SELECT * FROM certificates WHERE course_slug = ? ORDER BY issued_at DESC');
    $stmt->execute([$slug]);
    return $stmt->fetchAll();
}

/** Days since a date (null = never). */
function report_days_since(?string $date): ?int
{
    return $date ? (int) (new DateTimeImmutable('today'))->diff((new DateTimeImmutable($date))->setTime(0, 0))->days : null;
}
