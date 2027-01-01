<?php
/**
 * The signed-in user enrolls in a course, asks to join it, cancels the request or leaves it.
 * POST: csrf, course=<slug>, action=enroll|leave   → back to the course page.
 * Leaving keeps the progress: enrolling again brings it back.
 */
require __DIR__ . '/../includes/layout.php';

$user = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('pages/courses.php'));
}
$course = course_find($_POST['course'] ?? null);
$back   = $course ? url('pages/overview.php?course=' . urlencode($course['slug'])) : url('pages/courses.php');

if (!csrf_valid($_POST['csrf'] ?? null)) {
    flash('danger', t('auth.err_csrf'));
} elseif (!$course || !db()) {
    flash('danger', t('admin.invalid'));
} elseif (($_POST['action'] ?? '') === 'enroll') {
    $result = enroll_self($course);
    match ($result) {
        'active'  => flash('success', t('enroll.done', ['course' => tr($course['title'])])),
        'pending' => flash('info', t('enroll.requested')),
        default   => flash('danger', t($result)),
    };
} elseif (($_POST['action'] ?? '') === 'leave') {
    $was = enrollment_status($course['slug']);
    if (enrollment_remove($user['id'], $course['slug'])) {
        flash('info', t($was === 'pending' ? 'enroll.request_cancelled' : 'enroll.left'));
    }
    $back = url('pages/courses.php');
} else {
    flash('danger', t('admin.invalid'));
}
redirect($back);
