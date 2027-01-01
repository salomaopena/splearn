<?php
/**
 * Plugins and licence (admin only): see every plugin found in plugins/, switch them on or off,
 * and install, check or remove the licence key of the paid modules.
 */
require __DIR__ . '/../../includes/layout.php';

require_login();
$found = plugins_discover();

/* ---------- Licence key: paste and activate, or remove ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && can('plugins.manage') && in_array($_POST['action'] ?? '', ['license_install', 'license_remove'], true)) {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
    } elseif ($_POST['action'] === 'license_remove') {
        if (license_remove()) {
            error_log('[license] removed by user ' . current_user()['id']);
            flash('success', t('license.removed'));
        } else {
            flash('danger', t('license.err_write'));
        }
    } else {
        $host  = preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
        $state = license_install((string) ($_POST['license_key'] ?? ''), $_SERVER['HTTP_HOST'] ?? '');
        if (in_array($state, ['valid', 'grace'], true)) {
            $lic = license_verify((string) file_get_contents(config('license')['file']), config('license')['public_key'], null, (int) config('license')['grace_days'])['license'];
            error_log('[license] ' . ($lic['id'] ?? '?') . ' installed by user ' . current_user()['id']);
            flash('success', t('license.installed', ['licensee' => (string) ($lic['licensee'] ?? '')]));
        } else {
            flash('danger', t('license.err_' . $state, ['host' => $host]));
        }
    }
    redirect(current_url_with([]));
}

/* ---------- Enable / disable ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && can('plugins.manage')) {
    $id     = (string) ($_POST['id'] ?? '');
    $action = $_POST['action'] ?? '';
    $m      = $found[$id] ?? null;

    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
    } elseif (!$m || !in_array($action, ['enable', 'disable'], true)) {
        flash('danger', t('admin.invalid'));
    } elseif ($action === 'disable') {
        plugin_disable(db(), $id);
        flash('success', t('plugins.disabled', ['name' => tr($m['name'])]));
    } elseif (in_array(plugin_state($m), ['invalid', 'incompatible'], true)) {
        flash('danger', t('admin.invalid'));
    } else {
        try {
            $applied = plugin_enable(db(), $m);
            flash('success', t('plugins.enabled', ['name' => tr($m['name'])])
                . ($applied ? ' ' . t('plugins.migrations', ['n' => count($applied)]) : ''));
        } catch (PDOException $e) {
            error_log("[plugin $id] enable failed: " . $e->getMessage());
            flash('danger', t('plugins.enable_failed'));
        }
    }
    redirect(current_url_with([]));
}

$license = license_status();
$states  = [
    'active'        => ['success', 'bi-check-circle'],
    'disabled'      => ['secondary', 'bi-pause-circle'],
    'needs_license' => ['warning', 'bi-key'],
    'incompatible'  => ['danger', 'bi-exclamation-triangle'],
    'invalid'       => ['danger', 'bi-x-octagon'],
];

render_page([
    'title'      => 'plugins.title',
    'permission' => 'plugins.manage',
    'styles'     => ['assets/css/admin.css'],
], function () use ($found, $license, $states) {
    $lic = $license['license']; ?>
  <p class="text-body-secondary"><?= e(t('plugins.intro')) ?></p>

  <section class="panel plugin-license" aria-labelledby="lic-title">
    <h2 id="lic-title" class="plugin-license__title"><i class="bi bi-key" aria-hidden="true"></i> <?= e(t('license.title')) ?></h2>
    <p class="plugin-license__state plugin-license__state--<?= e($license['state']) ?>">
      <?= e(t('license.state_' . $license['state'], [
          'date'  => $lic['expires'] ?? '',
          'until' => isset($lic['expires']) ? date('Y-m-d', strtotime($lic['expires'] . ' +' . (int) config('license')['grace_days'] . ' days')) : '',
      ])) ?>
    </p>
    <?php if ($lic): ?>
      <dl class="plugin-license__facts">
        <div><dt><?= e(t('license.licensee')) ?></dt><dd><?= e((string) ($lic['licensee'] ?? '')) ?></dd></div>
        <div><dt><?= e(t('license.expires')) ?></dt><dd><?= e($lic['expires'] ?? t('license.never')) ?></dd></div>
        <div><dt><?= e(t('license.features')) ?></dt><dd><code><?= e(implode(', ', $lic['features'])) ?></code></dd></div>
        <div><dt><?= e(t('license.domains')) ?></dt><dd><?= e(implode(', ', (array) ($lic['domains'] ?? []))) ?></dd></div>
      </dl>
    <?php endif; ?>
    <form method="post" class="plugin-license__form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="license_install">
      <label class="form-label" for="license_key"><?= e(t($lic ? 'license.key_replace' : 'license.key_label')) ?></label>
      <textarea class="form-control" id="license_key" name="license_key" rows="3" required maxlength="8192" spellcheck="false"
                autocomplete="off" autocapitalize="off" placeholder="SP1.eyJ2IjoxLCJpZCI6…" aria-describedby="license_help"></textarea>
      <p id="license_help" class="plugin-license__hint"><?= e(t('license.key_help')) ?></p>
      <div class="plugin-license__actions">
        <button class="btn btn-grad" type="submit"><i class="bi bi-unlock" aria-hidden="true"></i> <?= e(t('license.activate')) ?></button>
      </div>
    </form>
    <?php if (is_file(config('license')['file'])): ?>
      <form method="post" class="plugin-license__remove" data-confirm="<?= e(t('license.remove_confirm')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="license_remove">
        <button class="btn btn-ghost btn-sm" type="submit"><i class="bi bi-trash" aria-hidden="true"></i> <?= e(t('license.remove')) ?></button>
      </form>
    <?php endif; ?>
  </section>

  <?php if (!$found): ?>
    <div class="panel empty"><span class="empty__icon"><i class="bi bi-plug" aria-hidden="true"></i></span><p><?= e(t('plugins.none')) ?></p></div>
  <?php endif; ?>

  <div class="plugin-grid">
  <?php foreach ($found as $id => $m):
      $state   = plugin_state($m);
      [$tone, $icon] = $states[$state];
      $enabled = in_array($id, plugins_enabled_ids(), true); ?>
    <article class="panel plugin-card" aria-labelledby="pl-<?= e($id) ?>">
      <header class="plugin-card__head">
        <h2 id="pl-<?= e($id) ?>"><?= e(isset($m['name']) ? tr($m['name']) : $id) ?></h2>
        <span class="badge plugin-badge plugin-badge--<?= e($m['edition'] ?? 'community') ?>">
          <?= e(t('plugins.edition_' . (($m['edition'] ?? '') === 'pro' ? 'pro' : 'community'))) ?>
        </span>
      </header>
      <p class="plugin-card__meta"><code><?= e($id) ?></code>
        <?php if (isset($m['version'])): ?> · <?= e(t('plugins.version', ['v' => $m['version']])) ?><?php endif; ?>
        <?php if (isset($m['requires']['core'])): ?> · <?= e(t('plugins.requires', ['v' => $m['requires']['core']])) ?><?php endif; ?>
        <?php if (($m['edition'] ?? '') === 'pro' && isset($m['feature'])): ?>
          · <span class="plugin-card__feature<?= license_has($m['feature']) ? ' is-covered' : '' ?>"><i class="bi <?= license_has($m['feature']) ? 'bi-patch-check' : 'bi-key' ?>" aria-hidden="true"></i>
            <?= e(t(license_has($m['feature']) ? 'plugins.feature_covered' : 'plugins.feature_needed', ['f' => $m['feature']])) ?></span>
        <?php endif; ?>
      </p>
      <?php if (isset($m['description'])): ?><p><?= e(tr($m['description'])) ?></p><?php endif; ?>
      <?php if ($m['_errors']): ?>
        <ul class="plugin-card__errors"><?php foreach ($m['_errors'] as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>
      <footer class="plugin-card__foot">
        <span class="plugin-state text-<?= e($tone) ?>"><i class="bi <?= e($icon) ?>" aria-hidden="true"></i>
          <?= e(t('plugins.state_' . $state, ['core' => config('app')['version']])) ?></span>
        <?php if (!in_array($state, ['invalid', 'incompatible'], true) || $enabled): ?>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= e($id) ?>">
            <input type="hidden" name="action" value="<?= $enabled ? 'disable' : 'enable' ?>">
            <button class="btn btn-sm <?= $enabled ? 'btn-ghost' : 'btn-grad' ?>" type="submit">
              <?= e(t($enabled ? 'plugins.disable' : 'plugins.enable')) ?>
            </button>
          </form>
        <?php endif; ?>
      </footer>
    </article>
  <?php endforeach; ?>
  </div>
<?php });
