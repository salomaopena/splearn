<?php
/**
 * Partial included by render_page() (includes/layout.php), which defines these variables:
 * @var array  $app       config/app.php
 * @var array  $menus     config/menus.php
 * @var array  $page      page options passed to render_page()
 * @var string $title     translated page title
 * @var array  $sideItems side menu items of the page (may be empty)
 * @var array  $user      signed-in user (id, name, email, role)
 * Sets $langUrl and $nextLang below; drawer.php uses them too.
 */
// Next language in the list, shown on the language button (as on salomaopena.github.io: "EN" while in Portuguese).
$langCodes = array_keys($app['languages']);
$nextLang  = $langCodes[(array_search(current_lang(), $langCodes, true) + 1) % count($langCodes)];
$langUrl   = current_url_with(['lang' => $nextLang]);
?>
<header class="app-header">
  <div class="topbar">
    <button class="icon-btn" type="button" data-bs-toggle="offcanvas" data-bs-target="#appDrawer"
            aria-controls="appDrawer" aria-label="<?= e(t('app.menu_open')) ?>">
      <i class="bi bi-list" aria-hidden="true"></i>
    </button>

    <a class="brand" href="<?= e(url('index.php')) ?>" aria-label="<?= e($app['name']) ?>">
      <?= brand_html() ?>
    </a>

    <nav class="crumbs" aria-label="<?= e(t('app.breadcrumb')) ?>">
      <a href="<?= e($app['institution_url']) ?>" class="crumbs__org"><?= e($app['institution']) ?></a>
      <span class="crumbs__sep" aria-hidden="true">/</span>
      <?php if ($slug = current_course_slug()): ?>
        <a href="<?= e(url('pages/overview.php')) ?>" class="crumbs__course"><?= e($slug) ?></a>
      <?php else: ?>
        <a href="<?= e(url('pages/courses.php')) ?>" class="crumbs__course"><?= e(t('catalog.title')) ?></a>
      <?php endif; ?>
    </nav>

    <div class="topbar__actions">
      <form class="search search--inline" role="search" action="<?= e(url('pages/search.php')) ?>" method="get">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input type="search" id="appSearch" name="q" value="<?= e((string) ($_GET['q'] ?? '')) ?>" maxlength="100" placeholder="<?= e(t('app.search_hint')) ?>" aria-label="<?= e(t('app.search')) ?>">
        <kbd>/</kbd>
      </form>

      <!-- Phone: search opens under the bar -->
      <button class="icon-btn d-md-none" type="button" data-bs-toggle="collapse" data-bs-target="#searchRow"
              aria-expanded="false" aria-controls="searchRow" aria-label="<?= e(t('app.search_open')) ?>">
        <i class="bi bi-search" aria-hidden="true"></i>
      </button>

      <?php $bell = notifications_unread_count(); ?>
      <a class="icon-btn bell-btn" href="<?= e(url('pages/notifications.php')) ?>"
         aria-label="<?= e(t('notif.title')) ?><?= $bell ? ' (' . e(t('notif.unread_n', ['n' => $bell])) . ')' : '' ?>" title="<?= e(t('notif.title')) ?>">
        <i class="bi <?= $bell ? 'bi-bell-fill' : 'bi-bell' ?>" aria-hidden="true"></i>
        <?php if ($bell): ?><span class="bell-btn__count" aria-hidden="true"><?= $bell > 9 ? '9+' : $bell ?></span><?php endif; ?>
      </a>

      <!-- Language and theme: in the bar from tablets up, in the drawer on phones -->
      <a class="icon-btn lang-btn d-none d-sm-inline-grid" href="<?= e($langUrl) ?>" hreflang="<?= e($nextLang) ?>"
         aria-label="<?= e(t('app.lang_switch')) ?>" title="<?= e(t('app.lang_switch')) ?>">
        <?= e($app['languages'][$nextLang]) ?>
      </a>
      <button class="icon-btn d-none d-sm-inline-grid" type="button" data-theme-toggle
              aria-label="<?= e(t('app.theme_toggle')) ?>" title="<?= e(t('app.theme_toggle')) ?>">
        <i class="bi bi-sun i-sun" aria-hidden="true"></i>
        <i class="bi bi-moon-stars i-moon" aria-hidden="true"></i>
      </button>

      <div class="dropdown">
        <button class="avatar-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="<?= e(t('user.menu')) ?>">
          <?= user_avatar((int) $user['id'], $user['name']) ?>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li class="px-3 py-2 small text-body-secondary">
            <?= e(t('user.signed_as')) ?><br>
            <strong class="text-body"><?= e($user['name']) ?></strong>
            <span class="role-badge role-badge--<?= e($user['role']) ?>"><?= e(t('role.' . $user['role'])) ?></span>
          </li>
          <li><hr class="dropdown-divider"></li>
          <li><a class="dropdown-item" href="<?= e(url('pages/profile.php')) ?>"><i class="bi bi-person me-2"></i><?= e(t('user.profile')) ?></a></li>
          <li><a class="dropdown-item" href="<?= e(url('pages/notifications.php')) ?>"><i class="bi bi-bell me-2"></i><?= e(t('notif.title')) ?></a></li>
          <li><a class="dropdown-item" href="<?= e(url('pages/certificates.php')) ?>"><i class="bi bi-award me-2"></i><?= e(t('drawer.certificates')) ?></a></li>
          <?php if (can('users.manage')): ?>
            <li><a class="dropdown-item" href="<?= e(url('pages/admin/users.php')) ?>"><i class="bi bi-person-gear me-2"></i><?= e(t('drawer.admin_users')) ?></a></li>
          <?php endif; ?>
          <li><hr class="dropdown-divider"></li>
          <li>
            <form method="post" action="<?= e(url('auth/logout.php')) ?>">
              <?= csrf_field() ?>
              <button class="dropdown-item" type="submit"><i class="bi bi-box-arrow-right me-2"></i><?= e(t('user.signout')) ?></button>
            </form>
          </li>
        </ul>
      </div>
    </div>
  </div>

  <div class="collapse d-md-none" id="searchRow">
    <form class="search search--row" role="search" action="<?= e(url('pages/search.php')) ?>" method="get">
      <i class="bi bi-search" aria-hidden="true"></i>
      <input type="search" name="q" maxlength="100" placeholder="<?= e(t('app.search_hint')) ?>" aria-label="<?= e(t('app.search')) ?>">
    </form>
  </div>
