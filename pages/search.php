<?php
/**
 * Search (box in the top bar): courses, modules and lessons, quizzes, and the user's own notes.
 * Case and accents are ignored. Plugins add results with the filter "search.results"
 * (each result: ['group' => '...', 'title' => '...', 'text' => '...', 'url' => '...', 'icon' => 'bi-...']).
 *   pages/search.php?q=html
 */
require __DIR__ . '/../includes/layout.php';

$user = require_login();
$q    = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 100));
$norm = fn(string $s) => quiz_normalize($s);
$nq   = $norm($q);
$hit  = fn(string ...$texts) => $nq !== '' && array_filter($texts, fn($t) => str_contains($norm($t), $nq));

$results = [];
if (mb_strlen($nq) >= 2) {
    foreach (courses_visible() as $slug => $c) {
        $title = tr($c['title']);
        $cUrl  = 'pages/overview.php?course=' . rawurlencode($slug);
        if ($hit($title, tr($c['lead'] ?? ''), implode(' ', (array) ($c['tags'] ?? [])), (string) ($c['instructor'] ?? ''))) {
            $results[] = ['group' => 'search.g_courses', 'icon' => 'bi-mortarboard', 'title' => $title,
                          'text' => tr($c['lead'] ?? ''), 'url' => $cUrl];
        }
        foreach ($c['modules'] as $m => $module) {
            if ($hit(tr($module['title']))) {
                $results[] = ['group' => 'search.g_lessons', 'icon' => 'bi-collection', 'title' => tr($module['title']),
                              'text' => t('editor.module_n', ['n' => $m + 1]) . ' · ' . $title,
                              'url' => 'pages/lessons.php?course=' . rawurlencode($slug) . '&l=' . rawurlencode($module['lessons'][0]['id'])];
            }
            foreach ($module['lessons'] as $n => $l) {
                if ($hit(tr($l['title']), $l['id'])) {
                    $results[] = ['group' => 'search.g_lessons', 'icon' => 'bi-play-btn', 'title' => tr($l['title']),
                                  'text' => ($m + 1) . '.' . ($n + 1) . ' · ' . tr($module['title']) . ' · ' . $title,
                                  'url' => 'pages/lessons.php?course=' . rawurlencode($slug) . '&l=' . rawurlencode($l['id'])];
                }
            }
            if (isset($module['quiz']) && $hit(tr($module['quiz']['title']))) {
                $results[] = ['group' => 'search.g_quizzes', 'icon' => 'bi-patch-question', 'title' => tr($module['quiz']['title']),
                              'text' => t('editor.module_n', ['n' => $m + 1]) . ' · ' . $title,
                              'url' => 'pages/quizzes.php?course=' . rawurlencode($slug) . '&id=' . rawurlencode($module['quiz']['id'])];
            }
        }
    }
    // Own notes (the database collation already ignores case and accents).
    try {
        $stmt = db()->prepare('SELECT course_slug, lesson_id, time_seconds, body FROM lesson_notes WHERE user_id = ? AND body LIKE ? ORDER BY created_at DESC LIMIT 30');
        $stmt->execute([$user['id'], '%' . addcslashes($q, '%_\\') . '%']);
        foreach ($stmt->fetchAll() as $n) {
            $c      = course_find($n['course_slug']);
            $lesson = $c ? course_lesson($n['lesson_id'], $c) : null;
            if (!$lesson) continue;
            $results[] = ['group' => 'search.g_notes', 'icon' => 'bi-journal-text', 'title' => tr($lesson['title']) . ' · ' . gmdate($n['time_seconds'] >= 3600 ? 'G:i:s' : 'i:s', (int) $n['time_seconds']),
                          'text' => mb_strimwidth($n['body'], 0, 160, '…'),
                          'url' => 'pages/lessons.php?course=' . rawurlencode($n['course_slug']) . '&l=' . rawurlencode($n['lesson_id'])];
        }
    } catch (PDOException) {
    }
    $results = hook_filter('search.results', $results, ['q' => $q, 'user_id' => $user['id']]);
}

$groups = [];
foreach (array_slice($results, 0, 200) as $r) {
    $groups[$r['group']][] = $r;
}

/** Marks the first match in a text (when the match does not depend on accents). */
$mark = function (string $text) use ($q): string {
    $pos = $q !== '' ? mb_stripos($text, $q) : false;
    if ($pos === false) return e($text);
    return e(mb_substr($text, 0, $pos)) . '<mark>' . e(mb_substr($text, $pos, mb_strlen($q))) . '</mark>' . e(mb_substr($text, $pos + mb_strlen($q)));
};

render_page([
    'title' => 'search.title',
], function () use ($q, $nq, $groups, $results, $mark) { ?>
  <form class="search-page" method="get" role="search">
    <label class="visually-hidden" for="search-q"><?= e(t('app.search')) ?></label>
    <i class="bi bi-search" aria-hidden="true"></i>
    <input class="form-control" type="search" id="search-q" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('app.search_hint')) ?>" autofocus maxlength="100">
    <button class="btn btn-grad" type="submit"><?= e(t('app.search')) ?></button>
  </form>

  <?php if (mb_strlen($nq) < 2): ?>
    <p class="text-body-secondary"><?= e(t('search.hint')) ?></p>
  <?php elseif (!$results): ?>
    <div class="panel empty">
      <span class="empty__icon"><i class="bi bi-search" aria-hidden="true"></i></span>
      <h2><?= e(t('search.none_title', ['q' => $q])) ?></h2>
      <p><?= e(t('search.none_text')) ?></p>
    </div>
  <?php else: ?>
    <p class="text-body-secondary" role="status"><?= e(t('search.count', ['n' => count($results), 'q' => $q])) ?></p>
    <?php foreach ($groups as $group => $items): ?>
      <section class="panel mb-3" aria-labelledby="g-<?= e(md5($group)) ?>">
        <div class="panel__head"><h2 class="panel__title" id="g-<?= e(md5($group)) ?>"><?= e(t($group)) ?> <span class="counter"><?= count($items) ?></span></h2></div>
        <ul class="search-results">
          <?php foreach ($items as $r): ?>
            <li>
              <span class="next-list__icon" aria-hidden="true"><i class="bi <?= e($r['icon'] ?? 'bi-dot') ?>"></i></span>
              <div class="next-list__body">
                <a href="<?= e(url($r['url'])) ?>"><?= $mark($r['title']) ?></a>
                <?php if (($r['text'] ?? '') !== ''): ?><small><?= $mark($r['text']) ?></small><?php endif; ?>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endforeach; ?>
  <?php endif; ?>
<?php });
