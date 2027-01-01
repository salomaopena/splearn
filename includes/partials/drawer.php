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
    <nav aria-label="<?= e(t('app.menu_title')) ?>">
      <ul class="drawer-list">
        <?php foreach ($menus['drawer'] as $item): ?>
          <li>
            <a href="<?= e(url($item['href'])) ?>">
              <i class="bi <?= e($item['icon']) ?>" aria-hidden="true"></i>
              <span class="flex-grow-1"><?= e(t($item['label'])) ?></span>
              <?php if (!empty($item['count'])): ?><span class="counter"><?= e(fmt_number($item['count'])) ?></span><?php endif; ?>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </nav>

    <hr>

    <h2 class="drawer-heading"><?= e(t('drawer.recent')) ?></h2>
    <ul class="drawer-list drawer-list--courses">
      <?php foreach (array_slice(array_filter(courses_visible(), 'course_access'), 0, 6) as $course): ?>
        <li>
          <a href="<?= e(url('pages/overview.php?course=' . urlencode($course['slug']))) ?>"<?= $course['slug'] === current_course_slug() ? ' aria-current="true"' : '' ?>>
            <span class="course-dot" aria-hidden="true"><i class="bi bi-mortarboard"></i></span><?= e(tr($course['title'])) ?>
          </a>
        </li>
      <?php endforeach; ?>
      <li><a href="<?= e(url('pages/courses.php')) ?>"><span class="course-dot" aria-hidden="true"><i class="bi bi-grid"></i></span><?= e(t('catalog.all')) ?></a></li>
    </ul>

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
