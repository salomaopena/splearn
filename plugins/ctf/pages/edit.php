<?php
/**
 * Challenge editor (ctf.manage): plugin.php?id=ctf&page=edit[&c=ID]
 * The flag is kept only as a hash: when editing, leave it empty to keep the current one.
 * @var array $plugin
 */
require_once APP_ROOT . '/includes/course.php';

$user   = require_login();
$course = require_course();
$slug   = $course['slug'];
$id     = (int) ($_GET['c'] ?? 0);
$c      = $id ? ctf_challenge($id, $slug, true) : null;
if ($id && !$c) {
    redirect(plugin_url('ctf'));
}
$self   = plugin_url('ctf', 'edit', $id ? ['c' => $id] : []);
$errors = [];
$hints  = $c ? ctf_hints($id, 0) : [];
$form   = [
    'title' => $c['title'] ?? '', 'category' => $c['category'] ?? '', 'body' => $c['body'] ?? '', 'lab_url' => $c['lab_url'] ?? '',
    'points' => (int) ($c['points'] ?? 100), 'position' => (int) ($c['position'] ?? 0), 'published' => (int) ($c['published'] ?? 0),
    'hints' => array_map(fn($h) => ['body' => $h['body'], 'cost' => (int) $h['cost']], $hints),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && can('ctf.manage')) {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
        redirect($self);
    }
    if (($_POST['action'] ?? '') === 'delete' && $c) {
        db()->prepare('DELETE FROM ctf_challenges WHERE id = ?')->execute([$id]);
        flash('success', t('ctf.deleted'));
        redirect(plugin_url('ctf'));
    }
    $form = [
        'title'     => trim((string) ($_POST['title'] ?? '')),
        'category'  => trim((string) ($_POST['category'] ?? '')),
        'body'      => trim(str_replace("\r\n", "\n", (string) ($_POST['body'] ?? ''))),
        'lab_url'   => trim((string) ($_POST['lab_url'] ?? '')),
        'points'    => (int) ($_POST['points'] ?? 0),
        'position'  => max(0, min(999, (int) ($_POST['position'] ?? 0))),
        'published' => !empty($_POST['published']) ? 1 : 0,
        'hints'     => [],
    ];
    foreach (array_slice((array) ($_POST['hint_body'] ?? []), 0, 3) as $i => $hb) {
        $hb = trim(str_replace("\r\n", "\n", (string) $hb));
        if ($hb !== '') {
            $form['hints'][] = ['body' => mb_substr($hb, 0, 2000), 'cost' => max(0, min(1000, (int) ($_POST['hint_cost'][$i] ?? 0)))];
        }
    }
    $flag = trim((string) ($_POST['flag'] ?? ''));
    if ($form['title'] === '' || mb_strlen($form['title']) > 120) $errors[] = t('ctf.err_title');
    if (mb_strlen($form['category']) > 40) $errors[] = t('ctf.err_category');
    if ($form['body'] === '' || mb_strlen($form['body']) > 10000) $errors[] = t('ctf.err_body');
    if ($form['points'] < 1 || $form['points'] > 1000) $errors[] = t('ctf.err_points');
    if (!ctf_valid_url($form['lab_url']) || strlen($form['lab_url']) > 255) $errors[] = t('ctf.err_url');
    if ((!$c && $flag === '') || mb_strlen($flag) > 200) $errors[] = t('ctf.err_flag');

    if (!$errors) {
        $vals = [$form['title'], $form['category'], $form['body'], $form['lab_url'] ?: null, $form['points'], $form['position'], $form['published']];
        if ($c) {
            db()->prepare('UPDATE ctf_challenges SET title = ?, category = ?, body = ?, lab_url = ?, points = ?, position = ?, published = ? WHERE id = ?')
                ->execute([...$vals, $id]);
            if ($flag !== '') {
                db()->prepare('UPDATE ctf_challenges SET flag_hash = ? WHERE id = ?')->execute([ctf_flag_hash($flag), $id]);
            }
        } else {
            db()->prepare('INSERT INTO ctf_challenges (title, category, body, lab_url, points, position, published, course_slug, flag_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([...$vals, $slug, ctf_flag_hash($flag)]);
            $id = (int) db()->lastInsertId();
        }
        // Hints: update in place (keeps who opened them), add new ones, remove the rest.
        $old = array_column(ctf_hints($id, 0), 'id');
        foreach ($form['hints'] as $i => $h) {
            if (isset($old[$i])) {
                db()->prepare('UPDATE ctf_hints SET body = ?, cost = ?, position = ? WHERE id = ?')->execute([$h['body'], $h['cost'], $i, $old[$i]]);
            } else {
                db()->prepare('INSERT INTO ctf_hints (challenge_id, body, cost, position) VALUES (?, ?, ?, ?)')->execute([$id, $h['body'], $h['cost'], $i]);
            }
        }
        foreach (array_slice($old, count($form['hints'])) as $hid) {
            db()->prepare('DELETE FROM ctf_hints WHERE id = ?')->execute([$hid]);
        }
        flash('success', t('ctf.saved'));
        redirect(plugin_url('ctf', 'challenge', ['c' => $id]));
    }
}

render_page([
    'title'      => $c ? 'ctf.edit' : 'ctf.new',
    'active_tab' => 'ctf.challenges',
    'permission' => 'ctf.manage',
    'styles'     => [plugin_asset('ctf', 'ctf.css')],
], function () use ($c, $form, $errors) {
    $hints = $form['hints'] + array_fill(0, 3, ['body' => '', 'cost' => 0]);
    ksort($hints); ?>
  <nav class="mb-3"><a href="<?= e(plugin_url('ctf')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> <?= e(t('ctf.back')) ?></a></nav>
  <?php if ($errors): ?>
    <div class="flash flash--danger" role="alert"><i class="bi bi-exclamation-octagon" aria-hidden="true"></i><span><?= implode('<br>', array_map('e', $errors)) ?></span></div>
  <?php endif; ?>

  <form method="post" class="panel panel__body ctf-edit" autocomplete="off">
    <?= csrf_field() ?>
    <div class="ctf-edit__grid">
      <div class="ctf-edit__wide">
        <label class="form-label" for="f-title"><?= e(t('ctf.f_title')) ?></label>
        <input class="form-control" id="f-title" name="title" maxlength="120" required value="<?= e($form['title']) ?>">
      </div>
      <div>
        <label class="form-label" for="f-cat"><?= e(t('ctf.f_category')) ?></label>
        <input class="form-control" id="f-cat" name="category" maxlength="40" value="<?= e($form['category']) ?>" placeholder="Web, Cripto, Forense…">
      </div>
      <div>
        <label class="form-label" for="f-pts"><?= e(t('ctf.f_points')) ?></label>
        <input class="form-control" id="f-pts" name="points" type="number" min="1" max="1000" required value="<?= (int) $form['points'] ?>">
      </div>
      <div class="ctf-edit__wide">
        <label class="form-label" for="f-body"><?= e(t('ctf.f_body')) ?></label>
        <textarea class="form-control" id="f-body" name="body" rows="7" maxlength="10000" required><?= e($form['body']) ?></textarea>
        <small class="text-body-secondary"><?= e(t('ctf.f_body_hint')) ?></small>
      </div>
      <div class="ctf-edit__wide">
        <label class="form-label" for="f-url"><?= e(t('ctf.f_lab')) ?></label>
        <input class="form-control" id="f-url" name="lab_url" type="url" maxlength="255" value="<?= e($form['lab_url']) ?>" placeholder="https://lab.exemplo.org/desafio-1">
      </div>
      <div class="ctf-edit__wide">
        <label class="form-label" for="f-flag"><?= e(t('ctf.f_flag')) ?></label>
        <input class="form-control font-monospace" id="f-flag" name="flag" maxlength="200" spellcheck="false" <?= $c ? '' : 'required' ?> placeholder="SP{...}">
        <small class="text-body-secondary"><?= e(t($c ? 'ctf.f_flag_keep' : 'ctf.f_flag_hint')) ?></small>
      </div>
    </div>

    <fieldset class="ctf-edit__hints">
      <legend class="h6"><?= e(t('ctf.hints')) ?></legend>
      <?php foreach (array_slice($hints, 0, 3) as $i => $h): ?>
        <div class="ctf-edit__hint">
          <label class="visually-hidden" for="h-b-<?= $i ?>"><?= e(t('ctf.f_hint', ['n' => $i + 1])) ?></label>
          <textarea class="form-control" id="h-b-<?= $i ?>" name="hint_body[]" rows="2" maxlength="2000" placeholder="<?= e(t('ctf.f_hint', ['n' => $i + 1])) ?>"><?= e($h['body']) ?></textarea>
          <label class="ctf-edit__cost"><span><?= e(t('ctf.f_cost')) ?></span>
            <input class="form-control" name="hint_cost[]" type="number" min="0" max="1000" value="<?= (int) $h['cost'] ?>"></label>
        </div>
      <?php endforeach; ?>
    </fieldset>

    <div class="ctf-edit__foot">
      <label class="form-check-label d-flex gap-2 align-items-center"><input class="form-check-input mt-0" type="checkbox" name="published" value="1"<?= $form['published'] ? ' checked' : '' ?>> <?= e(t('ctf.f_published')) ?></label>
      <label class="ctf-edit__cost"><span><?= e(t('ctf.f_position')) ?></span><input class="form-control" name="position" type="number" min="0" max="999" value="<?= (int) $form['position'] ?>"></label>
      <button class="btn btn-grad ms-auto" name="action" value="save"><i class="bi bi-check2 me-1" aria-hidden="true"></i><?= e(t('ctf.save')) ?></button>
      <?php if ($c): ?>
        <button class="btn btn-ghost text-danger" name="action" value="delete" formnovalidate data-confirm="<?= e(t('ctf.delete_confirm')) ?>"><i class="bi bi-trash me-1" aria-hidden="true"></i><?= e(t('ctf.delete')) ?></button>
      <?php endif; ?>
    </div>
  </form>
<?php });
