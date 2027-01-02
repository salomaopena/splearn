<?php
/**
 * Admin → E-mail (permission "mail.manage"; admins have it): shows how e-mail is sent and sends a test message.
 * Settings live in config/app.php 'mail' and config/mail.local.php (password); see docs/MAIL.md.
 * The password is never shown.
 */
require __DIR__ . '/../../includes/layout.php';

$user   = require_login();
$cfg    = mail_config();
$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && can('mail.manage')) {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
        redirect(url('pages/admin/mail.php'));
    }
    $to = trim((string) ($_POST['to'] ?? '')) ?: $user['email'];
    $ok = send_mail($to, t('mail.test_subject', ['app' => config('app')['name']]),
        t('mail.test_body', ['name' => $user['name'], 'driver' => $cfg['driver'], 'date' => date('Y-m-d H:i')]));
    $result = $ok ? ['success', t('mail.test_ok', ['to' => $to])] : ['danger', t('mail.test_fail', ['error' => mail_last_error() ?? '?'])];
}

/** Last messages written by the 'log' driver: recipient and subject only. */
$logged = [];
$logFile = APP_ROOT . '/storage/mail.log';
if ($cfg['driver'] === 'log' && is_file($logFile)) {
    $tail = file_get_contents($logFile, false, null, max(0, filesize($logFile) - 20000));
    preg_match_all('/^==== (\S+)\nTo: (.*)\nSubject: (.*)$/m', (string) $tail, $m, PREG_SET_ORDER);
    $logged = array_reverse(array_slice($m, -10));
}

render_page([
    'title'      => 'mail.admin_title',
    'permission' => 'mail.manage',
    'styles'     => ['assets/css/admin.css'],
], function () use ($cfg, $result, $logged, $user) {
    $s = $cfg['smtp']; ?>
  <p class="text-body-secondary"><?= e(t('mail.admin_intro')) ?></p>
  <?php if (!config('app')['public_url']): ?>
    <div class="flash flash--warning"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span><?= e(t('mail.no_public_url')) ?></span></div>
  <?php endif; ?>
  <?php if ($result): ?>
    <div class="flash flash--<?= e($result[0]) ?>" role="status"><i class="bi <?= $result[0] === 'success' ? 'bi-check2-circle' : 'bi-exclamation-octagon' ?>" aria-hidden="true"></i><span><?= e($result[1]) ?></span></div>
  <?php endif; ?>

  <div class="row g-3">
    <div class="col-lg-6">
      <section class="panel panel__body h-100">
        <h2 class="panel__title mb-3"><i class="bi bi-gear" aria-hidden="true"></i> <?= e(t('mail.current')) ?></h2>
        <ul class="facts">
          <li><span><?= e(t('mail.driver')) ?></span><strong><code><?= e($cfg['driver']) ?></code></strong></li>
          <li><span><?= e(t('mail.from')) ?></span><strong><?= e(trim($cfg['from_name'] . ' <' . $cfg['from'] . '>')) ?></strong></li>
          <?php if ($cfg['driver'] === 'smtp'): ?>
            <li><span><?= e(t('mail.server')) ?></span><strong><code><?= e($s['host'] . ':' . $s['port']) ?></code> · <?= e($s['encryption']) ?></strong></li>
            <li><span><?= e(t('mail.user')) ?></span><strong><?= e($s['user'] !== '' ? $s['user'] : '—') ?></strong></li>
            <li><span><?= e(t('mail.password')) ?></span><strong><?= e($s['pass'] !== '' ? t('mail.password_set') : t('mail.password_missing')) ?></strong></li>
          <?php endif; ?>
        </ul>
        <p class="text-body-secondary mt-3 mb-0"><?= e(t('mail.driver_' . (in_array($cfg['driver'], ['log', 'mail', 'smtp'], true) ? $cfg['driver'] : 'log'))) ?></p>
      </section>
    </div>
    <div class="col-lg-6">
      <section class="panel panel__body h-100">
        <h2 class="panel__title mb-3"><i class="bi bi-send" aria-hidden="true"></i> <?= e(t('mail.test_title')) ?></h2>
        <form method="post" class="mail-test">
          <?= csrf_field() ?>
          <label class="form-label fw-semibold" for="mail-to"><?= e(t('mail.test_to')) ?></label>
          <div class="mail-test__row">
            <input class="form-control" type="email" id="mail-to" name="to" value="<?= e($user['email']) ?>" required>
            <button class="btn btn-grad" type="submit"><i class="bi bi-send me-1" aria-hidden="true"></i><?= e(t('mail.test_send')) ?></button>
          </div>
        </form>
      </section>
    </div>
  </div>

  <?php if ($cfg['driver'] === 'log'): ?>
    <section class="panel mt-3">
      <div class="panel__head"><h2 class="panel__title"><i class="bi bi-journal-text" aria-hidden="true"></i> <?= e(t('mail.log_title')) ?></h2><code>storage/mail.log</code></div>
      <?php if (!$logged): ?>
        <p class="panel__body text-body-secondary mb-0"><?= e(t('mail.log_empty')) ?></p>
      <?php else: ?>
        <ul class="notif-list">
          <?php foreach ($logged as [, $date, $to, $subject]): ?>
            <li class="notif"><span class="notif__icon" aria-hidden="true"><i class="bi bi-envelope"></i></span>
              <span class="notif__text"><?= e($subject) ?> → <?= e($to) ?></span>
              <time class="notif__time"><?= e(str_replace('T', ' ', substr($date, 0, 16))) ?></time></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  <?php endif; ?>
<?php });
