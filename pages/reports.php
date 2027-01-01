<?php
/**
 * Course reports (permission "reports.view"): real data of the current course.
 *   ?sec=summary | risk | progress | lessons | activity | certificates
 *   POST action=remind:<user id> (sec=risk): sends the student a reminder (notification + e-mail), once a day
 *   ?period=all (20 weeks) | 3m (13 weeks) | 1m (4 weeks)
 *   ?sec=progress&export=csv   downloads the students' progress (Excel-friendly CSV)
 * Only students with an active enrollment count (includes/enrollment.php). Data: includes/reports.php.
 */
require __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/reports.php';
require_once __DIR__ . '/../includes/risk.php';

require_login();
$course = require_course();
$slug   = $course['slug'];

$sections = array_column(config('menus')['sidebars']['reports'], 'id');
$sec      = in_array($_GET['sec'] ?? '', $sections, true) ? $_GET['sec'] : 'summary';
$periods  = ['all' => 20, '3m' => 13, '1m' => 4];
$period   = array_key_exists($_GET['period'] ?? '', $periods) ? $_GET['period'] : 'all';
$weeks    = report_weeks($periods[$period]);

$lessons   = course_lessons($course);
$lessonIds = array_column($lessons, 'id');
$total     = count($lessonIds);
$students  = can('reports.view') ? report_students($slug, $lessonIds) : [];
$weekly    = can('reports.view') ? report_weekly($slug, $weeks) : [];
$n         = count($students);
$risk      = can('reports.view') ? risk_assess($course, $students, quiz_gradebook($slug)) : [];

/* ---------- Reminder to a student at risk ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && can('reports.view')) {
    $back = url('pages/reports.php?sec=risk');
    $uid  = (int) preg_replace('/^remind:/', '', (string) ($_POST['action'] ?? ''));
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
    } elseif (!in_array($uid, array_map('intval', array_column($students, 'id')), true)) {
        flash('danger', t('admin.invalid'));
    } elseif (risk_reminded_today($uid, $slug)) {
        flash('warning', t('risk.already_reminded'));
    } else {
        notify($uid, 'reminder', ['course' => $slug, 'teacher' => current_user()['name']], 'pages/overview.php?course=' . rawurlencode($slug));
        flash('success', t('risk.reminded', ['name' => notify_user_name($uid)]));
    }
    redirect($back);
}

/* ---------- CSV export ---------- */
if (($_GET['export'] ?? '') === 'csv' && can('reports.view')) {
    $cell = fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;   // no spreadsheet formulas
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="progress-' . $slug . '-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_map('t', ['report.csv_name', 'report.csv_email', 'participants.col_since', 'report.csv_done',
        'participants.col_progress', 'report.csv_minutes', 'admin.col_last', 'cert.code']), ';', '"', '');
    foreach ($students as $s) {
        fputcsv($out, array_map($cell, [$s['name'], $s['email'], substr($s['enrolled_at'], 0, 10), "{$s['done']}/$total",
            $s['progress'] . '%', (int) round($s['seconds'] / 60), $s['last_at'] ? substr($s['last_at'], 0, 10) : '',
            $s['cert'] && !$s['cert_revoked'] ? certificate_code_format($s['cert']) : '']), ';', '"', '');
    }
    exit;
}

/* ---------- Figures shared by the sections ---------- */
$avg        = $n ? (int) round(array_sum(array_column($students, 'progress')) / $n) : 0;
$finished   = count(array_filter($students, fn($s) => $total && $s['done'] >= $total));
$active7    = count(array_filter($students, fn($s) => ($d = report_days_since($s['last_at'])) !== null && $d <= 7));
$idle14     = count(array_filter($students, fn($s) => ($d = report_days_since($s['last_at'])) === null || $d > 14));
$certCount  = count(array_filter($students, fn($s) => $s['cert'] && !$s['cert_revoked']));
$minutesAll = (int) round(array_sum(array_column($students, 'seconds')) / 60);
$fmtDay     = fn(?string $d) => $d ? fmt_date(new DateTimeImmutable($d)) : t('report.never');
$status     = fn(array $s) => $s['progress'] >= 70 ? 'ok' : ($s['progress'] >= 40 ? 'warn' : 'danger');

$kpis = [
    ['label' => 'report.k_students', 'icon' => 'bi-people',          'value' => fmt_number($n),           'note' => t('report.k_active7', ['n' => $active7])],
    ['label' => 'report.k_avg',      'icon' => 'bi-graph-up',        'value' => $avg . '%',               'note' => t('report.k_minutes', ['n' => fmt_number($minutesAll)])],
    ['label' => 'report.k_finished', 'icon' => 'bi-check2-circle',   'value' => fmt_number($finished),    'note' => t('report.k_certs', ['n' => $certCount])],
    ['label' => 'report.k_idle',     'icon' => 'bi-hourglass-split', 'value' => fmt_number($idle14),      'note' => t('report.k_idle_note'), 'warn' => $idle14 > 0],
];

/* Lessons: completion and drop-off (where students stop). */
$byLesson = report_lessons($slug);
$dropOff  = [];
foreach ($lessons as $l) {
    $st = $byLesson[$l['id']] ?? ['started' => 0, 'done' => 0];
    if ($st['started'] - $st['done'] > 0) {
        $dropOff[] = $l + $st + ['stuck' => $st['started'] - $st['done']];
    }
}
usort($dropOff, fn($a, $b) => $b['stuck'] <=> $a['stuck']);

/* Progress section: sorting. */
$sort = in_array($_GET['sort'] ?? '', ['progress', 'name', 'last'], true) ? $_GET['sort'] : 'progress';
usort($students, match ($sort) {
    'name'  => fn($a, $b) => strcoll($a['name'], $b['name']),
    'last'  => fn($a, $b) => strcmp((string) $b['last_at'], (string) $a['last_at']),
    default => fn($a, $b) => [$b['progress'], (string) $b['last_at']] <=> [$a['progress'], (string) $a['last_at']],
});

$chartData = [
    'labels' => $weeks,
    'charts' => [
        'activity' => [
            ['name' => t('report.s_active'),    'values' => $weekly['active'] ?? [],    'color' => '--primary'],
            ['name' => t('report.s_completed'), 'values' => $weekly['completed'] ?? [], 'color' => '--accent'],
        ],
        'minutes' => [
            ['name' => t('report.s_minutes'), 'values' => $weekly['minutes'] ?? [], 'color' => '--primary'],
        ],
    ],
    'sparks' => array_map(fn($s) => $weekly['students'][$s['id']] ?? array_fill(0, count($weeks), 0), $students),
];

/* ---------- Page ---------- */
render_page([
    'title'       => 'side.' . $sec,
    'active_tab'  => 'reports',
    'permission'  => 'reports.view',
    'sidebar'     => 'reports',
    'active_side' => $sec,
    'styles'      => ['assets/css/admin.css'],
    'scripts'     => in_array($sec, ['summary', 'progress', 'activity'], true) && $n
        ? ['https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js', 'assets/js/reports.js'] : [],
    'actions'     => function () use ($periods, $period, $sec) { ?>
        <?php if (in_array($sec, ['summary', 'progress', 'activity'], true)): ?>
        <div class="dropdown">
          <button class="btn btn-sm btn-ghost dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <span class="text-body-secondary"><?= e(t('period.label')) ?>:</span> <?= e(t('period.' . $period)) ?>
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <?php foreach (array_keys($periods) as $key): ?>
              <li><a class="dropdown-item<?= $key === $period ? ' active' : '' ?>" href="<?= e(current_url_with(['period' => $key])) ?>"><?= e(t('period.' . $key)) ?></a></li>
            <?php endforeach; ?>
          </ul>
        </div>
        <?php endif; ?>
        <a class="btn btn-sm btn-grad" href="<?= e(url('pages/reports.php?sec=progress&export=csv')) ?>"><i class="bi bi-download me-1" aria-hidden="true"></i><?= e(t('progress.export')) ?></a>
    <?php },
], function () use ($sec, $course, $students, $weeks, $kpis, $chartData, $total, $n, $lessons, $byLesson, $dropOff, $sort, $fmtDay, $status, $risk) {

    if (!$n && $sec !== 'certificates') { ?>
        <div class="panel empty">
          <span class="empty__icon"><i class="bi bi-people" aria-hidden="true"></i></span>
          <h2><?= e(t('report.no_students_title')) ?></h2>
          <p><?= e(t('report.no_students_text')) ?></p>
          <?php if (can('participants.view')): ?><p class="mt-3"><a class="btn btn-ghost" href="<?= e(url('pages/participants.php')) ?>"><?= e(t('tab.participants')) ?></a></p><?php endif; ?>
        </div>
    <?php return; }

    $sub = function () use ($weeks, $course) { ?>
        <p class="page-sub"><?= e(t('report.subtitle', [
            'course' => tr($course['title']),
            'from'   => fmt_date(new DateTimeImmutable($weeks[0])),
            'to'     => fmt_date(new DateTimeImmutable('today')),
        ])) ?></p>
    <?php };
    $chart = function (string $id, string $title) { ?>
        <section class="panel mb-3">
          <div class="panel__head"><h2 class="panel__title"><?= e($title) ?></h2></div>
          <div class="panel__body"><div class="chart-box"><canvas data-chart="<?= e($id) ?>" role="img" aria-label="<?= e($title) ?>"></canvas></div></div>
        </section>
    <?php };

    /* ===== Summary ===== */
    if ($sec === 'summary'):
        $sub(); ?>
        <div class="row g-3 mb-3">
          <?php foreach ($kpis as $kpi): ?>
            <div class="col-6 col-xl-3">
              <div class="panel kpi">
                <div class="kpi__label"><i class="bi <?= e($kpi['icon']) ?>" aria-hidden="true"></i><?= e(t($kpi['label'])) ?></div>
                <div class="kpi__value<?= !empty($kpi['warn']) ? ' text-warning' : '' ?>"><?= e($kpi['value']) ?></div>
                <div class="kpi__note"><?= e($kpi['note']) ?></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <?php $chart('activity', t('report.chart_activity')); ?>
        <div class="row g-3">
          <div class="col-lg-6">
            <section class="panel h-100">
              <div class="panel__head"><h2 class="panel__title"><?= e(t('report.stuck_title')) ?></h2><a href="<?= e(url('pages/reports.php?sec=lessons')) ?>"><?= e(t('report.see_all')) ?></a></div>
              <?php if (!$dropOff): ?>
                <p class="panel__body text-body-secondary mb-0"><?= e(t('report.stuck_none')) ?></p>
              <?php else: ?>
                <ul class="task-list">
                  <?php foreach (array_slice($dropOff, 0, 4) as $l): ?>
                    <li><i class="bi bi-sign-stop" aria-hidden="true"></i><div>
                      <strong><?= e($l['module'] . '.' . $l['number'] . ' · ' . tr($l['title'])) ?></strong>
                      <small><?= e(t('report.stuck_n', ['n' => $l['stuck'], 'started' => $l['started']])) ?></small>
                    </div></li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </section>
          </div>
          <div class="col-lg-6">
            <section class="panel h-100">
              <div class="panel__head"><h2 class="panel__title"><?= e(t('risk.title')) ?> <?php if ($risk): ?><span class="counter"><?= count($risk) ?></span><?php endif; ?></h2><a href="<?= e(url('pages/reports.php?sec=risk')) ?>"><?= e(t('report.see_all')) ?></a></div>
              <?php if (!$risk): ?>
                <p class="panel__body text-body-secondary mb-0"><?= e(t('risk.none')) ?></p>
              <?php else: ?>
                <ul class="task-list">
                  <?php foreach (array_slice($risk, 0, 4) as $s): ?>
                    <li><?= user_avatar((int) $s['id'], $s['name']) ?><div>
                      <strong><?= e($s['name']) ?> <span class="risk-tag risk-tag--<?= e($s['level']) ?>"><?= e(t('risk.level_' . $s['level'])) ?></span></strong>
                      <small><?= e(t($s['reasons'][0][0], $s['reasons'][0][1])) ?></small>
                    </div></li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </section>
          </div>
        </div>

    <?php /* ===== Students at risk ===== */
    elseif ($sec === 'risk'): ?>
        <p class="page-sub"><?= e(t('risk.intro')) ?></p>
        <?php if (!$risk): ?>
          <div class="panel empty">
            <span class="empty__icon"><i class="bi bi-emoji-smile" aria-hidden="true"></i></span>
            <h2><?= e(t('risk.none_title')) ?></h2>
            <p><?= e(t('risk.none')) ?></p>
          </div>
        <?php else: ?>
          <ul class="risk-list">
            <?php foreach ($risk as $s): $reminded = risk_reminded_today((int) $s['id'], $course['slug']); ?>
              <li class="panel risk-card risk-card--<?= e($s['level']) ?>">
                <div class="risk-card__who">
                  <?= user_avatar((int) $s['id'], $s['name']) ?>
                  <div>
                    <strong><?= e($s['name']) ?></strong>
                    <small><?= e($s['email']) ?> · <?= e(t('report.idle_line', ['date' => $fmtDay($s['last_at']), 'p' => $s['progress']])) ?></small>
                  </div>
                  <span class="risk-tag risk-tag--<?= e($s['level']) ?>"><?= e(t('risk.level_' . $s['level'])) ?></span>
                </div>
                <ul class="risk-card__reasons">
                  <?php foreach ($s['reasons'] as [$key, $params]): ?><li><?= e(t($key, $params)) ?></li><?php endforeach; ?>
                </ul>
                <form method="post" class="risk-card__actions">
                  <?= csrf_field() ?>
                  <button class="btn btn-sm btn-ghost" name="action" value="remind:<?= (int) $s['id'] ?>"<?= $reminded ? ' disabled' : '' ?>>
                    <i class="bi <?= $reminded ? 'bi-check2' : 'bi-send' ?> me-1" aria-hidden="true"></i><?= e(t($reminded ? 'risk.reminded_today' : 'risk.remind')) ?><span class="visually-hidden">: <?= e($s['name']) ?></span>
                  </button>
                  <a class="btn btn-sm btn-ghost" href="mailto:<?= e(rawurlencode($s['email'])) ?>"><i class="bi bi-envelope me-1" aria-hidden="true"></i><?= e(t('risk.write')) ?></a>
                </form>
              </li>
            <?php endforeach; ?>
          </ul>
          <p class="text-body-secondary mt-3"><i class="bi bi-info-circle me-1" aria-hidden="true"></i><?= e(t('risk.rules')) ?></p>
        <?php endif; ?>

    <?php /* ===== Students' progress ===== */
    elseif ($sec === 'progress'):
        $sub(); ?>
        <div class="admin-filter report-sort" role="group" aria-label="<?= e(t('report.sort')) ?>">
          <span class="text-body-secondary"><?= e(t('report.sort')) ?>:</span>
          <?php foreach (['progress', 'name', 'last'] as $key): ?>
            <a class="btn btn-sm <?= $key === $sort ? 'btn-grad' : 'btn-ghost' ?>" href="<?= e(current_url_with(['sort' => $key])) ?>"<?= $key === $sort ? ' aria-current="true"' : '' ?>><?= e(t('report.sort_' . $key)) ?></a>
          <?php endforeach; ?>
        </div>
        <div class="row g-3">
          <?php foreach ($students as $i => $s): ?>
            <div class="col-md-6 col-xxl-4">
              <article class="panel student">
                <div class="student__top">
                  <?= user_avatar((int) $s['id'], $s['name'], 'avatar--lg') ?>
                  <div class="student__who">
                    <div class="student__name"><?= e($s['name']) ?></div>
                    <div class="student__meta"><?= e(t('progress.last', ['date' => $fmtDay($s['last_at'])])) ?></div>
                  </div>
                  <?php if ($sort === 'progress'): ?><span class="student__rank">#<?= $i + 1 ?></span><?php endif; ?>
                </div>
                <div class="bar-row" aria-label="<?= e(t('progress.course')) ?>">
                  <div class="bar"><span style="width: <?= (int) $s['progress'] ?>%"></span></div>
                  <span><?= (int) $s['progress'] ?>%</span>
                </div>
                <div class="student__stats">
                  <span><i class="bi bi-play-btn" aria-hidden="true"></i><?= e(t('progress.lessons', ['done' => $s['done'], 'total' => $total])) ?></span>
                  <span><i class="bi bi-clock" aria-hidden="true"></i><?= e(t('report.minutes', ['n' => fmt_number((int) round($s['seconds'] / 60))])) ?></span>
                  <?php if ($s['cert'] && !$s['cert_revoked']): ?>
                    <span class="status status--ok"><i class="bi bi-award" aria-hidden="true"></i><?= e(t('cert.tag')) ?></span>
                  <?php else: ?>
                    <span class="status status--<?= e($status($s)) ?>"><i class="bi bi-circle-fill" style="font-size:.45rem;color:inherit" aria-hidden="true"></i><?= (int) $s['progress'] ?>%</span>
                  <?php endif; ?>
                </div>
                <div class="spark" title="<?= e(t('report.spark')) ?>"><canvas data-spark="<?= $i ?>" aria-hidden="true"></canvas></div>
              </article>
            </div>
          <?php endforeach; ?>
        </div>

    <?php /* ===== Lessons: completion and where students stop ===== */
    elseif ($sec === 'lessons'): ?>
        <p class="page-sub"><?= e(t('report.lessons_intro', ['n' => $n])) ?></p>
        <?php foreach ($course['modules'] as $m => $module): ?>
          <section class="panel mb-3">
            <div class="panel__head"><h2 class="panel__title"><?= e(t('editor.module_n', ['n' => $m + 1]) . ' · ' . tr($module['title'])) ?></h2></div>
            <ul class="lesson-stats">
              <?php foreach ($module['lessons'] as $k => $l):
                $st   = $byLesson[$l['id']] ?? ['started' => 0, 'done' => 0];
                $pct  = (int) round($st['done'] / max(1, $n) * 100);
                $stuck = $st['started'] - $st['done']; ?>
                <li>
                  <span class="lesson-stats__num"><?= ($m + 1) . '.' . ($k + 1) ?></span>
                  <span class="lesson-stats__title"><?= e(tr($l['title'])) ?></span>
                  <span class="lesson-stats__bar bar" aria-hidden="true"><span style="width: <?= $pct ?>%"></span></span>
                  <span class="lesson-stats__nums">
                    <?= e(t('report.lesson_line', ['done' => $st['done'], 'n' => $n, 'p' => $pct])) ?>
                    <?php if ($stuck > 0): ?><span class="tag tag--warn" title="<?= e(t('report.stuck_n', ['n' => $stuck, 'started' => $st['started']])) ?>"><i class="bi bi-sign-stop" aria-hidden="true"></i> <?= $stuck ?></span><?php endif; ?>
                  </span>
                </li>
              <?php endforeach; ?>
            </ul>
          </section>
        <?php endforeach; ?>

    <?php /* ===== Weekly activity ===== */
    elseif ($sec === 'activity'):
        $sub();
        $chart('activity', t('report.chart_activity'));
        $chart('minutes', t('report.chart_minutes'));

    /* ===== Certificates issued ===== */
    else:
        $certs = report_certificates($course['slug']); ?>
        <?php if (!$certs): ?>
          <div class="panel empty">
            <span class="empty__icon"><i class="bi bi-award" aria-hidden="true"></i></span>
            <h2><?= e(t('report.certs_none_title')) ?></h2>
            <p><?= e(course_has_certificate($course) ? t('report.certs_none_text') : t('cert.err_disabled')) ?></p>
          </div>
        <?php else: ?>
          <div class="panel user-table" role="table" aria-label="<?= e(t('side.certificates')) ?>">
            <div class="user-row user-row--head report-certs" role="row">
              <span role="columnheader"><?= e(t('report.csv_name')) ?></span>
              <span role="columnheader"><?= e(t('cert.s_date')) ?></span>
              <span role="columnheader"><?= e(t('cert.code')) ?></span>
              <span role="columnheader"><?= e(t('admin.col_status')) ?></span>
            </div>
            <?php foreach ($certs as $c): ?>
              <div class="user-row report-certs" role="row">
                <span class="user-cell user-cell--who" role="cell"><?= user_avatar((int) $c['user_id'], $c['student_name']) ?><strong><?= e($c['student_name']) ?></strong></span>
                <span class="user-cell" role="cell"><span class="user-cell__label"><?= e(t('cert.s_date')) ?></span><?= e(fmt_date(new DateTimeImmutable($c['issued_at']))) ?></span>
                <span class="user-cell" role="cell"><span class="user-cell__label"><?= e(t('cert.code')) ?></span><a href="<?= e(certificate_url($c)) ?>"><code><?= e(certificate_code_format($c['code'])) ?></code></a></span>
                <span class="user-cell" role="cell"><span class="user-cell__label"><?= e(t('admin.col_status')) ?></span>
                  <span class="status status--<?= $c['revoked_at'] ? 'danger' : 'ok' ?>"><?= e(t($c['revoked_at'] ? 'cert.revoked_tag' : 'report.cert_valid')) ?></span></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if (in_array($sec, ['summary', 'progress', 'activity'], true)): ?>
      <script type="application/json" id="reportData"><?= json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
    <?php endif; ?>
<?php });
