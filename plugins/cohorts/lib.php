<?php
/**
 * Class groups and calendar: data, schedule and iCal (RFC 5545).
 */
declare(strict_types=1);

/** The group of a student in a course, or null. */
function cohort_of(int $userId, string $course): ?array
{
    static $cache = [];
    $k = "$userId|$course";
    if (!array_key_exists($k, $cache)) {
        try {
            $stmt = db()->prepare('SELECT g.*, u.name AS mentor_name, u.email AS mentor_email FROM cohorts_members m
                                     JOIN cohorts_groups g ON g.id = m.group_id LEFT JOIN users u ON u.id = g.mentor_id
                                    WHERE m.user_id = ? AND m.course_slug = ?');
            $stmt->execute([$userId, $course]);
            $cache[$k] = $stmt->fetch() ?: null;
        } catch (PDOException) {
            $cache[$k] = null;
        }
    }
    return $cache[$k];
}

/** Groups of a course with their members. */
function cohorts_list(string $course): array
{
    $stmt = db()->prepare('SELECT g.*, u.name AS mentor_name FROM cohorts_groups g LEFT JOIN users u ON u.id = g.mentor_id
                            WHERE g.course_slug = ? ORDER BY g.starts, g.name');
    $stmt->execute([$course]);
    $groups = [];
    foreach ($stmt->fetchAll() as $g) {
        $groups[(int) $g['id']] = $g + ['members' => []];
    }
    $stmt = db()->prepare('SELECT m.group_id, u.id, u.name, u.email FROM cohorts_members m JOIN users u ON u.id = m.user_id
                            WHERE m.course_slug = ? ORDER BY u.name');
    $stmt->execute([$course]);
    foreach ($stmt->fetchAll() as $m) {
        if (isset($groups[(int) $m['group_id']])) {
            $groups[(int) $m['group_id']]['members'][] = $m;
        }
    }
    return $groups;
}

function cohort_valid_date(string $d): bool
{
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}

/**
 * Schedule of a course between two dates: each module is due when its share of the lessons is reached,
 * its quiz on the same day. [['date' => Y-m-d, 'kind' => start|module|quiz|end, 'title' => …, 'url' => …], …]
 */
function cohort_schedule(array $course, array $dates, ?string $lang = null): array
{
    $lang  ??= current_lang();
    $start = new DateTimeImmutable($dates['starts']);
    $end   = new DateTimeImmutable($dates['ends']);
    $days  = max(0, (int) $start->diff($end)->days);
    $total = max(1, count(course_lessons($course)));
    $slug  = $course['slug'];
    $title = tr_lang($course['title'], $lang);
    $out   = [['date' => $start->format('Y-m-d'), 'kind' => 'start', 'title' => t_lang($lang, 'cohorts.ev_start', ['course' => $title]),
               'url' => 'pages/overview.php?course=' . rawurlencode($slug)]];
    $done  = 0;
    foreach ($course['modules'] as $i => $m) {
        $done += count($m['lessons']);
        $due   = $start->modify('+' . (int) round($days * $done / $total) . ' days')->format('Y-m-d');
        $out[] = ['date' => $due, 'kind' => 'module', 'title' => t_lang($lang, 'cohorts.ev_module', ['n' => $i + 1, 'module' => tr_lang($m['title'], $lang), 'course' => $title]),
                  'url' => 'pages/lessons.php?course=' . rawurlencode($slug) . '&l=' . rawurlencode($m['lessons'][0]['id'])];
        if (!empty($m['quiz'])) {
            $out[] = ['date' => $due, 'kind' => 'quiz', 'title' => t_lang($lang, 'cohorts.ev_quiz', ['quiz' => tr_lang($m['quiz']['title'] ?? '', $lang), 'course' => $title]),
                      'url' => 'pages/quizzes.php?course=' . rawurlencode($slug) . '&id=' . rawurlencode($m['quiz']['id'])];
        }
    }
    $out[] = ['date' => $end->format('Y-m-d'), 'kind' => 'end', 'title' => t_lang($lang, 'cohorts.ev_end', ['course' => $title]),
              'url' => 'pages/overview.php?course=' . rawurlencode($slug)];
    return $out;
}

/** Every dated item of a user's active courses (for the calendar feed). */
function cohort_user_schedule(int $userId, string $lang): array
{
    $stmt = db()->prepare("SELECT course_slug FROM enrollments WHERE user_id = ? AND status = 'active'");
    $stmt->execute([$userId]);
    $items = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        $course = course_find($slug);
        $dates  = $course ? course_dates($course, $userId) : null;
        if ($course && $dates) {
            foreach (cohort_schedule($course, $dates, $lang) as $item) {
                $items[] = $item + ['course' => $slug];
            }
        }
    }
    usort($items, fn($a, $b) => strcmp($a['date'], $b['date']));
    return $items;
}

/** Private calendar address of a user: anyone with it can read the schedule (nothing else). */
function cohort_ical_url(int $userId): string
{
    $token = substr(hash_hmac('sha256', 'ical:' . $userId, secret_key('cohorts')), 0, 32);
    return absolute_url('plugin.php?id=cohorts&page=ical&u=' . $userId . '&k=' . $token);
}

function cohort_ical_token_ok(int $userId, string $token): bool
{
    return hash_equals(substr(hash_hmac('sha256', 'ical:' . $userId, secret_key('cohorts')), 0, 32), $token);
}

/** iCalendar text (RFC 5545): all-day events, CRLF lines folded at 75 octets. */
function cohort_ics(array $items, string $calName): string
{
    $esc  = fn(string $s) => str_replace(["\\", ";", ",", "\r\n", "\n"], ["\\\\", "\\;", "\\,", "\\n", "\\n"], $s);
    $fold = function (string $line): string {
        $out = '';
        while (strlen($line) > 75) {
            $cut = 75;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {      // do not split a UTF-8 character
                $cut--;
            }
            $out .= substr($line, 0, $cut) . "\r\n ";
            $line = substr($line, $cut);
        }
        return $out . $line . "\r\n";
    };
    $host  = parse_url(absolute_url(''), PHP_URL_HOST) ?: 'localhost';
    $stamp = gmdate('Ymd\THis\Z');
    $ics   = '';
    foreach (['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//SP.learn//Cohorts 1.0//PT', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
              'X-WR-CALNAME:' . $esc($calName), 'REFRESH-INTERVAL;VALUE=DURATION:PT12H', 'X-PUBLISHED-TTL:PT12H'] as $l) {
        $ics .= $fold($l);
    }
    foreach ($items as $it) {
        $day  = str_replace('-', '', $it['date']);
        $next = (new DateTimeImmutable($it['date']))->modify('+1 day')->format('Ymd');
        foreach (['BEGIN:VEVENT',
                  'UID:' . sha1($it['course'] . '|' . $it['kind'] . '|' . $it['title']) . '@' . $host,
                  'DTSTAMP:' . $stamp,
                  'DTSTART;VALUE=DATE:' . $day,
                  'DTEND;VALUE=DATE:' . $next,
                  'SUMMARY:' . $esc($it['title']),
                  'URL:' . absolute_url($it['url']),
                  'DESCRIPTION:' . $esc(absolute_url($it['url'])),
                  'TRANSP:TRANSPARENT',
                  'END:VEVENT'] as $l) {
            $ics .= $fold($l);
        }
    }
    return $ics . "END:VCALENDAR\r\n";
}
