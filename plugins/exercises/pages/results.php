<?php
/**
 * Results of one exercise (exercises.manage): plugin.php?id=exercises&page=results&x=ID
 * Each enrolled student: tries, best result, passed, last submission and their last code (shown as text, never run).
 * Exam mode adds the student's explanation and the signals (time, blocked pastes, times away, characters typed).
 * @var array $plugin
 */
require_once APP_ROOT . '/includes/course.php';

require_login();
$course = require_course();
$ex     = exercises_find((int) ($_GET['x'] ?? 0), $course['slug'], true);
if (!$ex) {
    redirect(plugin_url('exercises'));
}
$rows   = can('exercises.manage') ? exercises_results($ex) : [];
$passed = count(array_filter($rows, fn($r) => $r['passed']));
$tried  = count(array_filter($rows, fn($r) => $r['tries']));
$exam   = (int) $ex['exam'];
$live   = $exam && $rows ? exercises_exam_all((int) $ex['id']) : [];

/** Signals as small labels; the ones worth a look are highlighted. */
$signals = function (array $s, ?string $code): string {
    $chip = fn(bool $warn, string $icon, string $text) => '<span class="ex-signal' . ($warn ? ' is-warn' : '') . '"><i class="bi ' . $icon . '" aria-hidden="true"></i> ' . e($text) . '</span>';
    $time = (int) $s['seconds'];
    $html = $chip($code !== null && $time < 60, 'bi-stopwatch', t('exercises.sig_time', ['m' => intdiv($time, 60), 's' => $time % 60]))
          . $chip($s['pastes'] > 0, 'bi-clipboard-x', t('exercises.sig_pastes', ['n' => (int) $s['pastes']]))
          . $chip($s['leaves'] > 2, 'bi-box-arrow-up-right', t('exercises.sig_leaves', ['n' => (int) $s['leaves']]));
    if ($code !== null) {
        $new  = max(0, mb_strlen($code) - (int) ($s['starter'] ?? 0));
        $html .= $chip($new > 20 && $s['typed'] < $new * 0.6, 'bi-keyboard', t('exercises.sig_typed', ['n' => (int) $s['typed'], 't' => mb_strlen($code)]));
    }
    return '<div class="ex-signals">' . $html . '</div>';
};

render_page([
    'title'      => 'exercises.results',
    'active_tab' => 'exercises.exercises',
    'permission' => 'exercises.manage',
    'styles'     => [plugin_asset('exercises', 'exercises.css')],
    'actions'    => fn() => print '<a class="btn btn-sm btn-ghost" href="' . e(plugin_url('exercises', 'edit', ['x' => $ex['id']])) . '"><i class="bi bi-pencil me-1" aria-hidden="true"></i>' . e(t('exercises.edit')) . '</a>',
], function () use ($ex, $rows, $passed, $tried, $exam, $live, $signals) { ?>
  <nav class="mb-3"><a href="<?= e(plugin_url('exercises', 'exercise', ['x' => $ex['id']])) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> <?= e($ex['title']) ?></a></nav>

  <div class="ex-stats mb-3">
    <div class="ex-stat"><strong><?= count($rows) ?></strong><span><?= e(t('exercises.st_students')) ?></span></div>
    <div class="ex-stat"><strong><?= $tried ?></strong><span><?= e(t('exercises.st_tried')) ?></span></div>
    <div class="ex-stat"><strong><?= $passed ?></strong><span><?= e(t('exercises.st_passed')) ?></span></div>
  </div>

  <?php if ($exam): ?>
    <p class="small text-body-secondary"><i class="bi bi-info-circle" aria-hidden="true"></i> <?= e(t('exercises.sig_note')) ?></p>
  <?php endif; ?>

  <?php if (!$rows): ?>
    <div class="panel empty"><span class="empty__icon"><i class="bi bi-people" aria-hidden="true"></i></span>
      <h2><?= e(t('exercises.no_students')) ?></h2></div>
  <?php else: ?>
    <div class="panel table-responsive position-relative">
      <table class="table ex-table mb-0">
        <thead><tr>
          <th scope="col"><?= e(t('exercises.col_student')) ?></th>
          <th scope="col" class="text-end"><?= e(t('exercises.col_tries')) ?></th>
          <th scope="col" class="text-end"><?= e(t('exercises.col_best')) ?></th>
          <th scope="col"><?= e(t('exercises.col_state')) ?></th>
          <th scope="col"><?= e(t('exercises.col_last')) ?></th>
        </tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <th scope="row" class="fw-normal"><?= e($r['name']) ?><br><small class="text-body-secondary"><?= e($r['email']) ?></small></th>
              <td class="text-end mono"><?= (int) $r['tries'] ?></td>
              <td class="text-end mono text-nowrap"><?= $r['best'] === null ? '—' : (int) $r['best'] . '%' ?></td>
              <td><?php if ($r['passed']): ?><span class="status status--ok"><i class="bi bi-check-circle" aria-hidden="true"></i><?= e(t('exercises.done')) ?></span>
                  <?php elseif ($r['tries']): ?><span class="status status--warn"><i class="bi bi-hourglass-split" aria-hidden="true"></i><?= e(t('exercises.st_trying')) ?></span>
                  <?php else: ?><span class="text-body-secondary"><?= e(t('exercises.st_none')) ?></span><?php endif; ?></td>
              <td>
                <?php if ($r['code'] !== null): ?>
                  <details class="ex-last">
                    <summary><span class="text-nowrap"><?= e(fmt_date(new DateTimeImmutable($r['last_at'])) . ' ' . substr($r['last_at'], 11, 5)) ?></span></summary>
                    <pre class="ex-pre"><code><?= e($r['code']) ?></code></pre>
                  </details>
                <?php else: ?>—<?php endif; ?>
                <?php if ($exam && $r['signals']): ?>
                  <?= $signals(json_decode($r['signals'], true), $r['code']) ?>
                <?php elseif ($exam && isset($live[$r['id']])): ?>
                  <?= $signals($live[$r['id']], null) ?>
                <?php endif; ?>
                <?php if ($r['explanation'] !== null): ?>
                  <p class="ex-said"><strong><?= e(t('exercises.explanation')) ?>:</strong> <?= nl2br(e($r['explanation']), false) ?></p>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
  <p class="small text-body-secondary mt-3"><i class="bi bi-shield-check" aria-hidden="true"></i> <?= e(t('exercises.practice_note')) ?></p>
<?php });
