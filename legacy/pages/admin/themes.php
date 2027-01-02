<?php
/**
 * Appearance (admin only): choose the site theme among the folders in themes/.
 * The choice is stored in the `settings` table (name "theme").
 */
require __DIR__ . '/../../includes/layout.php';

require_login();
$themes = themes_discover();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && can('themes.manage')) {
    $id = (string) ($_POST['id'] ?? '');
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        flash('danger', t('auth.err_csrf'));
    } elseif (!isset($themes[$id]) || theme_state($themes[$id]) !== 'available') {
        flash('danger', t('admin.invalid'));
    } else {
        setting_set('theme', $id);
        flash('success', t('themes.applied', ['name' => tr($themes[$id]['name'])]));
    }
    redirect(current_url_with([]));
}

$chosen = theme_chosen_id();
$active = theme_active();

render_page([
    'title'      => 'themes.title',
    'permission' => 'themes.manage',
    'styles'     => ['assets/css/admin.css'],
], function () use ($themes, $chosen, $active) { ?>
  <p class="text-body-secondary"><?= e(t('themes.intro')) ?></p>

  <?php if ($active && $active['id'] !== $chosen): ?>
    <div class="flash flash--warning" role="status">
      <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
      <span><?= e(t('themes.fallback', ['chosen' => $chosen, 'active' => tr($active['name'])])) ?></span>
    </div>
  <?php endif; ?>

  <?php if (!$themes): ?>
    <div class="panel empty"><span class="empty__icon"><i class="bi bi-palette" aria-hidden="true"></i></span><p><?= e(t('themes.none')) ?></p></div>
  <?php endif; ?>

  <div class="plugin-grid">
  <?php foreach ($themes as $id => $m):
      $state  = theme_state($m);
      $inUse  = $active && $active['id'] === $id; ?>
    <article class="panel plugin-card theme-card<?= $inUse ? ' is-active' : '' ?>" aria-labelledby="th-<?= e($id) ?>">
      <div class="theme-card__swatches" aria-hidden="true">
        <?php foreach (['dark', 'light'] as $scheme): ?>
          <span class="theme-card__scheme theme-card__scheme--<?= $scheme ?>">
            <?php foreach (array_slice((array) ($m['swatches'][$scheme] ?? []), 0, 6) as $color): ?>
              <span style="background: <?= e($color) ?>"></span>
            <?php endforeach; ?>
          </span>
        <?php endforeach; ?>
      </div>
      <header class="plugin-card__head">
        <h2 id="th-<?= e($id) ?>"><?= e(isset($m['name']) ? tr($m['name']) : $id) ?></h2>
        <span class="badge plugin-badge plugin-badge--<?= e(($m['edition'] ?? '') === 'pro' ? 'pro' : 'community') ?>">
          <?= e(t('plugins.edition_' . (($m['edition'] ?? '') === 'pro' ? 'pro' : 'community'))) ?>
        </span>
      </header>
      <p class="plugin-card__meta"><code><?= e($id) ?></code>
        <?php if (isset($m['version'])): ?> · <?= e(t('plugins.version', ['v' => $m['version']])) ?><?php endif; ?>
        <?php if (isset($m['author'])): ?> · <?= e($m['author']) ?><?php endif; ?>
      </p>
      <?php if (isset($m['description'])): ?><p><?= e(tr($m['description'])) ?></p><?php endif; ?>
      <?php if ($m['_errors']): ?>
        <ul class="plugin-card__errors"><?php foreach ($m['_errors'] as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>
      <footer class="plugin-card__foot">
        <?php if ($inUse): ?>
          <span class="plugin-state text-success"><i class="bi bi-check-circle" aria-hidden="true"></i> <?= e(t('themes.in_use')) ?></span>
        <?php elseif ($state === 'available'): ?>
          <span class="plugin-state text-body-secondary"><?= e(t('themes.state_available')) ?></span>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= e($id) ?>">
            <button class="btn btn-sm btn-grad" type="submit"><?= e(t('themes.use')) ?><span class="visually-hidden">: <?= e(tr($m['name'])) ?></span></button>
          </form>
        <?php else: ?>
          <span class="plugin-state text-<?= $state === 'needs_license' ? 'warning' : 'danger' ?>">
            <i class="bi <?= $state === 'needs_license' ? 'bi-key' : 'bi-x-octagon' ?>" aria-hidden="true"></i>
            <?= e(t('themes.state_' . $state, ['core' => config('app')['version']])) ?>
          </span>
        <?php endif; ?>
      </footer>
    </article>
  <?php endforeach; ?>
  </div>
<?php });
