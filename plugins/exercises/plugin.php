<?php
/**
 * Code exercises. Loads the library and adds an "Exercises" tab under the video of lessons that have exercises.
 * Emits "exercise.passed" (user_id, course, exercise) the first time a student passes an exercise.
 * @var array $plugin this plugin's manifest
 */
require_once __DIR__ . '/lib.php';

/** Exercises of the lesson being drawn (computed once per request). */
function exercises_lesson_cache(array $e): array
{
    static $cache = [];
    $key = $e['course'] . '/' . $e['lesson'];
    try {
        return $cache[$key] ??= exercises_for_lesson($e['course'], $e['lesson'], (int) $e['user_id']);
    } catch (PDOException) {
        return [];
    }
}

hook_on('lesson.tabs', function (array $e) {
    $list = exercises_lesson_cache($e);
    if (!$list) {
        return;
    } ?>
      <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#paneExercises" type="button" role="tab" aria-controls="paneExercises" aria-selected="false"><?= e(t('exercises.tab')) ?> <span class="counter"><?= count($list) ?></span></button>
      </li>
<?php });

hook_on('lesson.panes', function (array $e) {
    $list = exercises_lesson_cache($e);
    if (!$list) {
        return;
    } ?>
      <div class="tab-pane fade" id="paneExercises" role="tabpanel" tabindex="0">
        <ul class="list-unstyled d-grid gap-2 mb-0">
          <?php foreach ($list as $x): ?>
            <li>
              <a class="d-flex flex-wrap align-items-center gap-2 p-2 rounded-3 border" href="<?= e(plugin_url('exercises', 'exercise', ['x' => $x['id']])) ?>">
                <i class="bi <?= $x['passed'] ? 'bi-check-circle-fill text-success' : 'bi-code-square' ?>" aria-hidden="true"></i>
                <span class="fw-semibold"><?= e($x['title']) ?></span>
                <small class="text-body-secondary"><?= e(exercises_lang_label($x['lang'])) ?><?= $x['passed'] ? ' · ' . e(t('exercises.done')) : '' ?></small>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
<?php });
