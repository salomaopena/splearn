<?php
/**
 * One exercise: plugin.php?id=exercises&page=exercise&x=ID
 * Statement, editor, "Run" (tests in the browser) and "Submit" (the same run, then the code and the results are saved).
 * POST with a JSON body {csrf, code, results} → JSON {passed, score, first, solution?}.
 * Exam mode: a form starts the clock first; {csrf, seen:{pastes,leaves,typed}} reports activity; a submission also
 * carries {explanation, seen}, and the solution is never sent.
 * @var array $plugin
 */
require_once APP_ROOT . '/includes/course.php';

$user   = require_login();
$course = require_course();
$uid    = (int) $user['id'];
$manage = can('exercises.manage');
$ex     = exercises_find((int) ($_GET['x'] ?? 0), $course['slug'], $manage);
$exam   = $ex && (int) $ex['exam'];

// "Start the exam" (a plain form, so it works before any script runs).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'start') {
    if ($exam && csrf_valid($_POST['csrf'] ?? null)) {
        exercises_exam_start((int) $ex['id'], $uid);
    } elseif ($exam) {
        flash('danger', t('auth.err_csrf'));
    }
    redirect(plugin_url('exercises', 'exercise', ['x' => (int) ($_GET['x'] ?? 0)]));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $in  = json_decode((string) file_get_contents('php://input'), true);
    $out = function (int $status, array $body) {
        http_response_code($status);
        echo json_encode($body, JSON_UNESCAPED_UNICODE);
        exit;
    };
    if (!is_array($in) || !csrf_valid($in['csrf'] ?? null)) {
        $out(403, ['error' => t('auth.err_csrf')]);
    }
    if (!$ex) {
        $out(404, ['error' => t('errors.not_found_title')]);
    }
    $seen = is_array($in['seen'] ?? null) ? $in['seen'] : [];
    if ($exam && !exercises_exam((int) $ex['id'], $uid)) {
        $out(403, ['error' => t('exercises.err_not_started')]);
    }
    if (!array_key_exists('code', $in)) {          // activity report only
        if ($exam) {
            exercises_exam_add((int) $ex['id'], $uid, $seen);
        }
        $out(200, ['ok' => true]);
    }
    $code = $in['code'] ?? null;
    if (!is_string($code) || strlen($code) > EXERCISES_MAX_CODE || !is_array($in['results'] ?? null)) {
        $out(400, ['error' => t('exercises.err_code')]);
    }
    if (exercises_recent($uid) >= EXERCISES_RATE) {
        $out(429, ['error' => t('exercises.err_rate')]);
    }
    $explanation = $signals = null;
    if ($exam) {
        $explanation = trim(str_replace("\r\n", "\n", is_string($in['explanation'] ?? null) ? $in['explanation'] : ''));
        if (mb_strlen($explanation) < EXERCISES_EXPLAIN[0] || mb_strlen($explanation) > EXERCISES_EXPLAIN[1]) {
            $out(400, ['error' => t('exercises.explain_short', ['n' => EXERCISES_EXPLAIN[0]])]);
        }
        exercises_exam_add((int) $ex['id'], $uid, $seen);
        $signals = exercises_exam((int) $ex['id'], $uid) + ['starter' => mb_strlen($ex['starter'])];
    }
    $r = exercises_store($ex, $uid, str_replace("\r\n", "\n", $code), array_values($in['results']), $explanation, $signals);
    if (!$exam && $r['passed'] && (string) $ex['solution'] !== '') {
        $r['solution'] = $ex['solution'];
    }
    $out(200, $r);
}

if (!$ex) {
    http_response_code(404);
    render_page(['title' => 'errors.not_found_title', 'active_tab' => 'exercises.exercises'], function () { ?>
        <div class="panel empty"><span class="empty__icon"><i class="bi bi-code-square" aria-hidden="true"></i></span>
          <h2><?= e(t('errors.not_found_title')) ?></h2><p><?= e(t('errors.not_found_text')) ?></p></div>
    <?php });
    exit;
}

// Exam not started yet: show only what will be recorded. The statement and the tests come after "Start".
if ($exam && !exercises_exam((int) $ex['id'], $uid)) {
    render_page([
        'title'      => 'exercises.title',
        'active_tab' => 'exercises.exercises',
        'styles'     => [plugin_asset('exercises', 'exercises.css')],
    ], function () use ($ex) { ?>
      <nav class="mb-3"><a href="<?= e(plugin_url('exercises')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> <?= e(t('exercises.back')) ?></a></nav>
      <div class="panel panel__body ex-gate">
        <span class="ex-lang ex-lang--exam"><i class="bi bi-shield-lock" aria-hidden="true"></i> <?= e(t('exercises.exam')) ?></span>
        <h2 class="h4"><?= e($ex['title']) ?></h2>
        <p><?= e(t('exercises.exam_intro')) ?></p>
        <ul>
          <?php foreach (['exam_rule_paste', 'exam_rule_leave', 'exam_rule_time', 'exam_rule_explain', 'exam_rule_solution'] as $rule): ?>
            <li><?= e(t('exercises.' . $rule)) ?></li>
          <?php endforeach; ?>
        </ul>
        <form method="post">
          <?= csrf_field() ?>
          <button class="btn btn-grad" name="action" value="start"><i class="bi bi-play-fill" aria-hidden="true"></i> <?= e(t('exercises.exam_start')) ?></button>
        </form>
      </div>
    <?php });
    exit;
}

$mine    = exercises_mine((int) $ex['id'], $uid);
$lessons = array_column(course_lessons($course), 'title', 'id');
$tests   = $ex['tests'];
$data    = [
    'id'      => (int) $ex['id'],
    'lang'    => $ex['lang'],
    'tests'   => $tests,
    'starter' => $ex['starter'],
    'last'    => $mine['last']['code'] ?? null,
    'store'   => 'sp-ex:' . $uid . ':' . (int) $ex['id'],
    'submit'  => plugin_url('exercises', 'exercise', ['x' => (int) $ex['id']]),
    'max'     => EXERCISES_MAX_CODE,
    'exam'    => (bool) $exam,
    'explain' => EXERCISES_EXPLAIN[0],
    'i18n'    => array_combine(EXERCISES_JS_KEYS, array_map(fn($k) => t('exercises.' . $k), EXERCISES_JS_KEYS)),
];

render_page([
    'title'      => 'exercises.title',
    'active_tab' => 'exercises.exercises',
    'styles'     => [plugin_asset('exercises', 'exercises.css')],
    'scripts'    => [plugin_asset('exercises', 'exercises.js')],
    'actions'    => $manage ? fn() => print '<a class="btn btn-sm btn-ghost" href="' . e(plugin_url('exercises', 'results', ['x' => $ex['id']])) . '"><i class="bi bi-table me-1" aria-hidden="true"></i>' . e(t('exercises.results')) . '</a> '
                    . '<a class="btn btn-sm btn-ghost" href="' . e(plugin_url('exercises', 'edit', ['x' => $ex['id']])) . '"><i class="bi bi-pencil me-1" aria-hidden="true"></i>' . e(t('exercises.edit')) . '</a>' : null,
], function () use ($ex, $mine, $lessons, $tests, $data, $exam) { ?>
  <nav class="mb-3"><a href="<?= e(plugin_url('exercises')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> <?= e(t('exercises.back')) ?></a></nav>

  <div class="ex-work" id="exWork">
    <article class="panel panel__body ex-brief">
      <header class="ex-brief__head">
        <span class="ex-lang ex-lang--<?= e($ex['lang']) ?>"><?= e(exercises_lang_label($ex['lang'])) ?></span>
        <?php if (!(int) $ex['published']): ?><span class="status status--warn"><i class="bi bi-eye-slash" aria-hidden="true"></i><?= e(t('exercises.draft')) ?></span><?php endif; ?>
        <?php if ($exam): ?><span class="ex-lang ex-lang--exam"><i class="bi bi-shield-lock" aria-hidden="true"></i> <?= e(t('exercises.exam')) ?></span><?php endif; ?>
        <span class="ex-brief__state" id="exState">
          <?php if ($mine['passed']): ?><span class="status status--ok"><i class="bi bi-check-circle" aria-hidden="true"></i><?= e(t('exercises.done')) ?></span>
          <?php elseif ($mine['count']): ?><span class="status status--warn"><i class="bi bi-hourglass-split" aria-hidden="true"></i><?= e(t('exercises.tries', ['n' => $mine['count']])) ?></span><?php endif; ?>
        </span>
      </header>
      <h2 class="h4"><?= e($ex['title']) ?></h2>
      <?php if ($ex['lesson_id'] && isset($lessons[$ex['lesson_id']])): ?>
        <p class="small text-body-secondary"><i class="bi bi-play-circle" aria-hidden="true"></i>
          <a href="<?= e(url('pages/lessons.php?course=' . rawurlencode($ex['course_slug']) . '&l=' . rawurlencode($ex['lesson_id']))) ?>"><?= e(tr($lessons[$ex['lesson_id']])) ?></a></p>
      <?php endif; ?>
      <div class="ex-brief__body"><?= exercises_text_html($ex['body']) ?></div>

      <h3 class="h6 mt-3"><?= e(t('exercises.tests_title', ['n' => count($tests)])) ?></h3>
      <ol class="ex-tests" id="exTests" aria-live="polite">
        <?php foreach ($tests as $i => $t): ?>
          <li class="ex-test" data-i="<?= $i ?>"><i class="bi bi-circle ex-test__icon" aria-hidden="true"></i>
            <span class="ex-test__name"><?= e($t['name']) ?></span><span class="visually-hidden ex-test__sr"></span>
            <span class="ex-test__msg"></span></li>
        <?php endforeach; ?>
      </ol>

      <details class="ex-solution" id="exSolution"<?= !$exam && $mine['passed'] && (string) $ex['solution'] !== '' ? '' : ' hidden' ?>>
        <summary><i class="bi bi-lightbulb" aria-hidden="true"></i> <?= e(t('exercises.solution')) ?></summary>
        <pre class="ex-pre"><code id="exSolutionCode"><?= !$exam && $mine['passed'] ? e((string) $ex['solution']) : '' ?></code></pre>
      </details>
    </article>

    <section class="panel ex-editor" aria-labelledby="exEditorLabel">
      <div class="ex-editor__bar">
        <label id="exEditorLabel" for="exCode" class="ex-editor__label"><i class="bi bi-code-slash" aria-hidden="true"></i> <?= e(t('exercises.your_code')) ?></label>
        <span class="ex-editor__saved small text-body-secondary" id="exSaved"></span>
        <button type="button" class="btn btn-ghost btn-sm ms-auto" id="exReset" data-confirm-text="<?= e(t('exercises.reset_confirm')) ?>"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> <?= e(t('exercises.reset')) ?></button>
      </div>
      <textarea class="ex-code" id="exCode" spellcheck="false" autocapitalize="off" autocomplete="off" autocorrect="off" wrap="off"
                aria-describedby="exKeys" maxlength="<?= EXERCISES_MAX_CODE ?>"></textarea>
      <p class="ex-editor__keys small text-body-secondary" id="exKeys"><?= e(t('exercises.keys')) ?></p>
      <?php if ($exam): ?>
        <div class="ex-explain">
          <label class="form-label" for="exExplain"><?= e(t('exercises.explain')) ?></label>
          <textarea class="form-control" id="exExplain" rows="4" maxlength="<?= EXERCISES_EXPLAIN[1] ?>" aria-describedby="exExplainHint"></textarea>
          <small class="text-body-secondary" id="exExplainHint"><?= e(t('exercises.explain_hint', ['n' => EXERCISES_EXPLAIN[0]])) ?></small>
          <p class="small text-body-secondary mb-0"><i class="bi bi-eye" aria-hidden="true"></i> <?= e(t('exercises.exam_recording')) ?></p>
        </div>
      <?php endif; ?>
      <div class="ex-editor__actions">
        <button type="button" class="btn btn-ghost" id="exRun"><i class="bi bi-play-fill" aria-hidden="true"></i> <?= e(t('exercises.run')) ?></button>
        <button type="button" class="btn btn-grad" id="exSubmit"><i class="bi bi-send" aria-hidden="true"></i> <?= e(t('exercises.submit')) ?></button>
        <span class="ex-editor__status" id="exStatus" role="status" aria-live="polite"></span>
      </div>

      <div class="ex-output">
        <?php if ($ex['lang'] === 'html'): ?>
          <h3 class="ex-output__title"><?= e(t('exercises.preview')) ?></h3>
          <iframe class="ex-preview" id="exPreview" sandbox="allow-scripts" title="<?= e(t('exercises.preview')) ?>"></iframe>
        <?php else: ?>
          <h3 class="ex-output__title"><?= e(t('exercises.output')) ?></h3>
          <pre class="ex-console" id="exConsole" tabindex="0"><span class="text-body-secondary"><?= e(t('exercises.output_empty')) ?></span></pre>
        <?php endif; ?>
      </div>
    </section>
  </div>
  <script type="application/json" id="exData"><?= json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
  <p class="small text-body-secondary mt-3"><i class="bi bi-shield-check" aria-hidden="true"></i> <?= e(t('exercises.practice_note')) ?></p>
<?php });
