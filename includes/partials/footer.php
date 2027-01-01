<?php
/**
 * Partial included by render_page() (includes/layout.php), which defines these variables:
 * @var array  $app       config/app.php
 * @var array  $menus     config/menus.php
 * @var array  $page      page options passed to render_page()
 * @var string $title     translated page title
 * @var array  $sideItems side menu items of the page (may be empty)
 */
?>
<footer class="app-footer">
  <span class="brand brand--sm"><?= brand_html() ?></span>
  <span>© <?= date('Y') ?> <?= e(t('footer.rights')) ?></span>
  <span class="text-body-secondary"><?= e(t('footer.template')) ?></span>
  <?php if ($app['source_url']): // AGPL §13: users of a modified version can get its source ?>
    <a class="app-footer__source" href="<?= e($app['source_url']) ?>" rel="noopener"><i class="bi bi-code-slash" aria-hidden="true"></i> <?= e(t('footer.source')) ?></a>
  <?php endif; ?>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset_url('assets/js/app.js')) ?>"></script>
<?php foreach ($page['scripts'] as $src): ?>
<script src="<?= e($src) ?>"></script>
<?php endforeach; ?>
<?php hook_emit('layout.footer', ['title' => $title]); ?>
</body>
</html>
