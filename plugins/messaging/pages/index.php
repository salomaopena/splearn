<?php
/**
 * Phone alerts: plugin.php?id=messaging
 * Each user links their Telegram (the bot gets a single-use code through /start) or their WhatsApp number
 * (confirmed with a 6-digit code). From then on, their notifications also go there.
 * @var array $plugin
 */
$user = require_login();
$uid  = (int) $user['id'];
$self = plugin_url('messaging');
$tgOn = messaging_ready('telegram');
$waOn = messaging_ready('whatsapp');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
        redirect($self);
    }
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'tg_link' && $tgOn && ($bot = tg_bot_name()) !== '') {
        // Opens Telegram (new tab) with the code; the bot links the chat when the person presses Start.
        redirect('https://t.me/' . rawurlencode($bot) . '?start=' . messaging_code_new($uid, 'telegram'));
    }
    if ($action === 'tg_check' && $tgOn) {
        if (setting_get('messaging.tg_webhook') !== '1') {
            tg_poll();                               // no webhook: read the waiting messages now
        }
        flash(isset(messaging_links($uid)['telegram']) ? 'success' : 'warning',
              t(isset(messaging_links($uid)['telegram']) ? 'messaging.tg_ok' : 'messaging.tg_waiting'));
        redirect($self);
    }
    if ($action === 'wa_start' && $waOn) {
        $phone = wa_phone((string) ($_POST['phone'] ?? ''));
        // One code a minute at most (each message costs the institution).
        $s = db()->prepare("SELECT 1 FROM messaging_codes WHERE user_id = ? AND channel = 'whatsapp' AND expires_at > NOW() + INTERVAL 540 SECOND");
        $s->execute([$uid]);
        if (!$phone) {
            flash('danger', t('messaging.err_phone'));
        } elseif ($s->fetchColumn()) {
            flash('warning', t('messaging.err_wait'));
        } else {
            $code = messaging_code_new($uid, 'whatsapp', $phone);
            $lang = current_lang();
            if (wa_send($phone, t('messaging.wa_code_text', ['code' => $code, 'app' => config('app')['name']]), $lang)) {
                flash('success', t('messaging.wa_code_sent', ['phone' => wa_mask($phone)]));
            } else {
                db()->prepare("DELETE FROM messaging_codes WHERE user_id = ? AND channel = 'whatsapp'")->execute([$uid]);
                flash('danger', t('messaging.err_send'));
            }
        }
        redirect($self . '#wa');
    }
    if ($action === 'wa_verify' && $waOn) {
        [$phone, $err] = messaging_wa_verify($uid, (string) ($_POST['code'] ?? ''));
        flash($phone ? 'success' : 'danger', $phone ? t('messaging.wa_ok') : t($err));
        redirect($self . '#wa');
    }
    if ($action === 'wa_cancel') {
        db()->prepare("DELETE FROM messaging_codes WHERE user_id = ? AND channel = 'whatsapp'")->execute([$uid]);
        redirect($self . '#wa');
    }
    if ($action === 'unlink' && in_array($ch = (string) ($_POST['channel'] ?? ''), MESSAGING_CHANNELS, true)) {
        messaging_unlink($uid, $ch);
        flash('success', t('messaging.unlinked'));
        redirect($self);
    }
    if ($action === 'test') {
        $last = (int) ($_SESSION['messaging_test'] ?? 0);
        if (time() - $last < 60) {
            flash('warning', t('messaging.err_wait'));
        } else {
            $_SESSION['messaging_test'] = time();
            $n = messaging_send($uid, t('messaging.test_text'), current_lang(), absolute_url('plugin.php?id=messaging'));
            flash($n ? 'success' : 'danger', $n ? t('messaging.test_ok') : t('messaging.err_send'));
        }
        redirect($self);
    }
    redirect($self);
}

$links = messaging_links($uid);
$s = db()->prepare("SELECT address FROM messaging_codes WHERE user_id = ? AND channel = 'whatsapp' AND expires_at >= NOW() AND attempts < 5");
$s->execute([$uid]);
$waPending = $s->fetchColumn() ?: null;
$bot = $tgOn ? tg_bot_name() : '';

render_page([
    'title'       => 'messaging.title',
    'styles'      => [plugin_asset('messaging', 'messaging.css')],
], function () use ($tgOn, $waOn, $links, $waPending, $bot) { ?>
  <p class="text-body-secondary"><?= e(t('messaging.intro')) ?></p>

  <?php if (!$tgOn && !$waOn): ?>
    <div class="panel empty">
      <span class="empty__icon"><i class="bi bi-phone-vibrate" aria-hidden="true"></i></span>
      <h2><?= e(t('messaging.off_title')) ?></h2>
      <p><?= e(t('messaging.off_text')) ?></p>
      <?php if (can('messaging.admin')): ?><a class="btn btn-sm btn-grad" href="<?= e(plugin_url('messaging', 'admin')) ?>"><?= e(t('messaging.admin_menu')) ?></a><?php endif; ?>
    </div>
  <?php return; endif; ?>

  <div class="msg">
    <?php if ($tgOn): ?>
    <section class="panel panel__body msg__card" aria-labelledby="msg-tg">
      <h2 class="panel__title" id="msg-tg"><i class="bi bi-telegram" aria-hidden="true"></i> Telegram
        <?php if (isset($links['telegram'])): ?><span class="msg__on"><?= e(t('messaging.linked')) ?></span><?php endif; ?></h2>
      <?php if (isset($links['telegram'])): ?>
        <p class="text-body-secondary"><?= e(t('messaging.tg_linked_text', ['bot' => '@' . $bot])) ?></p>
        <form method="post" class="msg__actions"><?= csrf_field() ?>
          <input type="hidden" name="channel" value="telegram">
          <button class="btn btn-sm btn-ghost" name="action" value="unlink" data-confirm="<?= e(t('messaging.unlink_confirm')) ?>"><i class="bi bi-x-circle me-1" aria-hidden="true"></i><?= e(t('messaging.unlink')) ?></button>
        </form>
      <?php elseif ($bot === ''): ?>
        <p class="text-body-secondary mb-0"><?= e(t('messaging.err_bot')) ?></p>
      <?php else: ?>
        <ol class="msg__steps">
          <li><?= e(t('messaging.tg_step1')) ?></li>
          <li><?= e(t('messaging.tg_step2', ['bot' => '@' . $bot])) ?></li>
          <li><?= e(t('messaging.tg_step3')) ?></li>
        </ol>
        <div class="msg__actions">
          <form method="post" target="_blank"><?= csrf_field() ?>
            <button class="btn btn-sm btn-grad" name="action" value="tg_link"><i class="bi bi-telegram me-1" aria-hidden="true"></i><?= e(t('messaging.tg_open')) ?></button>
          </form>
          <form method="post"><?= csrf_field() ?>
            <button class="btn btn-sm btn-ghost" name="action" value="tg_check"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i><?= e(t('messaging.tg_check')) ?></button>
          </form>
        </div>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($waOn): ?>
    <section class="panel panel__body msg__card" id="wa" aria-labelledby="msg-wa">
      <h2 class="panel__title" id="msg-wa"><i class="bi bi-whatsapp" aria-hidden="true"></i> WhatsApp
        <?php if (isset($links['whatsapp'])): ?><span class="msg__on"><?= e(t('messaging.linked')) ?></span><?php endif; ?></h2>
      <?php if (isset($links['whatsapp'])): ?>
        <p class="text-body-secondary"><?= e(t('messaging.wa_linked_text', ['phone' => wa_mask($links['whatsapp'])])) ?></p>
        <form method="post" class="msg__actions"><?= csrf_field() ?>
          <input type="hidden" name="channel" value="whatsapp">
          <button class="btn btn-sm btn-ghost" name="action" value="unlink" data-confirm="<?= e(t('messaging.unlink_confirm')) ?>"><i class="bi bi-x-circle me-1" aria-hidden="true"></i><?= e(t('messaging.unlink')) ?></button>
        </form>
      <?php elseif ($waPending): ?>
        <p class="text-body-secondary"><?= e(t('messaging.wa_code_sent', ['phone' => wa_mask($waPending)])) ?></p>
        <form method="post" class="msg__row"><?= csrf_field() ?>
          <label class="visually-hidden" for="wa-code"><?= e(t('messaging.wa_code')) ?></label>
          <input class="form-control msg__code" id="wa-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="\d{6}" maxlength="6" required placeholder="000000">
          <button class="btn btn-sm btn-grad" name="action" value="wa_verify"><i class="bi bi-check2 me-1" aria-hidden="true"></i><?= e(t('messaging.wa_confirm')) ?></button>
        </form>
        <form method="post" class="mt-2"><?= csrf_field() ?>
          <button class="btn btn-link btn-sm p-0" name="action" value="wa_cancel"><?= e(t('messaging.wa_other')) ?></button>
        </form>
      <?php else: ?>
        <p class="text-body-secondary"><?= e(t('messaging.wa_text')) ?></p>
        <form method="post" class="msg__row"><?= csrf_field() ?>
          <label class="visually-hidden" for="wa-phone"><?= e(t('messaging.wa_phone')) ?></label>
          <input class="form-control" id="wa-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" required maxlength="20" placeholder="+244 9XX XXX XXX">
          <button class="btn btn-sm btn-grad" name="action" value="wa_start"><i class="bi bi-send me-1" aria-hidden="true"></i><?= e(t('messaging.wa_send_code')) ?></button>
        </form>
        <small class="text-body-secondary"><?= e(t('messaging.wa_phone_hint')) ?></small>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>

  <?php if ($links): ?>
  <section class="panel panel__body mt-3 msg__test" aria-labelledby="msg-test">
    <div>
      <h2 class="panel__title" id="msg-test"><i class="bi bi-bell" aria-hidden="true"></i> <?= e(t('messaging.what_title')) ?></h2>
      <p class="text-body-secondary mb-0"><?= e(t('messaging.what_text')) ?></p>
    </div>
    <form method="post"><?= csrf_field() ?>
      <button class="btn btn-sm btn-ghost" name="action" value="test"><i class="bi bi-send-check me-1" aria-hidden="true"></i><?= e(t('messaging.test')) ?></button>
    </form>
  </section>
  <?php endif; ?>
<?php });
