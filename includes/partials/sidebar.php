<?php
/**
 * Partial included by render_page() (includes/layout.php), which defines these variables:
 * @var array  $app       config/app.php
 * @var array  $menus     config/menus.php
 * @var array  $page      page options passed to render_page()
 * @var string $title     translated page title
 * @var array  $sideItems side menu items of the page (may be empty)
 */
$activeSide = null;
foreach ($sideItems as $item) {
    if (is_active($item['id'], $page['active_side'])) {
        $activeSide = $item;
    }
}
?>
<!-- Phone: dropdown with the current item -->
<div class="dropdown d-md-none mb-2">
  <button class="btn btn-ghost side-select w-100 d-flex justify-content-between align-items-center" type="button"
          data-bs-toggle="dropdown" aria-expanded="false">
    <span><?= e(t($activeSide['label'] ?? $sideItems[0]['label'])) ?></span>
    <i class="bi bi-chevron-down" aria-hidden="true"></i>
  </button>
  <ul class="dropdown-menu w-100">
    <?php foreach ($sideItems as $item):
      $active = is_active($item['id'], $page['active_side']); ?>
      <li><a class="dropdown-item<?= $active ? ' active' : '' ?>" href="<?= e(url($item['href'])) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= e(t($item['label'])) ?></a></li>
    <?php endforeach; ?>
  </ul>
</div>

<!-- Tablet and desktop: vertical menu -->
<nav class="side-nav d-none d-md-block" aria-label="<?= e(t('side.' . $page['sidebar'])) ?>">
  <ul>
    <?php foreach ($sideItems as $item):
      $active = is_active($item['id'], $page['active_side']); ?>
      <li>
        <a href="<?= e(url($item['href'])) ?>" class="<?= $active ? 'is-active' : '' ?>"<?= $active ? ' aria-current="page"' : '' ?>>
          <?= e(t($item['label'])) ?>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
</nav>
