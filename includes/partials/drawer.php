<?php
/**
 * Partial included by render_page() (includes/layout.php), which defines these variables:
 * @var array  $app       config/app.php
 * @var array  $menus     config/menus.php
 * @var array  $page      page options passed to render_page()
 * @var string $title     translated page title
 * @var string $langUrl   from topbar.php
 * @var string $nextLang  from topbar.php
 * @var array  $sideItems side menu items of the page (may be empty)
 */
?>
<div class="offcanvas offcanvas-start app-drawer" tabindex="-1" id="appDrawer" aria-labelledby="appDrawerLabel">
  <div class="offcanvas-header">
    <span class="brand" id="appDrawerLabel">
      <?= brand_html() ?>
      <span class="visually-hidden"><?= e(t('app.menu_title')) ?></span>
    </span>
    <button type="button" class="icon-btn ms-auto" data-bs-dismiss="offcanvas" aria-label="<?= e(t('app.menu_close')) ?>">
      <i class="bi bi-x-lg" aria-hidden="true"></i>
    </button>
  </div>
  <div class="offcanvas-body">
    <?php
    // Every link of the platform is here; the top bar does not grow when a plugin adds a page.
    $current = current_course_slug() ? course_find(current_course_slug()) : null;
    $link = function (array $item) use ($page): void {
        $active = is_active($item['id'], $page['active_tab']) || menu_is_here($item['href']); ?>
          <li>
            <a href="<?= e(url($item['href'])) ?>"<?= $active ? ' class="is-active" aria-current="page"' : '' ?>>
              <i class="bi <?= e($item['icon']) ?>" aria-hidden="true"></i>
              <span class="flex-grow-1"><?= e(t($item['label'])) ?></span>
              <?php if (!empty($item['count'])): ?><span class="counter"><?= e(fmt_number($item['count'])) ?></span><?php endif; ?>
            </a>
          </li>
    <?php }; ?>
    <nav aria-label="<?= e(t('app.menu_title')) ?>">
      <?php if ($current): ?>
        <h2 class="drawer-heading"><?= e(tr($current['title'])) ?></h2>
        <ul class="drawer-list"><?php array_walk($menus['tabs'], fn($item) => $link($item)); ?></ul>
      <?php endif; ?>

      <h2 class="drawer-heading"><?= e(t('drawer.recent')) ?></h2>
      <ul class="drawer-list drawer-list--courses">
        <?php foreach (array_slice(array_filter(courses_visible(), 'course_access'), 0, 6) as $course): ?>
          <li>
            <a href="<?= e(url('pages/overview.php?course=' . urlencode($course['slug']))) ?>">
              <span class="course-dot" aria-hidden="true"><i class="bi bi-mortarboard"></i></span><span class="flex-grow-1"><?= e(tr($course['title'])) ?></span>
              <?php if ($course['slug'] === ($current['slug'] ?? null)): ?><i class="bi bi-check2" role="img" aria-label="<?= e(t('catalog.current')) ?>"></i><?php endif; ?>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>

      <?php // Items without "perm" are for everybody; the others are for who runs the platform.
      foreach (['drawer.general' => false, 'drawer.manage' => true] as $heading => $staff):
          $items = array_filter($menus['drawer'], fn($i) => !empty($i['perm']) === $staff);
          if (!$items) continue; ?>
        <h2 class="drawer-heading"><?= e(t($heading)) ?></h2>
        <ul class="drawer-list"><?php foreach ($items as $item) $link($item); ?></ul>
      <?php endforeach; ?>
    </nav>

    <!-- Phones: language and theme live here instead of the top bar -->
    <div class="drawer-prefs d-sm-none">
      <hr>
      <div class="d-flex gap-2">
        <a class="btn btn-ghost flex-fill" href="<?= e($langUrl) ?>" hreflang="<?= e($nextLang) ?>">
          <i class="bi bi-translate me-1" aria-hidden="true"></i><?= e(t('app.language')) ?>: <?= e($app['languages'][$nextLang]) ?>
        </a>
        <button class="btn btn-ghost flex-fill" type="button" data-theme-toggle>
          <i class="bi bi-sun i-sun me-1" aria-hidden="true"></i><i class="bi bi-moon-stars i-moon me-1" aria-hidden="true"></i><?= e(t('app.theme')) ?>
        </button>
      </div>
    </div>
  </div>
</div>
