<?php
/**
 * Entry point for every page:
 *
 *   require __DIR__ . '/../includes/layout.php';
 *   render_page([
 *       'title'       => 'side.progress',      // translation key (or plain text)
 *       'active_tab'  => 'reports',            // id from config/menus.php "tabs"
 *       'permission'  => 'reports.view',       // optional: config/roles.php; without it → 403 page
 *       'sidebar'     => 'reports',            // optional: key from "sidebars"
 *       'active_side' => 'progress',           // optional: id inside that sidebar
 *       'actions'     => fn() => print '...',  // optional: HTML to the right of the title
 *       'scripts'     => ['https://...'],      // optional: extra <script src> (full URLs or paths from the project root)
 *       'styles'      => ['assets/css/x.css'], // optional: extra stylesheets
 *       'header'      => false,                // optional: hide the title bar (the page prints its own)
 *   ], function () { ?> ...page content... <?php });
 *
 * Every page made with render_page() requires a signed-in user.
 * Sign-in pages use render_auth_page() instead.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/avatar.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/course.php';
require_once __DIR__ . '/themes.php';

plugins_boot();                                   // after i18n: plugins add their translations

/** Builds the shared $page array and turns local asset paths into URLs. */
function page_options(array $opts): array
{
    $page = array_merge([
        'title'       => '',
        'active_tab'  => null,
        'permission'  => null,
        'sidebar'     => null,
        'active_side' => null,
        'actions'     => null,
        'scripts'     => [],
        'styles'      => [],
        'header'      => true,
    ], $opts);

    $asset = fn($src) => preg_match('#^(https?:)?//#', $src) ? $src : asset_url($src);
    $page['scripts'] = array_map($asset, $page['scripts']);
    $page['styles']  = array_map($asset, $page['styles']);
    return $page;
}

/** Menu items the signed-in user may see, with live counters resolved. */
function visible_items(array $items): array
{
    $placeholders = config('app')['show_placeholders'] ?? false;
    $items = array_filter($items, fn($i) => (empty($i['perm']) || can($i['perm'])) && ($placeholders || empty($i['placeholder'])));
    foreach ($items as &$item) {
        if (isset($item['count']) && is_string($item['count'])) {
            $item['count'] = menu_count($item['count']);
        }
    }
    return array_values($items);
}

const MENU_BAR_MAX = 6;

/**
 * Tabs under the top bar, as in SP.edu: people with few pages see them all. With more than MENU_BAR_MAX, only the items
 * marked 'fixed' in config/menus.php stay; any other page (plugins, management) shows up while it is open and then leaves.
 */
function menu_bar(array $menus, ?string $active): array
{
    $tabs    = array_map(fn($i) => ['active' => is_active($i['id'], $active)] + $i, $menus['tabs']);
    $current = array_filter($tabs, fn($i) => $i['active']);
    if (!$current) {
        $all = array_map(fn($i) => ['active' => menu_is_here($i['href'])] + $i, array_merge($menus['tabs'], $menus['drawer']));
        $current = array_slice(array_filter($all, fn($i) => $i['active']), 0, 1);
    }
    $open = reset($current)['id'] ?? null;
    if (count($tabs) > MENU_BAR_MAX) {
        $tabs = array_filter($tabs, fn($i) => !empty($i['fixed']) || $i['id'] === $open);
    }
    if ($open !== null && !in_array($open, array_column($tabs, 'id'), true)) {
        $tabs[] = reset($current);
    }
    return array_map(fn($i) => ['active' => $i['id'] === $open] + $i, array_values($tabs));
}

/** Live menu counters (config/menus.php 'count' => '<name>'). 0 hides the counter. */
function menu_count(string $name): int
{
    static $cache = [];
    if (isset($cache[$name])) {
        return $cache[$name];
    }
    $slug   = current_course_slug();
    $course = $slug ? course_find($slug) : null;
    return $cache[$name] = match (true) {
        $name === 'lessons' && $course !== null => count(course_lessons($course)),
        $name === 'pending' && $slug !== null && can('enrollments.manage') => enrollment_pending_count($slug),
        $name === 'quizzes' && $course !== null => course_staff() ? count(course_quizzes($course)) : count(quiz_pending($course)),
        default => 0,
    };
}

function render_page(array $opts, callable $content): void
{
    $user  = require_login();
    $app   = config('app');
    $menus = plugin_menus(config('menus'));
    $menus['drawer'] = visible_items($menus['drawer']);
    $menus['tabs']   = visible_items($menus['tabs']);

    $page = page_options($opts);

    // Not allowed: same layout, a 403 message instead of the content.
    if ($page['permission'] && !can($page['permission'])) {
        http_response_code(403);
        $page = page_options(['title' => 'errors.forbidden_title', 'active_tab' => $page['active_tab']]);
        $content = function () { ?>
            <div class="panel empty">
              <span class="empty__icon"><i class="bi bi-shield-lock" aria-hidden="true"></i></span>
              <h2><?= e(t('errors.forbidden_title')) ?></h2>
              <p><?= e(t('errors.forbidden_text')) ?></p>
            </div>
        <?php };
    }

    $title     = t($page['title']);
    $sideItems = $page['sidebar'] ? visible_items($menus['sidebars'][$page['sidebar']] ?? []) : [];
    $flashes   = take_flashes();
    $partials  = __DIR__ . '/partials';

    require "$partials/head.php";
    require "$partials/topbar.php";
    require "$partials/tabs.php";
    require "$partials/drawer.php";

    // Full width: the content uses the browser edges, with small side padding (see .app-main in app.css).
    echo '<main id="main" class="app-main">';
    require "$partials/flashes.php";
    if ($sideItems) {
        echo '<div class="with-side">';
        echo '<aside class="with-side__nav">';
        require "$partials/sidebar.php";
        echo '</aside><div class="with-side__content">';
        if ($page['header']) require "$partials/page-header.php";
        $content();
        echo '</div></div>';
    } else {
        if ($page['header']) require "$partials/page-header.php";
        $content();
    }
    echo '</main>';

    require "$partials/footer.php";
}

/**
 * Pages for signed-out visitors (login, register, password reset): a centred card, no menus.
 */
function render_auth_page(array $opts, callable $content): void
{
    if (empty($opts['setup']) && !db()) {          // the installer has no database yet
        render_setup_error();
    }
    $app      = config('app');
    $page     = page_options($opts);
    $title    = t($page['title']);
    $flashes  = take_flashes();
    $partials = __DIR__ . '/partials';

    $langCodes = array_keys($app['languages']);
    $nextLang  = $langCodes[(array_search(current_lang(), $langCodes, true) + 1) % count($langCodes)];

    require "$partials/head.php"; ?>
    <main id="main" class="auth">
      <div class="auth__tools">
        <a class="icon-btn lang-btn" href="<?= e(current_url_with(['lang' => $nextLang])) ?>" hreflang="<?= e($nextLang) ?>"
           aria-label="<?= e(t('app.lang_switch')) ?>"><?= e($app['languages'][$nextLang]) ?></a>
        <button class="icon-btn" type="button" data-theme-toggle aria-label="<?= e(t('app.theme_toggle')) ?>">
          <i class="bi bi-sun i-sun" aria-hidden="true"></i><i class="bi bi-moon-stars i-moon" aria-hidden="true"></i>
        </button>
      </div>
      <div class="auth__card panel">
        <a class="brand auth__brand" href="<?= e(url('index.php')) ?>" aria-label="<?= e($app['name']) ?>">
          <?= brand_html() ?>
        </a>
        <h1 class="auth__title"><?= e($title) ?></h1>
        <?php require "$partials/flashes.php"; ?>
        <?php $content(); ?>
      </div>
      <p class="auth__foot"><?= e($app['name']) ?> · © <?= date('Y') ?> <?= e(t('footer.rights')) ?>
        <?php if ($app['source_url']): ?> · <a href="<?= e($app['source_url']) ?>" rel="noopener"><?= e(t('footer.source')) ?></a><?php endif; ?></p>
    </main>
    <script src="<?= e(asset_url('assets/vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
    <script src="<?= e(asset_url('assets/js/app.js')) ?>"></script>
    </body>
    </html>
<?php }
