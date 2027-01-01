<?php
/**
 * Exercises tab: plugin.php?id=exercises
 * The course's exercises with the user's result. Teachers (exercises.manage) also see drafts, results and "New exercise".
 * @var array $plugin
 */
require_once APP_ROOT . '/includes/course.php';

$user    = require_login();
$course  = require_course();
$manage  = can('exercises.manage');
$list    = exercises_list($course['slug'], (int) $user['id'], $manage);
$lessons = array_column(course_lessons($course), 'title', 'id');
$public  = array_filter($list, fn($x) => (int) $x['published']);
$done    = count(array_filter($public, fn($x) => $x['passed']));

render_page([
    'title'      => 'exercises.title',
    'active_tab' => 'exercises.exercises',
    'styles'     => [plugin_asset('exercises', 'exercises.css')],
    'actions'    => $manage ? fn() => print '<a class="btn btn-grad btn-sm" href="' . e(plugin_url('exercises', 'edit')) . '"><i class="bi bi-plus-lg" aria-hidden="true"></i> '
                    . e(t('exercises.new')) . '</a>' : null,
], function () use ($list, $lessons, $public, $done, $manage) { ?>
  <p class="text-body-secondary"><?= e(t('exercises.intro')) ?></p>

  <?php if ($public): ?>
    <div class="panel panel__body ex-progress mb-3">
      <div class="bar-row"><span><?= e(t('exercises.progress', ['n' => $done, 't' => count($public)])) ?></span>
        <div class="bar"><span style="width: <?= (int) round($done / count($public) * 100) ?>%"></span></div></div>
    </div>
  <?php endif; ?>

  <?php if (!$list): ?>
    <div class="panel empty">
      <span class="empty__icon"><i class="bi bi-code-square" aria-hidden="true"></i></span>
      <h2><?= e(t('exercises.none_title')) ?></h2>
      <p><?= e(t($manage ? 'exercises.none_teacher' : 'exercises.none')) ?></p>
    </div>
  <?php else: ?>
    <div class="ex-grid">
      <?php foreach ($list as $x): $state = $x['passed'] ? 'done' : ($x['best'] !== null ? 'tried' : 'new'); ?>
        <article class="panel ex-card ex-card--<?= $state ?>">
          <div class="ex-card__top">
            <span class="ex-lang ex-lang--<?= e($x['lang']) ?>"><?= e(exercises_lang_label($x['lang'])) ?></span>
            <?php if ((int) $x['exam']): ?><span class="ex-lang ex-lang--exam"><i class="bi bi-shield-lock" aria-hidden="true"></i> <?= e(t('exercises.exam')) ?></span><?php endif; ?>
            <?php if (!(int) $x['published']): ?><span class="status status--warn"><i class="bi bi-eye-slash" aria-hidden="true"></i><?= e(t('exercises.draft')) ?></span><?php endif; ?>
            <?php if ($state === 'done'): ?><span class="status status--ok ms-auto"><i class="bi bi-check-circle" aria-hidden="true"></i><?= e(t('exercises.done')) ?></span>
            <?php elseif ($state === 'tried'): ?><span class="status status--warn ms-auto"><i class="bi bi-hourglass-split" aria-hidden="true"></i><?= e(t('exercises.best', ['n' => (int) $x['best']])) ?></span><?php endif; ?>
          </div>
          <h2 class="ex-card__title"><a class="stretched-link" href="<?= e(plugin_url('exercises', 'exercise', ['x' => $x['id']])) ?>"><?= e($x['title']) ?></a></h2>
          <p class="ex-card__meta">
            <?php if ($x['lesson_id'] && isset($lessons[$x['lesson_id']])): ?><span><i class="bi bi-play-circle" aria-hidden="true"></i> <?= e(tr($lessons[$x['lesson_id']])) ?></span><?php endif; ?>
            <span><i class="bi bi-people" aria-hidden="true"></i> <?= e(t('exercises.solvers', ['n' => (int) $x['solvers']])) ?></span>
          </p>
          <?php if ($manage): ?>
            <div class="ex-card__tools">
              <a class="btn btn-ghost btn-sm" href="<?= e(plugin_url('exercises', 'results', ['x' => $x['id']])) ?>"><i class="bi bi-table" aria-hidden="true"></i> <?= e(t('exercises.results')) ?></a>
              <a class="btn btn-ghost btn-sm" href="<?= e(plugin_url('exercises', 'edit', ['x' => $x['id']])) ?>"><i class="bi bi-pencil" aria-hidden="true"></i> <?= e(t('exercises.edit')) ?></a>
            </div>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <p class="small text-body-secondary mt-3"><i class="bi bi-shield-check" aria-hidden="true"></i> <?= e(t('exercises.practice_note')) ?></p>
<?php });
