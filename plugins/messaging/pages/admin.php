<?php
/**
 * Admin → Phone alerts: plugin.php?id=messaging&page=admin (permission "messaging.admin"; admins have it).
 * Shows whether each channel is set up, how many people linked it, and the last error. Tokens are never shown:
 * they live in config/messaging.local.php (see plugins/messaging/README.md).
 * @var array $plugin
 */
$user = require_login();
$self = plugin_url('messaging', 'admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && can('messaging.admin')) {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
        redirect($self);
    }
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'webhook_on' && messaging_ready('telegram')) {
        $url = tg_webhook_url();
        if (!str_starts_with($url, 'https://')) {
            flash('danger', t('messaging.err_https'));
        } elseif (tg_call('setWebhook', ['url' => $url, 'secret_token' => tg_webhook_secret(), 'allowed_updates' => ['message'], 'drop_pending_updates' => false]) !== null) {
            setting_set('messaging.tg_webhook', '1');
            flash('success', t('messaging.webhook_on_ok'));
        } else {
            flash('danger', t('messaging.err_send'));
        }
    } elseif ($action === 'webhook_off' && messaging_ready('telegram')) {
        if (tg_call('deleteWebhook') !== null) {
            setting_set('messaging.tg_webhook', '0');
            flash('success', t('messaging.webhook_off_ok'));
        } else {
            flash('danger', t('messaging.err_send'));
        }
    } elseif ($action === 'poll' && messaging_ready('telegram')) {
        $n = tg_poll();
        flash($n === null ? 'danger' : 'success', $n === null ? t('messaging.err_send') : t('messaging.poll_ok', ['n' => $n]));
    } elseif ($action === 'bot_refresh' && messaging_ready('telegram')) {
        setting_set('messaging.tg_bot', '');
        flash(tg_bot_name() !== '' ? 'success' : 'danger', tg_bot_name() !== '' ? t('messaging.bot_ok', ['bot' => '@' . tg_bot_name()]) : t('messaging.err_send'));
    } elseif ($action === 'clear_error') {
        setting_set('messaging.last_error', '');
    }
    redirect($self);
}

$counts  = db()->query('SELECT channel, COUNT(*) FROM messaging_links GROUP BY channel')->fetchAll(PDO::FETCH_KEY_PAIR);
$cfg     = messaging_config();
$webhook = setting_get('messaging.tg_webhook') === '1';
$error   = messaging_error();

render_page([
    'title'      => 'messaging.admin_title',
    'permission' => 'messaging.admin',
    'styles'     => ['assets/css/admin.css', plugin_asset('messaging', 'messaging.css')],
], function () use ($counts, $cfg, $webhook, $error) {
    $tg = messaging_ready('telegram');
    $wa = messaging_ready('whatsapp'); ?>
  <p class="text-body-secondary"><?= e(t('messaging.admin_intro')) ?></p>

  <div class="msg">
    <section class="panel panel__body msg__card" aria-labelledby="adm-tg">
      <h2 class="panel__title mb-3" id="adm-tg"><i class="bi bi-telegram" aria-hidden="true"></i> Telegram</h2>
      <ul class="facts">
        <li><span><?= e(t('messaging.state')) ?></span><strong><?= e(t($tg ? 'messaging.ready' : 'messaging.not_ready')) ?></strong></li>
        <?php if ($tg): ?>
          <li><span><?= e(t('messaging.bot')) ?></span><strong><?= e(($b = tg_bot_name()) !== '' ? '@' . $b : '—') ?></strong></li>
          <li><span><?= e(t('messaging.receive')) ?></span><strong><?= e(t($webhook ? 'messaging.mode_webhook' : 'messaging.mode_poll')) ?></strong></li>
        <?php endif; ?>
        <li><span><?= e(t('messaging.people')) ?></span><strong><?= (int) ($counts['telegram'] ?? 0) ?></strong></li>
      </ul>
      <?php if ($tg): ?>
        <p class="text-body-secondary mt-3"><?= e(t($webhook ? 'messaging.webhook_text_on' : 'messaging.webhook_text_off')) ?></p>
        <form method="post" class="msg__actions"><?= csrf_field() ?>
          <?php if ($webhook): ?>
            <button class="btn btn-sm btn-ghost" name="action" value="webhook_off"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i><?= e(t('messaging.webhook_off')) ?></button>
          <?php else: ?>
            <button class="btn btn-sm btn-grad" name="action" value="webhook_on"><i class="bi bi-lightning me-1" aria-hidden="true"></i><?= e(t('messaging.webhook_on')) ?></button>
            <button class="btn btn-sm btn-ghost" name="action" value="poll"><i class="bi bi-inbox me-1" aria-hidden="true"></i><?= e(t('messaging.poll')) ?></button>
          <?php endif; ?>
          <button class="btn btn-sm btn-ghost" name="action" value="bot_refresh"><i class="bi bi-robot me-1" aria-hidden="true"></i><?= e(t('messaging.bot_refresh')) ?></button>
        </form>
        <small class="text-body-secondary d-block mt-2"><?= e(t('messaging.webhook_url')) ?> <code><?= e(tg_webhook_url()) ?></code></small>
      <?php else: ?>
        <p class="text-body-secondary mt-3 mb-0"><?= e(t('messaging.tg_setup')) ?></p>
      <?php endif; ?>
    </section>

    <section class="panel panel__body msg__card" aria-labelledby="adm-wa">
      <h2 class="panel__title mb-3" id="adm-wa"><i class="bi bi-whatsapp" aria-hidden="true"></i> WhatsApp</h2>
      <ul class="facts">
        <li><span><?= e(t('messaging.state')) ?></span><strong><?= e(t($wa ? 'messaging.ready' : 'messaging.not_ready')) ?></strong></li>
        <?php if ($wa): ?>
          <li><span><?= e(t('messaging.template')) ?></span><strong><code><?= e($cfg['whatsapp']['template']) ?></code></strong></li>
        <?php endif; ?>
        <li><span><?= e(t('messaging.people')) ?></span><strong><?= (int) ($counts['whatsapp'] ?? 0) ?></strong></li>
      </ul>
      <p class="text-body-secondary mt-3 mb-0"><?= e(t('messaging.wa_setup', ['template' => $cfg['whatsapp']['template']])) ?></p>
    </section>
  </div>

  <?php if ($error): ?>
    <section class="panel panel__body mt-3 msg__error" aria-labelledby="adm-err">
      <div>
        <h2 class="panel__title" id="adm-err"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> <?= e(t('messaging.last_error')) ?></h2>
        <code><?= e($error) ?></code>
      </div>
      <form method="post"><?= csrf_field() ?><button class="btn btn-sm btn-ghost" name="action" value="clear_error"><?= e(t('messaging.clear')) ?></button></form>
    </section>
  <?php endif; ?>

  <section class="panel panel__body mt-3" aria-labelledby="adm-cfg">
    <h2 class="panel__title mb-2" id="adm-cfg"><i class="bi bi-file-earmark-code" aria-hidden="true"></i> config/messaging.local.php</h2>
    <p class="text-body-secondary"><?= e(t('messaging.config_text')) ?></p>
<pre class="msg__pre"><code>&lt;?php
return [
    'telegram' =&gt; ['token' =&gt; '123456789:AA…'],
    'whatsapp' =&gt; ['token' =&gt; 'EAAG…', 'phone_id' =&gt; '1234567890', 'template' =&gt; 'sp_notification'],
];</code></pre>
  </section>
<?php });
