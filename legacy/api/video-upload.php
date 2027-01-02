<?php
/**
 * Receives a lesson video in pieces (assets/js/video-upload.js, course editor). Permission "course.edit".
 *
 * POST api/video-upload.php   multipart/form-data: csrf, course, name, size, modified
 *   without "piece"          → { ok, offset }            how much is already here (0 = start)
 *   offset + piece (file)    → { ok, offset }            the piece was added
 *                            → { ok, offset, file, type } it was the last one: the video is in media/
 *
 * Errors: { ok: false, error, message, offset? } with a 4xx/5xx status. 409 "offset": continue from "offset".
 */
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/i18n.php';
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/course_editor.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function reply(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function fail(int $status, string $error, array $more = []): never
{
    reply($status, ['ok' => false, 'error' => $error, 'message' => str_contains($error, '.') ? t($error) : ''] + $more);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    fail(405, 'method_not_allowed');
}
if (!db()) {
    fail(503, 'database_unavailable');
}
plugins_boot();
$user = current_user();
if (!$user) {
    fail(401, 'auth.err_csrf');
}
if (!can('course.edit')) {
    fail(403, 'forbidden');
}
if (!csrf_valid($_POST['csrf'] ?? null)) {
    fail(403, 'auth.err_csrf');
}
session_write_close();                                  // long uploads must not block the person's other pages

$in   = fn(string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
$slug = $in('course');
if (!preg_match(COURSE_SLUG_RE, $slug) || !is_file(courses_dir() . "/$slug/course.json")) {
    fail(404, 'editor.err_missing');
}
[$up, $error] = video_upload_open((int) $user['id'], $slug, $in('name'), (int) $in('size'), $in('modified'));
if ($error) {
    fail(422, $error);
}
$offset = $up['offset'];

if (isset($_FILES['piece'])) {
    $piece = $_FILES['piece'];
    if (!is_int($piece['error']) || $piece['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($piece['tmp_name'])) {
        fail(400, 'editor.err_upload', ['offset' => $offset]);
    }
    [$offset, $error] = video_upload_append($up, (int) $in('offset'), $piece['tmp_name']);
    if ($error) {
        fail($error === 'offset' ? 409 : 422, $error, ['offset' => $offset]);
    }
}
if ($offset === $up['size']) {
    [$name, $error] = video_upload_finish($up, $slug, $in('name'));
    if ($error) {
        fail(500, $error, ['offset' => $offset]);
    }
    reply(200, ['ok' => true, 'offset' => $offset, 'file' => "media/$name", 'type' => COURSE_VIDEO_TYPES[$up['ext']]]);
}
reply(200, ['ok' => true, 'offset' => $offset]);
