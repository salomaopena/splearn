<?php
/**
 * Courses as files: every course is a folder courses/<slug>/ with a course.json (see docs/COURSES.md and
 * courses/course.schema.json) and its own media (captions, images). Student progress is in MySQL.
 *
 * The current course comes from ?course=<slug> (remembered in the session), then the session,
 * then config/app.php "default_course", then the first course available (courses the user is enrolled in first).
 * Students must be enrolled to follow a course (includes/enrollment.php); require_course() shows the
 * course entry page with the "Enroll" button otherwise.
 */

require_once __DIR__ . '/progress.php';
require_once __DIR__ . '/enrollment.php';
require_once __DIR__ . '/certificates.php';
require_once __DIR__ . '/quiz.php';
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/transcript.php';
require_once __DIR__ . '/badges.php';

const COURSE_SLUG_RE   = '/^[a-z0-9][a-z0-9-]{1,59}$/';
const COURSE_LESSON_RE = '/^[A-Za-z0-9_-]{1,50}$/';
const COURSE_LEVELS    = ['beginner', 'intermediate', 'advanced'];

function courses_dir(): string
{
    return APP_ROOT . '/courses';
}

/** Problems in a course.json (empty = valid). */
function course_errors(mixed $c, string $folder): array
{
    if (!is_array($c)) {
        return ['course.json is not valid JSON'];
    }
    $err  = [];
    $text = fn($v) => (is_string($v) && $v !== '') || (is_array($v) && $v && array_filter($v, fn($s) => is_string($s) && $s !== '') === $v);
    $path = fn($v) => is_string($v) && (preg_match('#^https?://#', $v) || (preg_match('#^[A-Za-z0-9_\-][A-Za-z0-9_\-/.]*$#', $v) && !str_contains($v, '..')));

    if (($c['slug'] ?? null) !== $folder || !preg_match(COURSE_SLUG_RE, $folder)) $err[] = "slug must match the folder name and use a-z, 0-9 and - ($folder)";
    if (!$text($c['title'] ?? null))                                    $err[] = 'title: text or {"pt": "...", "en": "..."}';
    if (isset($c['lead']) && !$text($c['lead']))                        $err[] = 'lead: text or {"pt": "...", "en": "..."}';
    if (!in_array($c['status'] ?? null, ['published', 'draft'], true))  $err[] = 'status: "published" or "draft"';
    if (isset($c['level']) && !in_array($c['level'], COURSE_LEVELS, true)) $err[] = 'level: ' . implode(', ', COURSE_LEVELS);
    if (isset($c['certificate']) && !is_bool($c['certificate'])) $err[] = 'certificate: true or false';
    if (isset($c['certificate_grade']) && (!is_numeric($c['certificate_grade']) || $c['certificate_grade'] < 0 || $c['certificate_grade'] > 100)) $err[] = 'certificate_grade: 0 to 100';
    if (isset($c['enrollment']) && !in_array($c['enrollment'], ENROLLMENT_MODES, true)) $err[] = 'enrollment: ' . implode(', ', ENROLLMENT_MODES);
    if (isset($c['tags']) && (!is_array($c['tags']) || array_filter($c['tags'], 'is_string') !== $c['tags'])) $err[] = 'tags: a list of texts';
    foreach (['starts', 'ends'] as $d) {
        if (isset($c[$d]) && (!is_string($c[$d]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $c[$d]) || !strtotime($c[$d]))) $err[] = "$d: YYYY-MM-DD";
    }
    if (isset($c['cover']) && !$path($c['cover']))                      $err[] = 'cover: a URL or a path inside the course folder';

    $videos = is_array($c['videos'] ?? null) ? $c['videos'] : [];
    if (!$videos) $err[] = 'videos: at least one video';
    foreach ($videos as $vid => $v) {
        if (!$path($v['src'] ?? null))                                   $err[] = "videos.$vid.src: a URL or a path inside the course folder";
        elseif (preg_match('~^https?://([a-z-]+\.)*(youtube(-nocookie)?\.com|youtu\.be)(/|$)~i', $v['src']) && !youtube_id($v['src'])) $err[] = "videos.$vid.src: not the address of a YouTube video (playlists and channels are not accepted)";
        if (isset($v['duration']) && !preg_match('/^(\d+:)?\d{1,2}:\d{2}$/', (string) $v['duration'])) $err[] = "videos.$vid.duration: m:ss or h:mm:ss";
        if (isset($v['poster']) && !$path($v['poster']))                $err[] = "videos.$vid.poster: a URL or a path";
        if (isset($v['audio']) && !$path($v['audio']))                  $err[] = "videos.$vid.audio: a URL or a path";
        foreach ((array) ($v['captions'] ?? []) as $lang => $file) {
            if (!$path($file)) $err[] = "videos.$vid.captions.$lang: a URL or a path";
        }
    }

    $modules = $c['modules'] ?? null;
    if (!is_array($modules) || !$modules || !array_is_list($modules)) {
        $err[] = 'modules: a non-empty list';
        return $err;
    }
    $seen    = [];
    $quizIds = [];
    foreach ($modules as $i => $m) {
        $n = $i + 1;
        if (isset($m['quiz']))                                            array_push($err, ...quiz_errors($m['quiz'], $n, $quizIds));
        if (!$text($m['title'] ?? null))                                 $err[] = "modules[$n].title: text";
        if (isset($m['hours']) && (!is_numeric($m['hours']) || $m['hours'] < 0)) $err[] = "modules[$n].hours: a number";
        if (!is_array($m['lessons'] ?? null) || !$m['lessons'])          { $err[] = "modules[$n].lessons: a non-empty list"; continue; }
        foreach ($m['lessons'] as $l) {
            $id = $l['id'] ?? null;
            if (!is_string($id) || !preg_match(COURSE_LESSON_RE, $id))   { $err[] = "modules[$n]: lesson id must use A-Z, 0-9, _ and - (max 50)"; continue; }
            if (isset($seen[$id]))                                        $err[] = "lesson id $id is used twice";
            $seen[$id] = true;
            if (!$text($l['title'] ?? null))                              $err[] = "lesson $id: title";
            if (!isset($videos[$l['video'] ?? '']))                      $err[] = "lesson $id: video must be a key of \"videos\"";
        }
    }
    return $err;
}

/** Every course folder found, keyed by slug, with '_dir' and '_errors'. */
function courses_all(): array
{
    static $all = null;
    if ($all !== null) {
        return $all;
    }
    $all = [];
    foreach (glob(courses_dir() . '/*/course.json') ?: [] as $file) {
        $folder = basename(dirname($file));
        $c      = json_decode((string) file_get_contents($file), true);
        $errors = course_errors($c, $folder);
        $c      = is_array($c) ? $c : [];
        $c['slug']    = $folder;
        $c['_dir']    = dirname($file);
        $c['_errors'] = $errors;
        if ($errors) {
            error_log("[course $folder] " . implode('; ', $errors));
        }
        $all[$folder] = $c;
    }
    ksort($all);
    return $all;
}

/** Valid courses the signed-in user may open: published ones, plus drafts for course editors. */
function courses_visible(): array
{
    return array_filter(courses_all(), fn($c) => !$c['_errors'] && ($c['status'] === 'published' || can('course.edit')));
}

function course_find(?string $slug): ?array
{
    return is_string($slug) ? (courses_visible()[$slug] ?? null) : null;
}

function current_course_slug(): ?string
{
    static $slug = false;
    if ($slug !== false) {
        return $slug;
    }
    if (isset($_GET['course']) && course_find($_GET['course'])) {
        $_SESSION['course'] = $_GET['course'];
    }
    $visible = courses_visible();
    $default = config('app')['default_course'] ?? null;
    $mine    = array_keys(array_filter($visible, 'course_access'));
    $candidates = [$_SESSION['course'] ?? null];
    $candidates[] = in_array($default, $mine, true) ? $default : ($mine[0] ?? null);   // a course the user follows
    $candidates[] = $default;
    $candidates[] = array_key_first($visible);
    foreach ($candidates as $candidate) {
        if (is_string($candidate) && isset($visible[$candidate])) {
            return $slug = $candidate;
        }
    }
    return $slug = null;
}

/** The current course. Pages that need one call require_course() first. */
function course(): array
{
    return course_find(current_course_slug()) ?? throw new RuntimeException('No course available');
}

/**
 * The current course, for pages that show its content. Stops with a friendly page when there is no course yet
 * (fresh installation), and with the course entry page (enroll) when the user may not follow it.
 */
function require_course(): array
{
    if (current_course_slug() === null) {
        render_page(['title' => 'catalog.title'], function () { ?>
            <div class="panel empty">
              <span class="empty__icon"><i class="bi bi-collection-play" aria-hidden="true"></i></span>
              <h2><?= e(t('catalog.none_title')) ?></h2>
              <p><?= e(t('catalog.none_text')) ?></p>
            </div>
        <?php });
        exit;
    }
    $course = course();
    if (!course_access($course)) {
        course_entry_page($course);
        exit;
    }
    return $course;
}

/** URL of a course file (captions, poster, cover): full URLs stay as they are. */
function course_asset(array $course, ?string $path): ?string
{
    if ($path === null) {
        return null;
    }
    return preg_match('#^https?://#', $path) ? $path : url('courses/' . $course['slug'] . '/' . ltrim($path, '/'));
}

/** Video id when the address is a YouTube video (watch, youtu.be, shorts, live or embed), or null. */
function youtube_id(?string $src): ?string
{
    return preg_match('~^https?://(?:(?:www\.|m\.|music\.)?youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])~', (string) $src, $m) ? $m[1] : null;
}

/** All lessons in order, each with its module number (1-based) and position. */
function course_lessons(?array $course = null): array
{
    static $cache = [];
    $course ??= course();
    if (isset($cache[$course['slug']])) {
        return $cache[$course['slug']];
    }
    $flat = [];
    foreach ($course['modules'] as $m => $module) {
        foreach ($module['lessons'] as $n => $lesson) {
            $flat[] = $lesson + ['module' => $m + 1, 'number' => $n + 1, 'index' => count($flat)];
        }
    }
    return $cache[$course['slug']] = $flat;
}

function course_lesson(?string $id, ?array $course = null): ?array
{
    foreach (course_lessons($course) as $lesson) {
        if ($lesson['id'] === $id) {
            return $lesson;
        }
    }
    return null;
}

/**
 * Start and end dates of a course for one student: ['starts' => Y-m-d, 'ends' => Y-m-d] or null.
 * Plugins (e.g. class groups with their own dates) change them with the filter "course.dates".
 */
function course_dates(array $course, ?int $userId = null): ?array
{
    $dates = isset($course['starts'], $course['ends']) ? ['starts' => $course['starts'], 'ends' => $course['ends']] : null;
    $dates = hook_filter('course.dates', $dates, ['course' => $course['slug'], 'user_id' => $userId]);
    return is_array($dates) && isset($dates['starts'], $dates['ends']) ? $dates : null;
}

/** Number of lessons and hours of a course. */
function course_totals(array $course): array
{
    return [
        'lessons' => count(course_lessons($course)),
        'hours'   => array_sum(array_map(fn($m) => (float) ($m['hours'] ?? 0), $course['modules'])),
        'modules' => count($course['modules']),
    ];
}

/** Lessons the signed-in user completed in a course ([] without a user). */
function course_done_ids(?array $course = null): array
{
    static $cache = [];
    $course ??= course();
    $user = current_user();
    return $cache[$course['slug']] ??= $user ? progress_done_ids($user['id'], $course['slug']) : [];
}

/** First lesson not done yet: where "Resume" takes the student. */
function course_next_pending(?array $course = null): array
{
    $done = course_done_ids($course);
    foreach (course_lessons($course) as $lesson) {
        if (!in_array($lesson['id'], $done, true)) {
            return $lesson;
        }
    }
    return course_lessons($course)[0];
}

function course_video(array $lesson, ?array $course = null): array
{
    return ($course ?? course())['videos'][$lesson['video']];
}

/** Module progress in percent for the signed-in user. */
function module_progress(array $module, ?array $course = null): int
{
    $ids   = course_done_ids($course);
    $total = count($module['lessons']);
    $done  = count(array_filter($module['lessons'], fn($l) => in_array($l['id'], $ids, true)));
    return $total ? (int) round($done / $total * 100) : 0;
}

/** Course progress in percent for the signed-in user. */
function course_progress(array $course): int
{
    $total = count(course_lessons($course));
    return $total ? (int) round(count(course_done_ids($course)) / $total * 100) : 0;
}
