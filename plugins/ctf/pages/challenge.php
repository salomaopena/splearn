<?php
/**
 * One challenge: plugin.php?id=ctf&page=challenge&c=ID
 * Statement, lab link, hints (each one lowers the points of a later solve) and the flag form.
 * @var array $plugin
 */
require_once APP_ROOT . '/includes/course.php';

$user   = require_login();
$course = require_course();
$uid    = (int) $user['id'];
$manage = can('ctf.manage');
$c      = ctf_challenge((int) ($_GET['c'] ?? 0), $course['slug'], $manage);
if (!$c) {
    http_response_code(404);
    render_page(['title' => 'errors.not_found_title', 'active_tab' => 'ctf.challenges'], function () { ?>
        <div class="panel empty"><span class="empty__icon"><i class="bi bi-flag" aria-hidden="true"></i></span>
          <h2><?= e(t('errors.not_found_title')) ?></h2><p><?= e(t('errors.not_found_text')) ?></p></div>
    <?php });
    exit;
}
$cid  = (int) $c['id'];
$self = plugin_url('ctf', 'challenge', ['c' => $cid]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
        redirect($self);
    }
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'flag') {
        [$result, $n] = ctf_submit($uid, $c, (string) ($_POST['flag'] ?? ''));
        match ($result) {
            'solved'  => flash('success', t('ctf.right', ['n' => $n])),
            'already' => flash('success', t('ctf.already', ['n' => $n])),
            'wrong'   => flash('danger', t('ctf.wrong', ['n' => $n])),
            default   => flash('warning', t('ctf.wait')),
        };
    } elseif ($action === 'hint') {
        $hid = (int) ($_POST['hint'] ?? 0);
        $s = db()->prepare('SELECT 1 FROM ctf_hints WHERE id = ? AND challenge_id = ?');
        $s->execute([$hid, $cid]);
        if ($s->fetchColumn()) {
            db()->prepare('INSERT IGNORE INTO ctf_unlocks (user_id, hint_id) VALUES (?, ?)')->execute([$uid, $hid]);
        }
        redirect($self . '#h-' . $hid);
    }
    redirect($self);
}

$hints  = ctf_hints($cid, $uid);
$solve  = ctf_solve($uid, $cid);
$now    = ctf_points_now($c, $uid);
[$one]  = ctf_misses($uid, $cid);
$left   = max(0, CTF_MISSES_PER_CHALLENGE - $one);
$solves = db()->prepare("SELECT COUNT(*) FROM ctf_solves s JOIN users u ON u.id = s.user_id AND u.role = 'student' WHERE s.challenge_id = ?");
$solves->execute([$cid]);
$solves = (int) $solves->fetchColumn();

render_page([
    'title'      => 'ctf.tab',
    'active_tab' => 'ctf.challenges',
    'styles'     => [plugin_asset('ctf', 'ctf.css')],
    'actions'    => $manage ? fn() => print '<a class="btn btn-sm btn-ghost" href="' . e(plugin_url('ctf', 'edit', ['c' => $cid])) . '"><i class="bi bi-pencil me-1" aria-hidden="true"></i>' . e(t('ctf.edit')) . '</a>' : null,
], function () use ($c, $hints, $solve, $now, $left, $solves) { ?>
  <nav class="mb-3"><a href="<?= e(plugin_url('ctf')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> <?= e(t('ctf.back')) ?></a></nav>

  <div class="ctf ctf--one">
    <article class="panel panel__body ctf-one">
      <header class="ctf-one__head">
        <?php if ($c['category'] !== ''): ?><span class="ctf-badge"><?= e($c['category']) ?></span><?php endif; ?>
        <?php if (!(int) $c['published']): ?><span class="ctf-badge ctf-badge--draft"><?= e(t('ctf.draft')) ?></span><?php endif; ?>
        <h2 class="h4 mb-0"><?= e($c['title']) ?></h2>
        <span class="ctf-one__pts"><?= (int) $c['points'] ?> <?= e(t('ctf.pts')) ?> · <?= e(t('ctf.solves', ['n' => $solves])) ?></span>
      </header>
      <div class="ctf-one__body"><?= ctf_text_html($c['body']) ?></div>
      <?php if ($c['lab_url']): ?>
        <a class="btn btn-sm btn-ghost" href="<?= e($c['lab_url']) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i><?= e(t('ctf.open_lab')) ?></a>
      <?php endif; ?>
    </article>

    <div class="ctf-side">
      <section class="panel panel__body ctf-flag" aria-labelledby="ctf-flag">
        <h2 class="panel__title" id="ctf-flag"><i class="bi bi-flag" aria-hidden="true"></i> <?= e(t('ctf.flag')) ?></h2>
        <?php if ($solve): ?>
          <p class="ctf-flag__ok mb-0"><i class="bi bi-flag-fill" aria-hidden="true"></i> <?= e(t('ctf.captured_on', ['n' => (int) $solve['points'], 'date' => fmt_date(new DateTimeImmutable($solve['solved_at']))])) ?></p>
        <?php else: ?>
          <form method="post" class="ctf-flag__form" autocomplete="off">
            <?= csrf_field() ?>
            <label class="visually-hidden" for="flag"><?= e(t('ctf.flag')) ?></label>
            <input class="form-control" id="flag" name="flag" maxlength="200" required spellcheck="false" autocapitalize="off" placeholder="SP{...}"<?= $left ? '' : ' disabled' ?>>
            <button class="btn btn-grad" name="action" value="flag"<?= $left ? '' : ' disabled' ?>><?= e(t('ctf.submit')) ?></button>
          </form>
          <small class="text-body-secondary"><?= e(t('ctf.worth_now', ['n' => $now])) ?> · <?= e(t('ctf.tries_left', ['n' => $left])) ?></small>
        <?php endif; ?>
      </section>

      <?php if ($hints): ?>
      <section class="panel panel__body ctf-hints" aria-labelledby="ctf-hints">
        <h2 class="panel__title" id="ctf-hints"><i class="bi bi-lightbulb" aria-hidden="true"></i> <?= e(t('ctf.hints')) ?></h2>
        <ol>
          <?php foreach ($hints as $h): ?>
            <li id="h-<?= (int) $h['id'] ?>">
              <?php if ($h['open']): ?>
                <div class="ctf-hint"><?= ctf_text_html($h['body']) ?></div>
              <?php else: ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="hint" value="<?= (int) $h['id'] ?>">
                  <button class="btn btn-sm btn-ghost" name="action" value="hint"
                    <?php if ((int) $h['cost'] > 0 && !$solve): ?>data-confirm="<?= e(t('ctf.hint_confirm', ['n' => (int) $h['cost']])) ?>"<?php endif; ?>>
                    <i class="bi bi-unlock me-1" aria-hidden="true"></i><?= e((int) $h['cost'] > 0 && !$solve ? t('ctf.hint_cost', ['n' => (int) $h['cost']]) : t('ctf.hint_free')) ?></button>
                </form>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
      </section>
      <?php endif; ?>
    </div>
  </div>
<?php });
