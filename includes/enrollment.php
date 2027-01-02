<?php
/**
 * Enrollment of students in courses (table `enrollments`, database/migrations/005_enrollments.sql).
 *
 * Each course chooses how students join, in course.json "enrollment":
 *   "open"      the student enrolls with one click (default);
 *   "approval"  the student asks, a teacher approves in Participants;
 *   "closed"    only teachers and admins add students.
 *
 * Users with "enrollments.manage" or "course.edit" (teachers, admins) open every course without enrolling.
 * Removing an enrollment keeps the progress: enrolling again brings it back.
 */
const ENROLLMENT_MODES = ['open', 'approval', 'closed'];

function course_enrollment_mode(array $course): string
{
    return in_array($course['enrollment'] ?? null, ENROLLMENT_MODES, true) ? $course['enrollment'] : 'open';
}

/** Teachers and admins follow every course without enrolling. */
function course_staff(): bool
{
    return can('enrollments.manage') || can('course.edit');
}

/** Enrollment status of the signed-in user per course: ['slug' => 'active'|'pending']. */
function my_enrollments(bool $refresh = false): array
{
    static $mine = null;
    if ($mine !== null && !$refresh) {
        return $mine;
    }
    $user = current_user();
    if (!$user || !db()) {
        return $mine = [];
    }
    try {
        $stmt = db()->prepare('SELECT course_slug, status FROM enrollments WHERE user_id = ?');
        $stmt->execute([$user['id']]);
        return $mine = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $e) {                       // table missing: run php database/install.php
        error_log('[enrollments] ' . $e->getMessage());
        return $mine = [];
    }
}

function enrollment_status(string $slug): ?string
{
    return my_enrollments()[$slug] ?? null;
}

/** May the signed-in user follow this course (lessons, progress, plugin pages)? */
function course_access(array|string $course): bool
{
    $slug = is_array($course) ? $course['slug'] : $course;
    return course_staff() || enrollment_status($slug) === 'active';
}

/**
 * The signed-in student joins a course. Returns the new status ('active' or 'pending')
 * or an error key (enroll.err_closed).
 */
function enroll_self(array $course): string
{
    $user = current_user();
    $mode = course_enrollment_mode($course);
    $now  = enrollment_status($course['slug']);
    if ($now) {
        return $now;
    }
    if ($mode === 'closed') {
        return 'enroll.err_closed';
    }
    // A plugin may refuse (e.g. a paid course not paid yet): it returns a translation key.
    if ($refused = hook_filter('enroll.self', null, ['course' => $course['slug'], 'user_id' => (int) $user['id']])) {
        return (string) $refused;
    }
    $status = $mode === 'open' ? 'active' : 'pending';
    db()->prepare('INSERT IGNORE INTO enrollments (user_id, course_slug, status, approved_at) VALUES (?, ?, ?, ?)')
        ->execute([$user['id'], $course['slug'], $status, $status === 'active' ? date('Y-m-d H:i:s') : null]);
    my_enrollments(true);
    hook_emit($status === 'active' ? 'enrollment.created' : 'enrollment.requested',
        ['user_id' => $user['id'], 'course' => $course['slug'], 'by' => $user['id']]);
    return $status;
}

/** Adds a student or approves a request (teachers). Returns false when the student was already enrolled. */
function enrollment_activate(int $userId, string $slug, int $by): bool
{
    $stmt = db()->prepare('SELECT status FROM enrollments WHERE user_id = ? AND course_slug = ?');
    $stmt->execute([$userId, $slug]);
    $now = $stmt->fetchColumn();
    if ($now === 'active') {
        return false;
    }
    if ($now === 'pending') {
        db()->prepare("UPDATE enrollments SET status = 'active', approved_at = NOW(), approved_by = ? WHERE user_id = ? AND course_slug = ?")
            ->execute([$by, $userId, $slug]);
    } else {
        db()->prepare("INSERT INTO enrollments (user_id, course_slug, status, approved_at, approved_by) VALUES (?, ?, 'active', NOW(), ?)")
            ->execute([$userId, $slug, $by]);
    }
    hook_emit('enrollment.created', ['user_id' => $userId, 'course' => $slug, 'by' => $by]);
    return true;
}

/** Removes an enrollment or refuses a request. Progress is kept. */
function enrollment_remove(int $userId, string $slug, ?int $by = null): bool
{
    $stmt = db()->prepare('DELETE FROM enrollments WHERE user_id = ? AND course_slug = ?');
    $stmt->execute([$userId, $slug]);
    if ($stmt->rowCount() > 0) {
        hook_emit('enrollment.removed', ['user_id' => $userId, 'course' => $slug, 'by' => $by ?? $userId]);
        return true;
    }
    return false;
}

/**
 * Participants of a course with their progress: ['active' => [...], 'pending' => [...]].
 * Each row: id, name, email, status, created_at, done, last_at.
 */
function course_participants(string $slug, array $lessonIds): array
{
    $out = ['active' => [], 'pending' => []];
    if (!db()) {
        return $out;
    }
    $in   = $lessonIds ? implode(',', array_fill(0, count($lessonIds), '?')) : "''";
    $stmt = db()->prepare(
        "SELECT u.id, u.name, u.email, u.status AS account, e.status, e.created_at,
                COUNT(p.completed_at) AS done, MAX(p.updated_at) AS last_at
           FROM enrollments e
           JOIN users u ON u.id = e.user_id
           LEFT JOIN lesson_progress p ON p.user_id = u.id AND p.course_slug = e.course_slug AND p.lesson_id IN ($in)
          WHERE e.course_slug = ?
          GROUP BY u.id, u.name, u.email, u.status, e.status, e.created_at
          ORDER BY u.name"
    );
    $stmt->execute([...$lessonIds, $slug]);
    foreach ($stmt->fetchAll() as $row) {
        $out[$row['status']][] = $row;
    }
    return $out;
}

/** Number of pending requests in a course (badge on the Participants tab). */
function enrollment_pending_count(string $slug): int
{
    try {
        $stmt = db()?->prepare("SELECT COUNT(*) FROM enrollments WHERE course_slug = ? AND status = 'pending'");
        $stmt?->execute([$slug]);
        return (int) ($stmt?->fetchColumn() ?: 0);
    } catch (PDOException) {
        return 0;
    }
}

/* =========================================================
   Interface: enroll button and course entry page
   ========================================================= */

/** The enroll action for a course: a button, the pending state or the "closed" message. */
function enroll_action_html(array $course, string $btnClass = 'btn-grad'): string
{
    $slug   = $course['slug'];
    $status = enrollment_status($slug);
    $mode   = course_enrollment_mode($course);
    $form   = fn(string $action, string $icon, string $label, string $class, string $confirm = '') =>
        '<form method="post" action="' . e(url('pages/enroll.php')) . '" class="enroll-form"'
        . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . csrf_field()
        . '<input type="hidden" name="course" value="' . e($slug) . '">'
        . '<button class="btn ' . $class . '" type="submit" name="action" value="' . $action . '">'
        . '<i class="bi ' . $icon . ' me-1" aria-hidden="true"></i>' . e($label)
        . '<span class="visually-hidden">: ' . e(tr($course['title'])) . '</span></button></form>';

    if ($status === 'pending') {
        return '<span class="enroll-state enroll-state--pending"><i class="bi bi-hourglass-split" aria-hidden="true"></i> ' . e(t('enroll.pending')) . '</span>'
             . $form('leave', 'bi-x-lg', t('enroll.cancel_request'), 'btn-sm btn-ghost');
    }
    $html = match ($mode) {
        'open'     => $form('enroll', 'bi-person-plus', t('enroll.enroll'), $btnClass),
        'approval' => $form('enroll', 'bi-send', t('enroll.request'), $btnClass),
        default    => '<span class="enroll-state"><i class="bi bi-lock" aria-hidden="true"></i> ' . e(t('enroll.closed')) . '</span>',
    };
    // Plugins may change the action (e.g. "Buy" for a paid course). The HTML must stay escaped.
    return hook_filter('enroll.action', $html, ['course' => $slug, 'mode' => $mode, 'status' => $status, 'btn_class' => $btnClass]);
}

/** What a student sees in a course they do not follow yet: the programme and the enroll action. */
function course_entry_page(array $course): void
{
    render_page(['title' => 'tab.overview', 'active_tab' => 'overview'], function () use ($course) {
        $totals = course_totals($course);
        $mode   = course_enrollment_mode($course); ?>
        <section class="panel course-hero mb-3 course-entry<?= isset($course['cover']) ? ' course-hero--cover' : '' ?>">
          <?php if (isset($course['cover'])): ?><img class="course-hero__cover" src="<?= e(course_asset($course, $course['cover'])) ?>" alt=""><?php endif; ?>
          <div class="course-hero__body">
          <div class="course-hero__kicker">&lt;<?= e($course['slug']) ?> /&gt;</div>
          <h2><?= e(tr($course['title'])) ?></h2>
          <?php if (isset($course['lead'])): ?><p><?= e(tr($course['lead'])) ?></p><?php endif; ?>
          <p class="catalog__meta">
            <?php if (!empty($course['instructor'])): ?><span><i class="bi bi-person-video3" aria-hidden="true"></i> <?= e($course['instructor']) ?></span><?php endif; ?>
            <?php if (isset($course['level'])): ?><span><i class="bi bi-bar-chart" aria-hidden="true"></i> <?= e(t('catalog.level_' . $course['level'])) ?></span><?php endif; ?>
            <span><i class="bi bi-layers" aria-hidden="true"></i> <?= e(t('catalog.modules_n', ['n' => $totals['modules']])) ?></span>
            <span><i class="bi bi-play-btn" aria-hidden="true"></i> <?= e(t('course.lessons_n', ['n' => $totals['lessons']])) ?></span>
            <?php if ($totals['hours']): ?><span><i class="bi bi-clock" aria-hidden="true"></i> <?= e(t('course.hours', ['n' => fmt_number($totals['hours'])])) ?></span><?php endif; ?>
            <?php if (isset($course['starts'])): ?><span><i class="bi bi-calendar-event" aria-hidden="true"></i> <?= e(fmt_date(new DateTimeImmutable($course['starts']))) ?></span><?php endif; ?>
          </p>
          <p class="enroll-note"><?= e(hook_filter('enroll.note', t('enroll.note_' . (enrollment_status($course['slug']) === 'pending' ? 'pending' : $mode)), ['course' => $course['slug'], 'mode' => $mode])) ?></p>
          <div class="enroll-actions"><?= enroll_action_html($course) ?></div>
          </div>
        </section>

        <section class="panel">
          <div class="panel__head"><h2 class="panel__title"><?= e(t('enroll.programme')) ?></h2></div>
          <ol class="module-list">
            <?php foreach ($course['modules'] as $n => $m): ?>
              <li>
                <span class="module-num"><?= $n + 1 ?></span>
                <span class="module-title"><?= e(tr($m['title'])) ?></span>
                <div class="module-meta">
                  <span><?= e(t('course.lessons_n', ['n' => count($m['lessons'])])) ?></span>
                  <?php if (isset($m['hours'])): ?><span><?= e(t('course.hours', ['n' => $m['hours']])) ?></span><?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
          </ol>
        </section>
    <?php });
}
