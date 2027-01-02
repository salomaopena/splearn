<?php
/**
 * Quizzes of the current course (tab "Avaliações"). Quizzes live in course.json (includes/quiz.php).
 *
 *   pages/quizzes.php                         list, with the best score of each quiz
 *   pages/quizzes.php?id=<quiz>               answer a quiz (POST grades it and saves an attempt)
 *   pages/quizzes.php?id=<quiz>&attempt=<n>   result of one attempt
 *
 * Right answers and explanations are shown only after the student passes or has no attempts left.
 */
require __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/course.php';

$user    = require_login();
$course  = require_course();
$slug    = $course['slug'];
$quizzes = course_quizzes($course);
$quiz    = isset($_GET['id']) ? quiz_find($course, (string) $_GET['id']) : null;
$listUrl = url('pages/quizzes.php');

if (isset($_GET['id']) && !$quiz) {
    flash('warning', t('quiz.not_found'));
    redirect($listUrl);
}

/* ---------- Submit ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $quiz) {
    $back = url('pages/quizzes.php?id=' . urlencode($quiz['id']));
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
        redirect($back);
    }
    if (!db() || !course_access($course)) {
        flash('danger', t('admin.invalid'));
        redirect($listUrl);
    }
    [$attemptId, $error] = quiz_submit($course, $quiz, (array) ($_POST['a'] ?? []));
    if ($error) {
        flash('warning', t($error));
        redirect($back);
    }
    redirect(url('pages/quizzes.php?id=' . urlencode($quiz['id']) . '&attempt=' . $attemptId));
}

$results = quiz_results($user['id'], $slug);
$attempt = null;
if ($quiz && isset($_GET['attempt'])) {
    $attempt = quiz_attempt((int) $_GET['attempt']);
    if (!$attempt || $attempt['quiz_id'] !== $quiz['id'] || $attempt['course_slug'] !== $slug) {
        redirect(url('pages/quizzes.php?id=' . urlencode($quiz['id'])));
    }
}
// No attempts left: the quiz opens on the last result.
if ($quiz && !$attempt && quiz_attempts_left($quiz, $results[$quiz['id']] ?? []) === 0) {
    redirect(url('pages/quizzes.php?id=' . urlencode($quiz['id']) . '&attempt=' . $results[$quiz['id']]['last_id']));
}

/** An answer as text (option labels, true/false, typed text). */
$answerText = function (array $q, mixed $answer): string {
    if ($answer === null || $answer === []) {
        return t('quiz.no_answer');
    }
    return match ($q['type']) {
        'single'    => tr($q['options'][$answer] ?? ''),
        'multiple'  => implode(' · ', array_map(fn($i) => tr($q['options'][$i] ?? ''), (array) $answer)),
        'truefalse' => t($answer ? 'quiz.true' : 'quiz.false'),
        'short'     => (string) (is_array($answer) ? $answer[0] : $answer),
        default     => '',
    };
};

/** Status tag of a quiz for the signed-in user. */
$statusTag = function (array $q) use ($results): string {
    $r = $results[$q['id']] ?? null;
    if (!$r) {
        return '<span class="tag">' . e(t('quiz.status_new')) . '</span>';
    }
    return $r['passed']
        ? '<span class="tag tag--ok"><i class="bi bi-check2" aria-hidden="true"></i> ' . e(t('quiz.status_passed', ['score' => fmt_number($r['best'])])) . '</span>'
        : '<span class="tag tag--warn">' . e(t('quiz.status_failed', ['score' => fmt_number($r['best'])])) . '</span>';
};

render_page([
    'title'      => 'tab.quizzes',
    'active_tab' => 'quizzes',
    'actions'    => function () use ($quiz, $listUrl, $course) { ?>
        <?php if ($quiz): ?>
          <a class="btn btn-sm btn-ghost" href="<?= e($listUrl) ?>"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i><?= e(t('quiz.all')) ?></a>
        <?php endif; ?>
        <?php if (can('grades.manage')): ?>
          <a class="btn btn-sm btn-ghost" href="<?= e(url('pages/grades.php')) ?>"><i class="bi bi-journal-check me-1" aria-hidden="true"></i><?= e(t('tab.grades')) ?></a>
        <?php endif; ?>
    <?php },
], function () use ($course, $quizzes, $quiz, $results, $attempt, $answerText, $statusTag) {

    /* ===== List ===== */
    if (!$quiz):
        if (!$quizzes): ?>
          <div class="panel empty">
            <span class="empty__icon"><i class="bi bi-patch-question" aria-hidden="true"></i></span>
            <h2><?= e(t('quiz.none_title')) ?></h2>
            <p><?= e(t(can('course.edit') ? 'quiz.none_staff' : 'quiz.none_text')) ?></p>
            <?php if (can('course.edit')): ?>
              <p><a class="btn btn-grad" href="<?= e(url('pages/course-edit.php?course=' . urlencode($course['slug']) . '#ed-modules')) ?>"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i><?= e(t('tab.settings')) ?></a></p>
            <?php endif; ?>
          </div>
        <?php return; endif;
        $grade = quiz_course_grade($course, current_user()['id'], $results);
        $min   = quiz_certificate_grade($course); ?>
        <p class="text-body-secondary quiz-intro">
          <?= e(t('quiz.intro')) ?>
          <?php if ($results): ?><strong class="quiz-intro__grade"><?= e(t('quiz.your_grade', ['grade' => fmt_number($grade)])) ?></strong><?php endif; ?>
          <?php if ($min !== null): ?><span><?= e(t('quiz.cert_min', ['min' => fmt_number($min)])) ?></span><?php endif; ?>
        </p>
        <ul class="quiz-list">
          <?php foreach ($quizzes as $q):
              $r    = $results[$q['id']] ?? null;
              $left = quiz_attempts_left($q, $r ?? []);
              $href = url('pages/quizzes.php?id=' . urlencode($q['id'])); ?>
            <li class="panel quiz-card<?= !empty($r['passed']) ? ' is-passed' : '' ?>">
              <span class="quiz-card__icon" aria-hidden="true"><i class="bi <?= !empty($r['passed']) ? 'bi-patch-check' : 'bi-patch-question' ?>"></i></span>
              <div class="quiz-card__body">
                <p class="quiz-card__module"><?= e(t('editor.module_n', ['n' => $q['module'] + 1])) ?> · <?= e(tr($q['module_title'])) ?></p>
                <h2 class="quiz-card__title"><a href="<?= e($href) ?>"><?= e(tr($q['title'])) ?></a></h2>
                <p class="quiz-card__meta">
                  <span><?= e(t('quiz.questions_n', ['n' => count($q['questions'])])) ?></span>
                  <span><?= e(t('quiz.pass_at', ['n' => fmt_number(quiz_pass($q))])) ?></span>
                  <span><?= e($left === null ? t('quiz.attempts_unlimited') : t('quiz.attempts_left', ['n' => $left, 'max' => quiz_max_attempts($q)])) ?></span>
                  <?= $statusTag($q) ?>
                </p>
              </div>
              <a class="btn btn-sm <?= $r ? 'btn-ghost' : 'btn-grad' ?>" href="<?= e($left === 0 ? $href . '&attempt=' . $r['last_id'] : $href) ?>">
                <?= e(t($left === 0 ? 'quiz.see_result' : ($r ? 'quiz.retry' : 'quiz.start'))) ?><span class="visually-hidden">: <?= e(tr($q['title'])) ?></span>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
    <?php return; endif;

    $questions = $quiz['questions'];
    $r         = $results[$quiz['id']] ?? [];
    $left      = quiz_attempts_left($quiz, $r);

    /* ===== Result of one attempt ===== */
    if ($attempt):
        $passed = (bool) $attempt['passed'];
        $reveal = !empty($r['passed']) || $left === 0;
        $score  = (float) $attempt['score'];
        $right  = count(array_filter($attempt['correct'])); ?>
        <section class="panel panel__body quiz-result<?= $passed ? ' is-passed' : '' ?>" aria-labelledby="quiz-h">
          <div class="ring" style="--p: <?= (int) round($score) ?>" data-label="<?= e(fmt_number($score)) ?>%" role="img" aria-label="<?= e(fmt_number($score)) ?>%"></div>
          <div class="quiz-result__text">
            <p class="quiz-card__module"><?= e(tr($quiz['title'])) ?> · <?= e(fmt_date(new DateTimeImmutable($attempt['created_at']))) ?></p>
            <h2 id="quiz-h"><?= e(t($passed ? 'quiz.result_passed' : 'quiz.result_failed')) ?></h2>
            <p><?= e(t('quiz.result_count', ['right' => $right, 'total' => count($questions), 'pass' => fmt_number(quiz_pass($quiz))])) ?>
               <?php if (isset($r['best']) && $r['best'] > $score): ?> <?= e(t('quiz.best_is', ['score' => fmt_number($r['best'])])) ?><?php endif; ?></p>
            <div class="quiz-result__actions">
              <?php if ($left !== 0): ?>
                <a class="btn btn-grad" href="<?= e(url('pages/quizzes.php?id=' . urlencode($quiz['id']))) ?>"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i><?= e(t('quiz.retry')) ?></a>
              <?php endif; ?>
              <a class="btn btn-ghost" href="<?= e(url('pages/quizzes.php')) ?>"><?= e(t('quiz.all')) ?></a>
            </div>
            <?php if ($left !== null): ?><small><?= e(t('quiz.attempts_left', ['n' => $left, 'max' => quiz_max_attempts($quiz)])) ?></small><?php endif; ?>
          </div>
        </section>
        <?php if (!$reveal): ?>
          <p class="text-body-secondary quiz-hidden-note"><i class="bi bi-eye-slash me-1" aria-hidden="true"></i><?= e(t('quiz.answers_hidden')) ?></p>
        <?php endif; ?>
        <ol class="quiz-review">
          <?php foreach ($questions as $n => $q):
              $given = $attempt['answers'][$q['id']] ?? null;
              $ok    = !empty($attempt['correct'][$q['id']]); ?>
            <li class="panel quiz-review__item <?= $ok ? 'is-right' : 'is-wrong' ?>">
              <p class="quiz-q__num">
                <i class="bi <?= $ok ? 'bi-check-circle-fill' : 'bi-x-circle-fill' ?>" aria-hidden="true"></i>
                <?= e(t('quiz.question_n', ['n' => $n + 1, 'total' => count($questions)])) ?> · <?= e(t($ok ? 'quiz.right' : 'quiz.wrong')) ?>
              </p>
              <p class="quiz-q__text"><?= nl2br(e(tr($q['text']))) ?></p>
              <dl class="quiz-review__answers">
                <dt><?= e(t('quiz.your_answer')) ?></dt><dd><?= e($answerText($q, $given)) ?></dd>
                <?php if ($reveal && !$ok): ?>
                  <dt><?= e(t('quiz.right_answer')) ?></dt><dd><?= e($answerText($q, $q['answer'])) ?></dd>
                <?php endif; ?>
              </dl>
              <?php if ($reveal && isset($q['explain'])): ?><p class="quiz-review__explain"><i class="bi bi-lightbulb me-1" aria-hidden="true"></i><?= nl2br(e(tr($q['explain']))) ?></p><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
    <?php return; endif;

    /* ===== Answer the quiz ===== */ ?>
    <section class="panel panel__body quiz-head">
      <p class="quiz-card__module"><?= e(t('editor.module_n', ['n' => $quiz['module'] + 1])) ?> · <?= e(tr($quiz['module_title'])) ?></p>
      <h2><?= e(tr($quiz['title'])) ?></h2>
      <p class="quiz-card__meta">
        <span><?= e(t('quiz.questions_n', ['n' => count($questions)])) ?></span>
        <span><?= e(t('quiz.pass_at', ['n' => fmt_number(quiz_pass($quiz))])) ?></span>
        <span><?= e($left === null ? t('quiz.attempts_unlimited') : t('quiz.attempts_left', ['n' => $left, 'max' => quiz_max_attempts($quiz)])) ?></span>
        <?= $statusTag($quiz) ?>
      </p>
    </section>
    <form method="post" class="quiz-form" data-confirm="<?= e(t('quiz.confirm_submit')) ?>">
      <?= csrf_field() ?>
      <ol class="quiz-questions">
        <?php foreach (quiz_public($quiz) as $n => $q): $name = 'a[' . $q['id'] . ']'; $qid = 'q-' . $q['id']; ?>
          <li class="panel quiz-q">
            <fieldset aria-describedby="<?= e($qid) ?>-text">
              <legend class="quiz-q__num"><?= e(t('quiz.question_n', ['n' => $n + 1, 'total' => count($questions)])) ?>
                <?php if ($q['type'] === 'multiple'): ?><span class="quiz-q__hint"><?= e(t('quiz.pick_all')) ?></span><?php endif; ?>
              </legend>
              <p class="quiz-q__text" id="<?= e($qid) ?>-text"><?= nl2br(e(tr($q['text']))) ?></p>
              <?php if ($q['type'] === 'single' || $q['type'] === 'multiple'): ?>
                <div class="quiz-options">
                  <?php foreach ($q['options'] as $i => $opt): $oid = "$qid-$i"; ?>
                    <label class="quiz-option" for="<?= e($oid) ?>">
                      <input class="form-check-input" type="<?= $q['type'] === 'single' ? 'radio' : 'checkbox' ?>" id="<?= e($oid) ?>"
                             name="<?= e($name) ?><?= $q['type'] === 'multiple' ? '[]' : '' ?>" value="<?= $i ?>">
                      <span><?= e(tr($opt)) ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              <?php elseif ($q['type'] === 'truefalse'): ?>
                <div class="quiz-options quiz-options--row">
                  <?php foreach (['1' => 'quiz.true', '0' => 'quiz.false'] as $v => $key): $oid = "$qid-$v"; ?>
                    <label class="quiz-option" for="<?= e($oid) ?>">
                      <input class="form-check-input" type="radio" id="<?= e($oid) ?>" name="<?= e($name) ?>" value="<?= $v ?>">
                      <span><?= e(t($key)) ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              <?php else: ?>
                <label class="visually-hidden" for="<?= e($qid) ?>-in"><?= e(t('quiz.your_answer')) ?></label>
                <input class="form-control quiz-short" id="<?= e($qid) ?>-in" name="<?= e($name) ?>" maxlength="200" autocomplete="off" placeholder="<?= e(t('quiz.type_answer')) ?>">
              <?php endif; ?>
            </fieldset>
          </li>
        <?php endforeach; ?>
      </ol>
      <div class="quiz-submit">
        <button class="btn btn-grad" type="submit"><i class="bi bi-send-check me-1" aria-hidden="true"></i><?= e(t('quiz.submit')) ?></button>
      </div>
    </form>
<?php });
