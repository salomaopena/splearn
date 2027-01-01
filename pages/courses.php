<?php
/**
 * Course catalogue: every published course (drafts too for users with "course.edit").
 * Opening a course makes it the current one (overview.php?course=<slug>).
 * Students see every published course and enroll from here or from the course page (includes/enrollment.php).
 */
require __DIR__ . '/../includes/layout.php';

require_login();
$courses = courses_visible();
$current = current_course_slug();

render_page([
    'title'   => 'catalog.title',
    'actions' => can('course.edit') ? function () { ?>
        <a class="btn btn-sm btn-ghost" href="<?= e(url('pages/course-edit.php?new=1')) ?>"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?= e(t('editor.new')) ?></a>
    <?php } : null,
], function () use ($courses, $current) { ?>
  <p class="text-body-secondary"><?= e(t('catalog.intro')) ?></p>

  <?php if (!$courses): ?>
    <div class="panel empty">
      <span class="empty__icon"><i class="bi bi-collection-play" aria-hidden="true"></i></span>
      <h2><?= e(t('catalog.none_title')) ?></h2>
      <p><?= e(t('catalog.none_text')) ?></p>
    </div>
  <?php else: ?>
  <ul class="catalog">
    <?php foreach ($courses as $c):
      $totals   = course_totals($c);
      $progress = course_progress($c);
      $open     = url('pages/overview.php?course=' . urlencode($c['slug']));
      $status   = enrollment_status($c['slug']);
      $access   = course_access($c); ?>
      <li class="panel catalog__card<?= $c['slug'] === $current ? ' is-current' : '' ?>">
        <a class="catalog__cover" href="<?= e($open) ?>" tabindex="-1" aria-hidden="true"
           <?= isset($c['cover']) ? 'style="background-image:url(\'' . e(course_asset($c, $c['cover'])) . '\')"' : '' ?>>
          <?php if (!isset($c['cover'])): ?><span class="catalog__mono">&lt;<?= e($c['slug']) ?> /&gt;</span><?php endif; ?>
        </a>
        <div class="catalog__body">
          <div class="catalog__badges">
            <?php if (isset($c['level'])): ?><span class="tag"><?= e(t('catalog.level_' . $c['level'])) ?></span><?php endif; ?>
            <?php if ($c['status'] === 'draft'): ?><span class="tag tag--warn"><?= e(t('catalog.draft')) ?></span><?php endif; ?>
            <?php if ($status === 'active'): ?><span class="tag tag--primary"><i class="bi bi-check2" aria-hidden="true"></i> <?= e(t('enroll.enrolled')) ?></span><?php endif; ?>
            <?php if ($c['slug'] === $current && $access): ?><span class="tag"><?= e(t('catalog.current')) ?></span><?php endif; ?>
          </div>
          <h2 class="catalog__title"><a href="<?= e($open) ?>"><?= e(tr($c['title'])) ?></a></h2>
          <?php if (isset($c['lead'])): ?><p class="catalog__lead"><?= e(tr($c['lead'])) ?></p><?php endif; ?>
          <p class="catalog__meta">
            <span><i class="bi bi-layers" aria-hidden="true"></i> <?= e(t('catalog.modules_n', ['n' => $totals['modules']])) ?></span>
            <span><i class="bi bi-play-btn" aria-hidden="true"></i> <?= e(t('course.lessons_n', ['n' => $totals['lessons']])) ?></span>
            <?php if ($totals['hours']): ?><span><i class="bi bi-clock" aria-hidden="true"></i> <?= e(t('course.hours', ['n' => fmt_number($totals['hours'])])) ?></span><?php endif; ?>
          </p>
          <div class="catalog__foot">
            <?php if ($progress > 0): ?>
              <div class="catalog__progress">
                <span class="bar" aria-hidden="true"><span style="width: <?= $progress ?>%"></span></span>
                <small><?= e(t('catalog.progress', ['n' => $progress])) ?></small>
              </div>
            <?php endif; ?>
            <?php if ($access): ?>
              <a class="btn btn-sm <?= $progress > 0 ? 'btn-grad' : 'btn-ghost' ?>" href="<?= e($open) ?>">
                <?= e(t($progress > 0 ? 'catalog.continue' : 'catalog.start')) ?>
                <span class="visually-hidden">: <?= e(tr($c['title'])) ?></span>
              </a>
            <?php else: ?>
              <div class="enroll-actions"><?= enroll_action_html($c, 'btn-sm btn-grad') ?></div>
            <?php endif; ?>
          </div>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
<?php });
