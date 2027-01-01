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
<div class="page-head">
  <h1 class="page-head__title"><?= e($title) ?></h1>
  <?php if ($page['actions']): ?>
    <div class="page-head__actions"><?php ($page['actions'])(); ?></div>
  <?php endif; ?>
</div>
