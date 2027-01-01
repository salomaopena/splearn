<?php
/**
 * Every question of the course, lesson by lesson: plugin.php?id=discussion  (&filter=open: without an answer)
 * @var array $plugin
 */
require_once APP_ROOT . '/includes/course.php';

$user   = require_login();
$course = require_course();
$open   = ($_GET['filter'] ?? '') === 'open';
$mod    = can('discussion.moderate');
try {
    $threads = discussion_threads($course['slug'], null, $open);
} catch (PDOException) {
    $threads = [];
}
// Newest activity first is what a teacher needs; students see them in lesson order.
if ($mod) {
    usort($threads, fn($a, $b) => (int) $b['id'] <=> (int) $a['id']);
}
$back = 'plugin.php?id=discussion&page=index' . ($open ? '&filter=open' : '');

render_page([
    'title'      => 'discussion.tab',
    'active_tab' => 'discussion.questions',
], function () use ($threads, $open, $mod, $user, $back, $course) { ?>
  <p class="text-body-secondary"><?= e(t('discussion.intro')) ?></p>
  <nav class="seg dq-filter" aria-label="<?= e(t('discussion.tab')) ?>">
    <a class="seg__item<?= $open ? '' : ' is-active' ?>" href="<?= e(plugin_url('discussion')) ?>"<?= $open ? '' : ' aria-current="true"' ?>><?= e(t('discussion.all')) ?></a>
    <a class="seg__item<?= $open ? ' is-active' : '' ?>" href="<?= e(plugin_url('discussion', 'index', ['filter' => 'open'])) ?>"<?= $open ? ' aria-current="true"' : '' ?>><?= e(t('discussion.open')) ?> <span class="counter"><?= discussion_count($course['slug'], null, true) ?></span></a>
  </nav>
  <?php if (!$threads): ?>
    <div class="panel empty">
      <span class="empty__icon"><i class="bi bi-chat-square-text" aria-hidden="true"></i></span>
      <h2><?= e(t($open ? 'discussion.none_open' : 'discussion.none_title')) ?></h2>
      <p><?= e(t('discussion.none_text')) ?></p>
    </div>
  <?php else: ?>
    <ol class="dq-list dq-list--course">
      <?php foreach ($threads as $t) echo discussion_thread_html($t, $mod, (int) $user['id'], $back, true); ?>
    </ol>
  <?php endif; ?>
<?php });
