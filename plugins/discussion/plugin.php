<?php
/**
 * Class questions: a "Questions" tab on every lesson (questions linked to a minute of the video)
 * and a course page with every question (plugin.php?id=discussion). Only listeners here: no output.
 * @var array $plugin this plugin's manifest
 */
require_once APP_ROOT . '/includes/course.php';
require_once __DIR__ . '/lib.php';

$onPage = function (): bool {
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    return str_ends_with($script, '/pages/lessons.php') || (str_ends_with($script, '/plugin.php') && ($_GET['id'] ?? '') === 'discussion');
};

hook_on('layout.head', function () use ($onPage) {
    if ($onPage()) {
        echo '<link href="' . e(asset_url(plugin_asset('discussion', 'discussion.css'))) . '" rel="stylesheet">' . "\n";
    }
});

hook_on('layout.footer', function () use ($onPage) {
    if ($onPage()) {
        echo '<script src="' . e(asset_url(plugin_asset('discussion', 'discussion.js'))) . '" defer></script>' . "\n";
    }
});

hook_on('lesson.tabs', function (array $e) {
    $n = discussion_count($e['course'], $e['lesson']); ?>
      <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#paneQuestions" type="button" role="tab" aria-controls="paneQuestions" aria-selected="false"><?= e(t('discussion.tab')) ?> <span class="counter"><?= $n ?></span></button>
      </li>
<?php });

hook_on('lesson.panes', function (array $e) {
    $moderator = can('discussion.moderate');
    $back      = 'pages/lessons.php?course=' . rawurlencode($e['course']) . '&l=' . rawurlencode($e['lesson']);
    try {
        $threads = discussion_threads($e['course'], $e['lesson']);
    } catch (PDOException) {
        $threads = [];
    } ?>
      <div class="tab-pane fade" id="paneQuestions" role="tabpanel" tabindex="0">
        <form method="post" action="<?= e(plugin_url('discussion', 'post')) ?>" class="dq-ask">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="ask">
          <input type="hidden" name="course" value="<?= e($e['course']) ?>">
          <input type="hidden" name="lesson" value="<?= e($e['lesson']) ?>">
          <input type="hidden" name="time" value="0" id="dqTime">
          <label class="form-label" for="dqBody"><?= e(t('discussion.ask_label')) ?> <span class="dq-time dq-time--now" id="dqTimeLabel">0:00</span></label>
          <textarea class="form-control" id="dqBody" name="body" rows="2" maxlength="<?= DISCUSSION_MAX_BODY ?>" required placeholder="<?= e(t('discussion.ask_ph')) ?>"></textarea>
          <div class="dq-ask__bar">
            <small class="text-body-secondary"><?= e(t('discussion.ask_hint')) ?></small>
            <button class="btn btn-sm btn-grad"><i class="bi bi-send me-1" aria-hidden="true"></i><?= e(t('discussion.ask')) ?></button>
          </div>
        </form>
        <?php if (!$threads): ?>
          <p class="lesson__meta"><?= e(t('discussion.none_lesson')) ?></p>
        <?php else: ?>
          <ol class="dq-list" id="dqList" data-near="<?= e(t('discussion.near')) ?>">
            <?php foreach ($threads as $t) echo discussion_thread_html($t, $moderator, (int) $e['user_id'], $back); ?>
          </ol>
        <?php endif; ?>
      </div>
<?php });

// Teachers see the questions still without an answer on the tab.
hook_on('menus', function (array $menus): array {
    $slug = current_course_slug();
    if (!$slug || !can('discussion.moderate')) {
        return $menus;
    }
    foreach ($menus['tabs'] as &$tab) {
        if ($tab['id'] === 'discussion.questions') {
            $tab['count'] = discussion_count($slug, null, true) ?: null;
        }
    }
    return $menus;
});
