<?php
require __DIR__ . '/../includes/layout.php';

require_once __DIR__ . '/../includes/course.php';

require_login();
$course = require_course();

/* ---------- Course data: courses/<slug>/course.json ---------- */
$modules = array_map(fn($m) => [
    'title'    => tr($m['title']),
    'lessons'  => count($m['lessons']),
    'hours'    => $m['hours'] ?? 0,
    'progress' => module_progress($m, $course),
    'first'    => $m['lessons'][0]['id'],
], $course['modules']);
$lessonsTotal = array_sum(array_column($modules, 'lessons'));
$hoursTotal   = array_sum(array_column($modules, 'hours'));
$doneLessons  = count(array_intersect(course_done_ids($course), array_column(course_lessons($course), 'id')));
$overall      = course_progress($course);
// Quizzes not passed yet (includes/quiz.php): shown as "Next activities" to enrolled students.
$quizResults  = quiz_results(current_user()['id'], $course['slug']);
$nextQuizzes  = enrollment_status($course['slug']) === 'active' ? array_slice(quiz_pending($course), 0, 4) : [];

render_page([
    'title'      => 'tab.overview',
    'active_tab' => 'overview',
    'actions'    => function () use ($course) { ?>
        <?php if (can('course.edit')): ?>
          <a class="btn btn-sm btn-ghost" href="<?= e(url('pages/course-edit.php?course=' . urlencode($course['slug']))) ?>"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i><?= e(t('tab.settings')) ?></a>
        <?php endif; ?>
        <?php if (can('reports.view')): ?>
          <a class="btn btn-sm btn-ghost" href="<?= e(url('pages/reports.php')) ?>"><i class="bi bi-graph-up me-1" aria-hidden="true"></i><?= e(t('tab.reports')) ?></a>
        <?php endif; ?>
        <?php if (enrollment_status($course['slug']) === 'active' && !course_staff()): ?>
          <form method="post" action="<?= e(url('pages/enroll.php')) ?>" data-confirm="<?= e(t('enroll.confirm_leave')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="course" value="<?= e($course['slug']) ?>">
            <button class="btn btn-sm btn-ghost" name="action" value="leave"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i><?= e(t('enroll.leave')) ?></button>
          </form>
        <?php endif; ?>
    <?php },
], function () use ($course, $modules, $lessonsTotal, $hoursTotal, $overall, $doneLessons, $quizResults, $nextQuizzes) { ?>
    <div class="row g-3">
      <div class="col-lg-8 col-xxl-9">
        <section class="panel course-hero mb-3<?= isset($course['cover']) ? ' course-hero--cover' : '' ?>">
          <?php if (isset($course['cover'])): ?><img class="course-hero__cover" src="<?= e(course_asset($course, $course['cover'])) ?>" alt=""><?php endif; ?>
          <div class="course-hero__body">
          <div class="course-hero__kicker">&lt;<?= e($course['slug']) ?> /&gt;</div>
          <h2><?= e(tr($course['title'])) ?></h2>
          <?php if (isset($course['lead'])): ?><p><?= e(tr($course['lead'])) ?></p><?php endif; ?>
          <a href="<?= e(url('pages/lessons.php?l=' . urlencode(course_next_pending($course)['id']))) ?>" class="btn btn-grad"><i class="bi bi-play-fill me-1"></i><?= e(t('course.continue')) ?></a>
          </div>
        </section>

        <?php if ($nextQuizzes): ?>
          <section class="panel mb-3" aria-labelledby="next-h">
            <div class="panel__head">
              <h2 class="panel__title" id="next-h"><?= e(t('course.upcoming')) ?></h2>
              <a href="<?= e(url('pages/quizzes.php')) ?>"><?= e(t('quiz.all')) ?></a>
            </div>
            <ul class="next-list">
              <?php foreach ($nextQuizzes as $q): $r = $quizResults[$q['id']] ?? null; $left = quiz_attempts_left($q, $r ?? []); ?>
                <li>
                  <span class="next-list__icon" aria-hidden="true"><i class="bi bi-patch-question"></i></span>
                  <div class="next-list__body">
                    <a href="<?= e(url('pages/quizzes.php?id=' . urlencode($q['id']))) ?>"><?= e(tr($q['title'])) ?></a>
                    <small><?= e(t('editor.module_n', ['n' => $q['module'] + 1])) ?> · <?= e(t('quiz.questions_n', ['n' => count($q['questions'])])) ?></small>
                  </div>
                  <?php if ($r): ?>
                    <span class="tag tag--warn"><?= e(t('quiz.status_failed', ['score' => fmt_number($r['best'])])) ?></span>
                  <?php elseif ($left !== 0): ?>
                    <span class="tag"><?= e(t('quiz.status_new')) ?></span>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          </section>
        <?php endif; ?>

        <section class="panel">
          <div class="panel__head">
            <h2 class="panel__title"><?= e(t('course.modules')) ?></h2>
            <span class="text-body-secondary"><?= e(t('course.lessons_n', ['n' => $lessonsTotal])) ?> · <?= e(t('course.hours', ['n' => $hoursTotal])) ?></span>
          </div>
          <ol class="module-list">
            <?php foreach ($modules as $n => $m): ?>
              <li class="<?= $m['progress'] === 100 ? 'is-done' : '' ?>">
                <span class="module-num"><?= $m['progress'] === 100 ? '<i class="bi bi-check-lg"></i>' : $n + 1 ?></span>
                <a href="<?= e(url('pages/lessons.php?l=' . urlencode($m['first']))) ?>" class="module-title"><?= e($m['title']) ?></a>
                <div class="module-meta">
                  <span><?= e(t('course.lessons_n', ['n' => $m['lessons']])) ?></span>
                  <span><?= e(t('course.hours', ['n' => $m['hours']])) ?></span>
                  <span class="bar" aria-hidden="true"><span style="width: <?= (int) $m['progress'] ?>%"></span></span>
                  <span><?= (int) $m['progress'] ?>%</span>
                </div>
              </li>
            <?php endforeach; ?>
          </ol>
        </section>
      </div>

      <aside class="col-lg-4 col-xxl-3">
        <section class="panel panel__body mb-3">
          <h2 class="panel__title mb-3"><?= e(t('course.your_progress')) ?></h2>
          <div class="d-flex align-items-center gap-3">
            <div class="ring" style="--p: <?= $overall ?>" data-label="<?= $overall ?>%" role="img" aria-label="<?= $overall ?>%"></div>
            <div class="text-body-secondary"><?= e(t('progress.lessons', ['done' => $doneLessons, 'total' => $lessonsTotal])) ?></div>
          </div>
        </section>

        <?php
        // Certificate: shown to students enrolled in a course that gives one (includes/certificates.php).
        $cert = certificate_of(current_user()['id'], $course['slug']);
        if (course_has_certificate($course) && ($cert || enrollment_status($course['slug']) === 'active')):
            $blocker = $cert ? null : certificate_blocker($course); ?>
          <section class="panel panel__body mb-3 cert-box<?= !$cert && !$blocker ? ' cert-box--ready' : '' ?>">
            <div class="cert-box__head">
              <i class="bi <?= $cert && $cert['revoked_at'] ? 'bi-x-octagon' : 'bi-award' ?>" aria-hidden="true"></i>
              <h2 class="panel__title"><?= e(t('cert.box_title')) ?></h2>
            </div>
            <?php if ($cert && $cert['revoked_at']): ?>
              <p><?= e(t('cert.box_revoked')) ?></p>
            <?php elseif ($cert): ?>
              <p><?= e(t('cert.box_have', ['date' => fmt_date(new DateTimeImmutable($cert['issued_at']))])) ?></p>
              <a class="btn btn-sm btn-ghost" href="<?= e(certificate_url($cert)) ?>"><i class="bi bi-eye me-1" aria-hidden="true"></i><?= e(t('cert.open')) ?></a>
            <?php elseif (!$blocker): ?>
              <p><?= e(t('cert.box_ready')) ?></p>
              <form method="post" action="<?= e(url('pages/certificates.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="course" value="<?= e($course['slug']) ?>">
                <button class="btn btn-grad" name="action" value="issue"><i class="bi bi-award me-1" aria-hidden="true"></i><?= e(t('cert.get')) ?></button>
              </form>
            <?php elseif ($blocker === 'cert.err_grade'): ?>
              <p><?= e(t('cert.box_grade', ['min' => fmt_number(quiz_certificate_grade($course)), 'grade' => fmt_number(quiz_course_grade($course, current_user()['id']))])) ?></p>
              <a class="btn btn-sm btn-ghost" href="<?= e(url('pages/quizzes.php')) ?>"><i class="bi bi-patch-question me-1" aria-hidden="true"></i><?= e(t('tab.quizzes')) ?></a>
            <?php else: ?>
              <p><?= e(t('cert.box_todo', ['left' => $lessonsTotal - $doneLessons])) ?></p>
            <?php endif; ?>
          </section>
        <?php endif; ?>


        <section class="panel panel__body">
          <h2 class="panel__title mb-2"><?= e(t('course.about')) ?></h2>
          <ul class="facts mb-3">
            <?php if (!empty($course['instructor'])): ?><li><span><?= e(t('course.teacher')) ?></span><strong><?= e($course['instructor']) ?></strong></li><?php endif; ?>
            <li><span><?= e(t('course.workload')) ?></span><strong><?= e(t('course.hours', ['n' => $hoursTotal])) ?></strong></li>
            <?php if ($dates = course_dates($course, current_user()['id'] ?? null)): ?>
              <li><span><?= e(t('course.dates')) ?></span><strong><?= e(fmt_date(new DateTimeImmutable($dates['starts']))) ?> – <?= e(fmt_date(new DateTimeImmutable($dates['ends']))) ?></strong></li>
            <?php endif; ?>
          </ul>
          <?php foreach ((array) ($course['tags'] ?? []) as $tag): ?><span class="tag"><?= e($tag) ?></span><?php endforeach; ?>
        </section>
      </aside>
    </div>
<?php });
