<?php
/**
 * Partial included by render_page() (includes/layout.php), which defines these variables:
 * @var array  $app       config/app.php
 * @var array  $menus     config/menus.php
 * @var array  $page      page options passed to render_page()
 * @var string $title     translated page title
 * @var array  $sideItems side menu items of the page (may be empty)
 */
$theme  = theme_active();                          // includes/themes.php
$scheme = $theme['default_scheme'] ?? 'dark';
?>
<!DOCTYPE html>
<html lang="<?= e(current_lang()) ?>" data-bs-theme="<?= e($scheme) ?>"<?= $theme ? ' data-site-theme="' . e($theme['id']) . '"' : '' ?><?= save_data() ? ' data-save-data' : '' ?>>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title><?= e($title) ?> · <?= e($app['name']) ?></title>
  <meta name="theme-color" content="<?= e($theme['theme_color'] ?? '#0B1120') ?>">
  <link rel="manifest" href="<?= e(url('manifest.php')) ?>">
  <link rel="apple-touch-icon" href="<?= e(url('assets/img/icon-192.png')) ?>">
  <meta name="csrf" content="<?= e(csrf_token()) ?>">
  <meta name="app-base" content="<?= e(url('')) ?>">
  <link rel="icon" href="<?= e(isset($theme['favicon']) ? theme_asset($theme, $theme['favicon']) : url('assets/img/favicon.svg')) ?>">

  <!-- Set light/dark before the first paint: saved choice → system preference → the site theme's default -->
  <script>
    (function () {
      var t = localStorage.getItem('theme') ||
        (matchMedia('(prefers-color-scheme: light)').matches ? 'light' :
         matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : '<?= e($scheme) ?>');
      document.documentElement.setAttribute('data-bs-theme', t);
    })();
  </script>

<?php if (!save_data()): // data saver (includes/helpers.php): system fonts instead of ~100 KB of web fonts ?>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <!-- Monospace only for the <SP/> brackets and small counters -->
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<?php endif; ?>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(asset_url('assets/css/app.css')) ?>" rel="stylesheet">
<?php if ($theme): // the site theme: fonts and CSS that override the design tokens (docs/THEMES.md) ?>
<?php foreach ((array) ($theme['fonts'] ?? []) as $href): ?>
  <link href="<?= e($href) ?>" rel="stylesheet">
<?php endforeach; ?>
<?php foreach ((array) ($theme['styles'] ?? []) as $css): ?>
  <link href="<?= e(theme_asset($theme, $css)) ?>?v=<?= e($theme['version'] . '-' . @filemtime(APP_ROOT . '/themes/' . $theme['id'] . '/' . ltrim($css, '/'))) ?>" rel="stylesheet">
<?php endforeach; ?>
<?php endif; ?>
<?php foreach ($page['styles'] as $href): ?>
  <link href="<?= e($href) ?>" rel="stylesheet">
<?php endforeach; ?>
<?php hook_emit('layout.head', ['title' => $title]); ?>
</head>
<body>
<a class="skip-link" href="#main"><?= e(t('app.skip')) ?></a>
