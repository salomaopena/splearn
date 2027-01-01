<?php
/**
 * Gradebook of the current course (permission "grades.manage"): best score of each enrolled student in each quiz,
 * the course grade (average of the quizzes, a quiz not taken counts 0) and whether it reaches the certificate minimum.
 *   ?export=csv   downloads the gradebook (Excel-friendly CSV)
 */
require __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/reports.php';

require_login();
$course   = require_course();
$slug     = $course['slug'];
$quizzes  = course_quizzes($course);
$allowed  = can('grades.manage');
$students = $allowed ? report_students($slug, array_column(course_lessons($course), 'id')) : [];
$book     = $allowed ? quiz_gradebook($slug) : [];
$min      = quiz_certificate_grade($course);

$rows = [];
foreach ($students as $s) {
    $res    = $book[$s['id']] ?? [];
    $rows[] = $s + ['res' => $res, 'grade' => quiz_course_grade($course, (int) $s['id'], $res) ?? 0.0];
}
usort($rows, fn($a, $b) => strcasecmp($a['name'], $b['name']));

/* ---------- CSV export ---------- */
if (($_GET['export'] ?? '') === 'csv' && $allowed && $quizzes) {
    $cell = fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;   // no spreadsheet formulas
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="grades-' . $slug . '-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_map($cell, [t('report.csv_name'), t('report.csv_email'), ...array_map(fn($q) => tr($q['title']), $quizzes), t('grades.col_grade')]), ';', '"', '');
    foreach ($rows as $r) {
        $scores = array_map(fn($q) => isset($r['res'][$q['id']]) ? fmt_number($r['res'][$q['id']]['best']) : '', $quizzes);
        fputcsv($out, array_map($cell, [$r['name'], $r['email'], ...$scores, fmt_number($r['grade'])]), ';', '"', '');
    }
    exit;
}

/* Per quiz: how many took it, how many passed, average of those who took it. */
$stats = [];
foreach ($quizzes as $q) {
    $taken = array_filter(array_map(fn($r) => $r['res'][$q['id']] ?? null, $rows));
    $stats[$q['id']] = [
        'taken'  => count($taken),
        'passed' => count(array_filter($taken, fn($x) => $x['passed'])),
        'avg'    => $taken ? round(array_sum(array_column($taken, 'best')) / count($taken), 1) : null,
    ];
}

render_page([
    'title'      => 'tab.grades',
    'active_tab' => 'grades',
    'permission' => 'grades.manage',
    'actions'    => function () use ($quizzes, $rows) { ?>
        <a class="btn btn-sm btn-ghost" href="<?= e(url('pages/quizzes.php')) ?>"><i class="bi bi-patch-question me-1" aria-hidden="true"></i><?= e(t('tab.quizzes')) ?></a>
        <?php if ($quizzes && $rows): ?>
          <a class="btn btn-sm btn-grad" href="<?= e(url('pages/grades.php?export=csv')) ?>"><i class="bi bi-download me-1" aria-hidden="true"></i><?= e(t('progress.export')) ?></a>
        <?php endif; ?>
    <?php },
], function () use ($course, $quizzes, $rows, $stats, $min) {
    if (!$quizzes): ?>
      <div class="panel empty">
        <span class="empty__icon"><i class="bi bi-journal-check" aria-hidden="true"></i></span>
        <h2><?= e(t('quiz.none_title')) ?></h2>
        <p><?= e(t('quiz.none_staff')) ?></p>
        <?php if (can('course.edit')): ?>
          <p><a class="btn btn-grad" href="<?= e(url('pages/course-edit.php?course=' . urlencode($course['slug']) . '#ed-modules')) ?>"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i><?= e(t('tab.settings')) ?></a></p>
        <?php endif; ?>
      </div>
    <?php return; endif;
    if (!$rows): ?>
      <div class="panel empty">
        <span class="empty__icon"><i class="bi bi-people" aria-hidden="true"></i></span>
        <h2><?= e(t('report.empty_title')) ?></h2>
        <p><?= e(t('report.empty_text')) ?></p>
      </div>
    <?php return; endif; ?>

    <p class="text-body-secondary grades-intro">
      <?= e(t('grades.intro')) ?>
      <?php if ($min !== null): ?><strong><?= e(t('quiz.cert_min', ['min' => fmt_number($min)])) ?></strong><?php endif; ?>
    </p>

    <div class="panel table-scroll" tabindex="0" role="region" aria-label="<?= e(t('tab.grades')) ?>">
      <table class="grade-table">
        <thead>
          <tr>
            <th scope="col"><?= e(t('report.csv_name')) ?></th>
            <?php foreach ($quizzes as $q): ?>
              <th scope="col" class="num"><span class="grade-table__module"><?= e(t('editor.module_n', ['n' => $q['module'] + 1])) ?></span><?= e(tr($q['title'])) ?></th>
            <?php endforeach; ?>
            <th scope="col" class="num"><?= e(t('grades.col_grade')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <th scope="row"><span class="grade-table__who"><?= user_avatar((int) $r['id'], $r['name']) ?><span><?= e($r['name']) ?><small><?= e($r['email']) ?></small></span></span></th>
              <?php foreach ($quizzes as $q): $x = $r['res'][$q['id']] ?? null; ?>
                <td class="num">
                  <?php if ($x): ?>
                    <span class="grade grade--<?= $x['passed'] ? 'ok' : 'warn' ?>"><?= e(fmt_number($x['best'])) ?>%</span>
                    <small><?= e(t('grades.attempts', ['n' => $x['count']])) ?></small>
                  <?php else: ?>
                    <span class="grade grade--none" title="<?= e(t('quiz.status_new')) ?>">—</span>
                  <?php endif; ?>
                </td>
              <?php endforeach; ?>
              <td class="num">
                <strong class="grade<?= $min !== null ? ($r['grade'] >= $min ? ' grade--ok' : ' grade--warn') : '' ?>"><?= e(fmt_number($r['grade'])) ?>%</strong>
                <?php if ($r['cert'] && !$r['cert_revoked']): ?><small><i class="bi bi-award" aria-hidden="true"></i> <?= e(t('grades.has_cert')) ?></small><?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr>
            <th scope="row"><?= e(t('grades.summary')) ?></th>
            <?php foreach ($quizzes as $q): $st = $stats[$q['id']]; ?>
              <td class="num">
                <span><?= $st['avg'] === null ? '—' : e(fmt_number($st['avg'])) . '%' ?></span>
                <small><?= e(t('grades.passed_of', ['passed' => $st['passed'], 'taken' => $st['taken']])) ?></small>
              </td>
            <?php endforeach; ?>
            <td class="num"><span><?= e(fmt_number(round(array_sum(array_column($rows, 'grade')) / count($rows), 1))) ?>%</span></td>
          </tr>
        </tfoot>
      </table>
    </div>
<?php });
