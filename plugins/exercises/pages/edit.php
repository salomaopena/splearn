<?php
/**
 * Exercise editor (exercises.manage): plugin.php?id=exercises&page=edit[&x=ID]
 * "Test with the solution" runs the tests in the browser before saving, so the teacher sees that they make sense.
 * @var array $plugin
 */
require_once APP_ROOT . '/includes/course.php';

$user    = require_login();
$course  = require_course();
$slug    = $course['slug'];
$id      = (int) ($_GET['x'] ?? 0);
$ex      = $id ? exercises_find($id, $slug, true) : null;
if ($id && !$ex) {
    redirect(plugin_url('exercises'));
}
$self    = plugin_url('exercises', 'edit', $id ? ['x' => $id] : []);
$lessons = course_lessons($course);
$errors  = [];
$form    = [
    'title'     => $ex['title'] ?? '',
    'lang'      => $ex['lang'] ?? 'python',
    'lesson_id' => $ex['lesson_id'] ?? '',
    'body'      => $ex['body'] ?? '',
    'starter'   => $ex['starter'] ?? exercises_default_starter('python'),
    'tests'     => $ex ? exercises_tests_text($ex['tests']) : "Soma 2 + 3 :: soma(2, 3) == 5\nSoma com negativos :: soma(-1, 1) == 0",
    'solution'  => $ex['solution'] ?? '',
    'position'  => (int) ($ex['position'] ?? 0),
    'published' => (int) ($ex['published'] ?? 0),
    'exam'      => (int) ($ex['exam'] ?? 0),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && can('exercises.manage')) {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
        redirect($self);
    }
    if (($_POST['action'] ?? '') === 'delete' && $ex) {
        db()->prepare('DELETE FROM exercises_items WHERE id = ?')->execute([$id]);
        flash('success', t('exercises.deleted'));
        redirect(plugin_url('exercises'));
    }
    $text = fn(string $k) => str_replace("\r\n", "\n", (string) ($_POST[$k] ?? ''));
    $form = [
        'title'     => trim((string) ($_POST['title'] ?? '')),
        'lang'      => (string) ($_POST['lang'] ?? ''),
        'lesson_id' => (string) ($_POST['lesson_id'] ?? ''),
        'body'      => trim($text('body')),
        'starter'   => $text('starter'),
        'tests'     => trim($text('tests')),
        'solution'  => $text('solution'),
        'position'  => max(0, min(999, (int) ($_POST['position'] ?? 0))),
        'published' => !empty($_POST['published']) ? 1 : 0,
        'exam'      => !empty($_POST['exam']) ? 1 : 0,
    ];
    if ($form['title'] === '' || mb_strlen($form['title']) > 120) $errors[] = t('exercises.err_title');
    if (!in_array($form['lang'], EXERCISES_LANGS, true)) $errors[] = t('exercises.err_lang');
    if ($form['lesson_id'] !== '' && !in_array($form['lesson_id'], array_column($lessons, 'id'), true)) $errors[] = t('exercises.err_lesson');
    if ($form['body'] === '' || mb_strlen($form['body']) > 10000) $errors[] = t('exercises.err_body');
    if (strlen($form['starter']) > EXERCISES_MAX_CODE || strlen($form['solution']) > EXERCISES_MAX_CODE) $errors[] = t('exercises.err_code');
    [$tests, $testErrors] = exercises_parse_tests($form['tests'], in_array($form['lang'], EXERCISES_LANGS, true) ? $form['lang'] : 'js');
    $errors = array_merge($errors, $testErrors);

    if (!$errors) {
        $vals = [$form['title'], $form['lang'], $form['lesson_id'] ?: null, $form['body'], $form['starter'],
                 json_encode($tests, JSON_UNESCAPED_UNICODE), trim($form['solution']) === '' ? null : $form['solution'], $form['position'], $form['published'], $form['exam']];
        if ($ex) {
            db()->prepare('UPDATE exercises_items SET title = ?, lang = ?, lesson_id = ?, body = ?, starter = ?, tests = ?, solution = ?, position = ?, published = ?, exam = ? WHERE id = ?')
                ->execute([...$vals, $id]);
        } else {
            db()->prepare('INSERT INTO exercises_items (title, lang, lesson_id, body, starter, tests, solution, position, published, exam, course_slug, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([...$vals, $slug, (int) $user['id']]);
            $id = (int) db()->lastInsertId();
        }
        flash('success', t('exercises.saved'));
        redirect(plugin_url('exercises', 'exercise', ['x' => $id]));
    }
}

$i18n = array_combine(EXERCISES_JS_KEYS, array_map(fn($k) => t('exercises.' . $k), EXERCISES_JS_KEYS));

render_page([
    'title'      => $ex ? 'exercises.edit_title' : 'exercises.new',
    'active_tab' => 'exercises.exercises',
    'permission' => 'exercises.manage',
    'styles'     => [plugin_asset('exercises', 'exercises.css')],
    'scripts'    => [plugin_asset('exercises', 'exercises.js')],
], function () use ($ex, $form, $errors, $lessons, $i18n) { ?>
  <nav class="mb-3"><a href="<?= e(plugin_url('exercises')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> <?= e(t('exercises.back')) ?></a></nav>
  <?php if ($errors): ?>
    <div class="flash flash--danger" role="alert"><i class="bi bi-exclamation-octagon" aria-hidden="true"></i><span><?= implode('<br>', array_map('e', $errors)) ?></span></div>
  <?php endif; ?>

  <form method="post" class="panel panel__body ex-edit" autocomplete="off">
    <?= csrf_field() ?>
    <div class="ex-edit__grid">
      <div class="ex-edit__wide">
        <label class="form-label" for="f-title"><?= e(t('exercises.f_title')) ?></label>
        <input class="form-control" id="f-title" name="title" maxlength="120" required value="<?= e($form['title']) ?>">
      </div>
      <div>
        <label class="form-label" for="f-lang"><?= e(t('exercises.f_lang')) ?></label>
        <select class="form-select" id="f-lang" name="lang">
          <?php foreach (EXERCISES_LANGS as $l): ?>
            <option value="<?= $l ?>"<?= $form['lang'] === $l ? ' selected' : '' ?>><?= e(exercises_lang_label($l)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="form-label" for="f-lesson"><?= e(t('exercises.f_lesson')) ?></label>
        <select class="form-select" id="f-lesson" name="lesson_id">
          <option value=""><?= e(t('exercises.f_lesson_none')) ?></option>
          <?php foreach ($lessons as $l): ?>
            <option value="<?= e($l['id']) ?>"<?= $form['lesson_id'] === $l['id'] ? ' selected' : '' ?>><?= e($l['module'] . '.' . $l['number'] . ' ' . tr($l['title'])) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="ex-edit__wide">
        <label class="form-label" for="f-body"><?= e(t('exercises.f_body')) ?></label>
        <textarea class="form-control" id="f-body" name="body" rows="6" maxlength="10000" required><?= e($form['body']) ?></textarea>
        <small class="text-body-secondary"><?= e(t('exercises.f_body_hint')) ?></small>
      </div>
      <div class="ex-edit__wide">
        <label class="form-label" for="f-starter"><?= e(t('exercises.f_starter')) ?></label>
        <textarea class="form-control ex-code ex-code--sm" id="f-starter" name="starter" rows="8" spellcheck="false" wrap="off"><?= e($form['starter']) ?></textarea>
      </div>
      <div class="ex-edit__wide">
        <label class="form-label" for="f-tests"><?= e(t('exercises.f_tests')) ?></label>
        <textarea class="form-control ex-code ex-code--sm" id="f-tests" name="tests" rows="6" spellcheck="false" wrap="off" required aria-describedby="f-tests-help"><?= e($form['tests']) ?></textarea>
        <div class="small text-body-secondary ex-edit__help" id="f-tests-help">
          <p class="mb-1"><?= e(t('exercises.f_tests_hint')) ?></p>
          <ul class="mb-0">
            <li><code><?= e(t('exercises.f_tests_expr')) ?></code></li>
            <li><code><?= e(t('exercises.f_tests_out')) ?></code></li>
            <li><?= e(t('exercises.f_tests_html')) ?> <code>$ $$ text() css() attr() count()</code></li>
          </ul>
        </div>
      </div>
      <div class="ex-edit__wide">
        <label class="form-label" for="f-solution"><?= e(t('exercises.f_solution')) ?></label>
        <textarea class="form-control ex-code ex-code--sm" id="f-solution" name="solution" rows="8" spellcheck="false" wrap="off"><?= e($form['solution']) ?></textarea>
        <small class="text-body-secondary"><?= e(t('exercises.f_solution_hint')) ?></small>
      </div>
    </div>

    <div class="ex-edit__exam">
      <label class="form-check-label d-flex gap-2 align-items-start"><input class="form-check-input mt-1" type="checkbox" name="exam" value="1"<?= $form['exam'] ? ' checked' : '' ?> aria-describedby="f-exam-help">
        <span><strong><?= e(t('exercises.exam')) ?></strong><br><small class="text-body-secondary" id="f-exam-help"><?= e(t('exercises.f_exam_hint')) ?></small></span></label>
    </div>

    <section class="ex-try" aria-labelledby="exTryTitle">
      <div class="ex-try__head">
        <h2 class="h6 mb-0" id="exTryTitle"><?= e(t('exercises.try_title')) ?></h2>
        <button type="button" class="btn btn-ghost btn-sm" id="exTry"><i class="bi bi-play-fill" aria-hidden="true"></i> <?= e(t('exercises.try')) ?></button>
        <span class="ex-editor__status" id="exStatus" role="status" aria-live="polite"></span>
      </div>
      <ol class="ex-tests" id="exTests"></ol>
      <div hidden><iframe class="ex-preview ex-preview--sm" id="exPreview" sandbox="allow-scripts" title="<?= e(t('exercises.preview')) ?>"></iframe></div>
    </section>

    <div class="ex-edit__foot">
      <label class="form-check-label d-flex gap-2 align-items-center"><input class="form-check-input mt-0" type="checkbox" name="published" value="1"<?= $form['published'] ? ' checked' : '' ?>> <?= e(t('exercises.f_published')) ?></label>
      <label class="ex-edit__pos"><span><?= e(t('exercises.f_position')) ?></span><input class="form-control" name="position" type="number" min="0" max="999" value="<?= (int) $form['position'] ?>"></label>
      <button class="btn btn-grad ms-auto" name="action" value="save"><i class="bi bi-check2 me-1" aria-hidden="true"></i><?= e(t('exercises.save')) ?></button>
      <?php if ($ex): ?>
        <button class="btn btn-ghost text-danger" name="action" value="delete" formnovalidate data-confirm="<?= e(t('exercises.delete_confirm')) ?>"><i class="bi bi-trash me-1" aria-hidden="true"></i><?= e(t('exercises.delete')) ?></button>
      <?php endif; ?>
    </div>
  </form>
  <script type="application/json" id="exI18n"><?= json_encode($i18n, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?php });
