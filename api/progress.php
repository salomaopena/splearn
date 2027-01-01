<?php
/**
 * Progress API used by assets/js/player.js.
 *
 * POST api/progress.php   body (JSON): { "action": "...", "csrf": "...", "course": "<slug>", ...fields }
 *
 *   position      lesson, t, duration, watched   → saves resume point (+ seconds actually watched)
 *   complete      lesson, done (bool)            → marks / unmarks the lesson as completed
 *   note_add      lesson, t, text                → { note: { id, t, text } }
 *   note_delete   id
 *   prefs         volume, muted, rate, captions
 *
 * Answers { "ok": true, ... } or { "ok": false, "error": "..." } with a 4xx/5xx status.
 */
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/course.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function reply(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function fail(int $status, string $error): never
{
    reply($status, ['ok' => false, 'error' => $error]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    fail(405, 'method_not_allowed');
}
if (!db()) {
    fail(503, 'database_unavailable');
}
plugins_boot();                                   // so plugins hear lesson.completed
$user = current_user();
if (!$user) {
    fail(401, 'not_signed_in');
}
if (!can('progress.own')) {
    fail(403, 'forbidden');
}

$raw = file_get_contents('php://input', false, null, 0, 16384);
$in  = json_decode($raw ?: '', true);
if (!is_array($in)) {
    fail(400, 'invalid_json');
}
if (!csrf_valid($in['csrf'] ?? null)) {
    fail(403, 'invalid_csrf');
}

$uid       = $user['id'];
$courseRow = course_find(is_string($in['course'] ?? null) ? $in['course'] : null);
$course    = $courseRow['slug'] ?? '';

/** Lesson id from the request, checked against the course. */
$lesson = function () use ($in, $courseRow): string {
    $id = $in['lesson'] ?? null;
    if (!is_string($id) || !$courseRow || !course_lesson($id, $courseRow)) {
        fail(404, 'unknown_lesson');
    }
    if (!course_access($courseRow)) {                  // students must be enrolled (includes/enrollment.php)
        fail(403, 'not_enrolled');
    }
    return $id;
};
/** Number in a range, or a 400. */
$num = function (string $key, float $min, float $max, bool $optional = false) use ($in): ?float {
    if (!array_key_exists($key, $in) || $in[$key] === null) {
        if ($optional) return null;
        fail(400, "missing_$key");
    }
    if (!is_int($in[$key]) && !is_float($in[$key])) {
        fail(400, "invalid_$key");
    }
    return max($min, min($max, (float) $in[$key]));
};

try {
    switch ($in['action'] ?? '') {
        case 'position':
            $id = $lesson();
            // At most 30 s of watching can be added per save (the player saves every ~10 s), so the count cannot be inflated.
            progress_save_position($uid, $course, $id, $num('t', 0, 86400), $num('duration', 0, 86400, true), (int) ($num('watched', 0, 30, true) ?? 0));
            reply(200, ['ok' => true]);

        case 'complete':
            $id = $lesson();
            progress_set_completed($uid, $course, $id, (bool) ($in['done'] ?? false));
            reply(200, ['ok' => true, 'done' => progress_done_ids($uid, $course)]);

        case 'note_add':
            $id   = $lesson();
            $text = trim((string) ($in['text'] ?? ''));
            if ($text === '' || mb_strlen($text) > 2000) {
                fail(400, 'invalid_text');
            }
            reply(201, ['ok' => true, 'note' => note_add($uid, $course, $id, (int) $num('t', 0, 86400), $text)]);

        case 'note_delete':
            $noteId = filter_var($in['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$noteId) {
                fail(400, 'invalid_id');
            }
            if (!note_delete($uid, $noteId)) {
                fail(404, 'note_not_found');
            }
            reply(200, ['ok' => true]);

        case 'prefs':
            $rate = $num('rate', 0, 4);
            if (!in_array($rate, PLAYBACK_RATES, false)) {
                fail(400, 'invalid_rate');
            }
            prefs_save($uid, [
                'volume'   => round($num('volume', 0, 1), 2),
                'muted'    => (bool) ($in['muted'] ?? false),
                'rate'     => $rate,
                'captions' => (bool) ($in['captions'] ?? false),
            ]);
            reply(200, ['ok' => true]);

        default:
            fail(400, 'unknown_action');
    }
} catch (PDOException $e) {
    error_log('[splearn] progress API: ' . $e->getMessage());
    fail(500, 'database_error');
}
