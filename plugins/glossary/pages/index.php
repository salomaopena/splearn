<?php
/**
 * Glossary page: plugin.php?id=glossary&page=index
 * Everyone who can see the course reads it; users with "glossary.edit" add and delete terms.
 * @var array $plugin manifest of this plugin (set by plugin.php)
 */
require_once APP_ROOT . '/includes/course.php';
$course = require_course()['slug'];
$errors = [];
$term   = '';
$def    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_login();
    if (!can('glossary.edit')) {
        http_response_code(403);
        exit;
    }
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
        redirect(plugin_url('glossary'));
    }
    if (($_POST['action'] ?? '') === 'delete') {
        db()->prepare('DELETE FROM glossary_terms WHERE id = ? AND course_slug = ?')
            ->execute([(int) ($_POST['term_id'] ?? 0), $course]);
        flash('success', t('glossary.deleted'));
        redirect(plugin_url('glossary'));
    }
    $term = trim((string) ($_POST['term'] ?? ''));
    $def  = trim((string) ($_POST['definition'] ?? ''));
    if ($term === '' || mb_strlen($term) > 120) $errors['term'] = 'glossary.err_term';
    if ($def === '' || mb_strlen($def) > 2000)  $errors['definition'] = 'glossary.err_def';
    if (!$errors) {
        try {
            db()->prepare('INSERT INTO glossary_terms (course_slug, term, definition, created_by) VALUES (?, ?, ?, ?)')
                ->execute([$course, $term, $def, current_user()['id']]);
            flash('success', t('glossary.added'));
            redirect(plugin_url('glossary'));
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') throw $e;
            $errors['term'] = 'glossary.err_exists';        // unique (course, term)
        }
    }
}

$q    = trim((string) ($_GET['q'] ?? ''));
$stmt = db()->prepare('SELECT id, term, definition FROM glossary_terms WHERE course_slug = ?'
    . ($q !== '' ? ' AND (term LIKE ? OR definition LIKE ?)' : '') . ' ORDER BY term');
$like = '%' . addcslashes($q, '%_\\') . '%';
$stmt->execute($q !== '' ? [$course, $like, $like] : [$course]);
$terms = $stmt->fetchAll();

render_page([
    'title'      => 'glossary.title',
    'active_tab' => 'glossary.terms',            // "<plugin id>.<item id>" from plugin.json
    'permission' => 'course.view',
    'styles'     => ['assets/css/admin.css', plugin_asset('glossary', 'glossary.css')],
], function () use ($terms, $q, $errors, $term, $def) {
    $canEdit = can('glossary.edit'); ?>
  <form class="admin-filter" method="get" role="search">
    <input type="hidden" name="id" value="glossary">
    <div class="search search--admin">
      <i class="bi bi-search" aria-hidden="true"></i>
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('glossary.search')) ?>" aria-label="<?= e(t('glossary.search')) ?>">
    </div>
  </form>

  <div class="glossary<?= $canEdit ? ' glossary--edit' : '' ?>">
    <?php if (!$terms): ?>
      <div class="panel empty">
        <span class="empty__icon"><i class="bi bi-book" aria-hidden="true"></i></span>
        <p><?= e(t($q !== '' ? 'glossary.no_match' : 'glossary.empty')) ?></p>
      </div>
    <?php else: ?>
      <ul class="panel glossary__list">
        <?php foreach ($terms as $row): ?>
          <li class="glossary__item">
            <div>
              <dfn><?= e($row['term']) ?></dfn>
              <p><?= e($row['definition']) ?></p>
            </div>
            <?php if ($canEdit): ?>
              <form method="post" onsubmit="return confirm(this.dataset.ask)" data-ask="<?= e(t('glossary.delete_ask', ['term' => $row['term']])) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="term_id" value="<?= (int) $row['id'] ?>">
                <button class="btn btn-sm btn-ghost" type="submit" aria-label="<?= e(t('glossary.delete') . ': ' . $row['term']) ?>">
                  <i class="bi bi-trash" aria-hidden="true"></i>
                </button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <?php if ($canEdit): ?>
      <form class="panel glossary__form" method="post" action="<?= e(plugin_url('glossary')) ?>">
        <h2><?= e(t('glossary.add_title')) ?></h2>
        <?= csrf_field() ?>
        <?= form_field('term', t('glossary.term'), 'text', $term, $errors['term'] ?? null, ['required' => true, 'maxlength' => 120]) ?>
        <div class="field<?= isset($errors['definition']) ? ' has-error' : '' ?>">
          <label class="field__label" for="f_definition"><?= e(t('glossary.definition')) ?></label>
          <div class="field__control">
            <textarea class="field__input" id="f_definition" name="definition" rows="4" maxlength="2000" required
              <?= isset($errors['definition']) ? 'aria-invalid="true" aria-describedby="f_definition_err"' : '' ?>><?= e($def) ?></textarea>
          </div>
          <?php if (isset($errors['definition'])): ?>
            <small class="field__error" id="f_definition_err"><i class="bi bi-exclamation-circle" aria-hidden="true"></i> <?= e(t($errors['definition'])) ?></small>
          <?php endif; ?>
        </div>
        <button class="btn btn-grad w-100" type="submit"><?= e(t('glossary.add')) ?></button>
      </form>
    <?php endif; ?>
  </div>
<?php });
