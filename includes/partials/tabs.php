<?php
/**
 * Partial included by render_page() (includes/layout.php), which defines these variables:
 * @var array  $app       config/app.php
 * @var array  $menus     config/menus.php
 * @var array  $page      page options passed to render_page()
 * @var string $title     translated page title
 * @var array  $sideItems side menu items of the page (may be empty)
 */
// The daily pages, plus the one that is open now. The others are only in the hamburger menu.
$bar = menu_bar($menus, $page['active_tab']);
?>
  <nav class="tabs" aria-label="<?= e(t('app.tabs')) ?>">
    <!-- Phones: the list scrolls sideways. Tablets and up: tabs that do not fit go to "…" (assets/js/app.js). -->
    <ul class="tabs__list" id="tabsList">
      <?php foreach ($bar as $tab):
        $active = $tab['active']; ?>
        <li class="tabs__item" data-tab="<?= e($tab['id']) ?>">
          <a href="<?= e(url($tab['href'])) ?>" class="tabs__link<?= $active ? ' is-active' : '' ?>"<?= $active ? ' aria-current="page"' : '' ?>>
            <i class="bi <?= e($tab['icon']) ?>" aria-hidden="true"></i>
            <span><?= e(t($tab['label'])) ?></span>
            <?php if (!empty($tab['count'])): ?><span class="counter"><?= e(fmt_number($tab['count'])) ?></span><?php endif; ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>

    <div class="dropdown tabs__more" id="tabsMore" hidden>
      <button class="icon-btn icon-btn--sm" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= e(t('app.more')) ?>">
        <i class="bi bi-three-dots" aria-hidden="true"></i>
      </button>
      <ul class="dropdown-menu dropdown-menu-end">
        <?php foreach ($bar as $tab):
          $active = $tab['active']; ?>
          <li data-tab="<?= e($tab['id']) ?>" hidden>
            <a class="dropdown-item<?= $active ? ' active' : '' ?>" href="<?= e(url($tab['href'])) ?>">
              <i class="bi <?= e($tab['icon']) ?> me-2" aria-hidden="true"></i><?= e(t($tab['label'])) ?>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </nav>
</header>
