<?php
/**
 * Challenges tab: plugin.php?id=ctf
 * The course's challenges by category, the user's score and the scoreboard.
 * Teachers (ctf.manage) also see drafts and the "New challenge" button.
 * @var array $plugin
 */
require_once APP_ROOT . '/includes/course.php';

$user   = require_login();
$course = require_course();
$slug   = $course['slug'];
$uid    = (int) $user['id'];
$manage = can('ctf.manage');
$self   = plugin_url('ctf');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
        redirect($self);
    }
    if (($_POST['action'] ?? '') === 'hide') {
        if (!empty($_POST['hidden'])) {
            db()->prepare('INSERT IGNORE INTO ctf_hidden (user_id) VALUES (?)')->execute([$uid]);
        } else {
            db()->prepare('DELETE FROM ctf_hidden WHERE user_id = ?')->execute([$uid]);
        }
        flash('success', t('ctf.saved'));
    }
    redirect($self . '#board');
}

$list   = ctf_challenges($slug, $uid, $manage);
$board  = ctf_board($slug, $uid, $manage);
$hidden = ctf_hidden($uid);
$score  = array_sum(array_map(fn($c) => (int) $c['mine'], $list));
$solved = count(array_filter($list, fn($c) => $c['mine'] !== null));
$total  = count(array_filter($list, fn($c) => (int) $c['published']));
$myRank = null;
foreach ($board as $r) {
    if ($r['me']) {
        $myRank = $r['rank'];
    }
}
$byCat = [];
foreach ($list as $c) {
    $byCat[$c['category'] !== '' ? $c['category'] : t('ctf.no_category')][] = $c;
}

render_page([
    'title'      => 'ctf.tab',
    'active_tab' => 'ctf.challenges',
    'styles'     => [plugin_asset('ctf', 'ctf.css')],
    'actions'    => $manage ? fn() => print '<a class="btn btn-sm btn-grad" href="' . e(plugin_url('ctf', 'edit')) . '"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>' . e(t('ctf.new')) . '</a>' : null,
], function () use ($list, $byCat, $board, $hidden, $score, $solved, $total, $myRank, $manage) { ?>
  <p class="text-body-secondary"><?= e(t('ctf.intro')) ?></p>

  <?php if (!$list): ?>
    <div class="panel empty">
      <span class="empty__icon"><i class="bi bi-flag" aria-hidden="true"></i></span>
      <h2><?= e(t('ctf.empty_title')) ?></h2>
      <p><?= e(t($manage ? 'ctf.empty_teacher' : 'ctf.empty_text')) ?></p>
    </div>
  <?php return; endif; ?>

  <div class="ctf">
    <div class="ctf__main">
      <section class="ctf-stats" aria-label="<?= e(t('ctf.your_score')) ?>">
        <div class="ctf-stat"><strong><?= $score ?></strong><span><?= e(t('ctf.points')) ?></span></div>
        <div class="ctf-stat"><strong><?= $solved ?>/<?= $total ?></strong><span><?= e(t('ctf.solved')) ?></span></div>
        <div class="ctf-stat"><strong><?= $myRank ? '#' . $myRank : '—' ?></strong><span><?= e(t('ctf.rank')) ?></span></div>
      </section>

      <?php foreach ($byCat as $cat => $items): ?>
        <section class="ctf-cat" aria-label="<?= e($cat) ?>">
          <h2 class="h6 ctf-cat__title"><?= e($cat) ?></h2>
          <div class="ctf-grid">
            <?php foreach ($items as $c): $done = $c['mine'] !== null; ?>
              <a class="panel ctf-card<?= $done ? ' is-solved' : '' ?><?= (int) $c['published'] ? '' : ' is-draft' ?>" href="<?= e(plugin_url('ctf', 'challenge', ['c' => $c['id']])) ?>">
                <span class="ctf-card__pts"><?= (int) $c['points'] ?> <small><?= e(t('ctf.pts')) ?></small></span>
                <strong class="ctf-card__title"><?= e($c['title']) ?></strong>
                <span class="ctf-card__meta">
                  <?php if ($done): ?><span class="ctf-card__ok"><i class="bi bi-flag-fill" aria-hidden="true"></i> <?= e(t('ctf.captured', ['n' => (int) $c['mine']])) ?></span>
                  <?php elseif (!(int) $c['published']): ?><span class="ctf-badge"><?= e(t('ctf.draft')) ?></span>
                  <?php endif; ?>
                  <span><?= e(t('ctf.solves', ['n' => (int) $c['solves']])) ?></span>
                </span>
              </a>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endforeach; ?>
    </div>

    <aside class="panel ctf-board" id="board" aria-labelledby="ctf-board">
      <div class="panel__head"><h2 class="panel__title" id="ctf-board"><i class="bi bi-trophy" aria-hidden="true"></i> <?= e(t('ctf.board')) ?></h2></div>
      <?php if (!$board): ?>
        <p class="panel__body text-body-secondary mb-0"><?= e(t('ctf.board_empty')) ?></p>
      <?php else: ?>
        <ol class="ctf-rank">
          <?php foreach ($board as $r): ?>
            <li class="<?= $r['me'] ? 'is-me' : '' ?>">
              <span class="ctf-rank__n"><?= $r['rank'] ?></span>
              <span class="ctf-rank__who"><?= e($r['me'] ? t('ctf.you') : $r['name']) ?></span>
              <span class="ctf-rank__pts"><?= $r['score'] ?></span>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
      <?php if (!$manage): ?>
        <form method="post" class="panel__body ctf-board__privacy">
          <?= csrf_field() ?><input type="hidden" name="action" value="hide">
          <label class="form-check-label d-flex gap-2 align-items-start">
            <input class="form-check-input mt-1" type="checkbox" name="hidden" value="1"<?= $hidden ? ' checked' : '' ?> onchange="this.form.requestSubmit()">
            <span><?= e(t('ctf.hide_me')) ?></span>
          </label>
          <noscript><button class="btn btn-sm btn-ghost mt-2"><?= e(t('ctf.save')) ?></button></noscript>
        </form>
      <?php else: ?>
        <p class="panel__body text-body-secondary small mb-0"><?= e(t('ctf.board_teacher')) ?></p>
      <?php endif; ?>
    </aside>
  </div>
<?php });
