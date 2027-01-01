<?php
/**
 * Actions on class questions (POST only), then back to the page the form came from.
 *   action=ask     course, lesson, time, body
 *   action=answer  id (question), body
 *   action=accept  id (answer): best answer on/off — needs discussion.moderate
 *   action=delete  id: the author or a moderator; the text goes, the place in the thread stays
 * @var array $plugin
 */
require_once APP_ROOT . '/includes/course.php';

$user = require_login();
$back = (string) ($_POST['back'] ?? '');
// Only paths inside the site, never another host.
$backUrl = preg_match('#^(pages/lessons\.php|plugin\.php)\?[A-Za-z0-9_\-=&%.]*$#', $back) ? url($back) : url('index.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
if (!csrf_valid($_POST['csrf'] ?? null)) {
    flash('danger', t('auth.err_csrf'));
    redirect($backUrl);
}

$action = (string) ($_POST['action'] ?? '');
$body   = trim(str_replace("\r\n", "\n", (string) ($_POST['body'] ?? '')));
$uid    = (int) $user['id'];
$mod    = can('discussion.moderate');

/** A post and its question (for answers), or null. */
$find = function (int $id): ?array {
    $stmt = db()->prepare('SELECT p.*, q.user_id AS q_user, q.id AS q_id FROM discussion_posts p
                             LEFT JOIN discussion_posts q ON q.id = COALESCE(p.parent_id, p.id) WHERE p.id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
};
$bodyOk = function () use ($body, $backUrl): void {
    if ($body === '' || mb_strlen($body) > DISCUSSION_MAX_BODY) {
        flash('danger', t('discussion.err_body', ['n' => DISCUSSION_MAX_BODY]));
        redirect($backUrl);
    }
};
$rateOk = function () use ($uid, $backUrl): void {
    $stmt = db()->prepare('SELECT COUNT(*) FROM discussion_posts WHERE user_id = ? AND created_at > NOW() - INTERVAL 10 MINUTE');
    $stmt->execute([$uid]);
    if ((int) $stmt->fetchColumn() >= DISCUSSION_RATE) {
        flash('warning', t('discussion.err_rate'));
        redirect($backUrl);
    }
};
$lessonTitle = function (string $course, string $lesson): string {
    $c = course_find($course);
    $l = $c ? course_lesson($lesson, $c) : null;
    return $l ? tr($l['title']) : $lesson;
};

if ($action === 'ask') {
    $course = course_find((string) ($_POST['course'] ?? ''));
    $lesson = $course ? course_lesson((string) ($_POST['lesson'] ?? ''), $course) : null;
    if (!$course || !$lesson || !course_access($course)) {
        http_response_code(403);
        exit;
    }
    $bodyOk();
    $rateOk();
    $time = max(0, min(86400, (int) round((float) ($_POST['time'] ?? 0))));
    db()->prepare('INSERT INTO discussion_posts (course_slug, lesson_id, user_id, time_seconds, body) VALUES (?, ?, ?, ?, ?)')
        ->execute([$course['slug'], $lesson['id'], $uid, $time, $body]);
    $id = (int) db()->lastInsertId();
    hook_emit('discussion.asked', ['user_id' => $uid, 'course' => $course['slug'], 'lesson' => $lesson['id'], 'post_id' => $id, 'time' => $time]);
    flash('success', t('discussion.asked'));
    redirect(discussion_lesson_url($course['slug'], $lesson['id'], $id));
}

$post = $find((int) ($_POST['id'] ?? 0));
if (!$post || !course_access($post['course_slug'])) {
    http_response_code(404);
    exit;
}
$threadUrl = discussion_lesson_url($post['course_slug'], $post['lesson_id'], (int) $post['q_id']);
$backUrl   = str_starts_with($back, 'plugin.php') ? $backUrl : $threadUrl;

if ($action === 'answer') {
    if ($post['parent_id'] !== null || $post['deleted_at']) {
        redirect($backUrl);
    }
    $bodyOk();
    $rateOk();
    db()->prepare('INSERT INTO discussion_posts (course_slug, lesson_id, user_id, parent_id, time_seconds, body) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$post['course_slug'], $post['lesson_id'], $uid, $post['id'], $post['time_seconds'], $body]);
    if ($post['user_id'] && (int) $post['user_id'] !== $uid) {
        notify((int) $post['user_id'], 'discussion.notif_reply',
            ['name' => $user['name'], 'lesson' => $lessonTitle($post['course_slug'], $post['lesson_id']), 'course' => $post['course_slug']],
            'pages/lessons.php?course=' . rawurlencode($post['course_slug']) . '&l=' . rawurlencode($post['lesson_id']) . '#q-' . (int) $post['id']);
    }
    flash('success', t('discussion.answered'));
    redirect($backUrl);
}

if ($action === 'accept') {
    if (!$mod || $post['parent_id'] === null || $post['deleted_at']) {
        http_response_code(403);
        exit;
    }
    $on = !(int) $post['accepted'];
    db()->prepare('UPDATE discussion_posts SET accepted = 0 WHERE parent_id = ?')->execute([$post['parent_id']]);   // one best answer
    db()->prepare('UPDATE discussion_posts SET accepted = ? WHERE id = ?')->execute([$on ? 1 : 0, $post['id']]);
    if ($on && $post['user_id'] && (int) $post['user_id'] !== $uid) {
        notify((int) $post['user_id'], 'discussion.notif_accepted',
            ['lesson' => $lessonTitle($post['course_slug'], $post['lesson_id']), 'course' => $post['course_slug']],
            'pages/lessons.php?course=' . rawurlencode($post['course_slug']) . '&l=' . rawurlencode($post['lesson_id']) . '#q-' . (int) $post['parent_id']);
    }
    redirect($backUrl);
}

if ($action === 'delete') {
    if (!$mod && (int) $post['user_id'] !== $uid) {
        http_response_code(403);
        exit;
    }
    db()->prepare("UPDATE discussion_posts SET body = '', accepted = 0, deleted_at = NOW() WHERE id = ?")->execute([$post['id']]);
    flash('success', t('discussion.deleted'));
    redirect($backUrl);
}

http_response_code(400);
