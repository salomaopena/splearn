<?php
/**
 * Serves plugin pages:  plugin.php?id=<plugin id>&page=<page name>  →  plugins/<id>/pages/<page>.php
 * Build these URLs with plugin_url('glossary', 'index'). The page file calls render_page() itself
 * (with its own 'permission'), like any page in pages/.
 */
require __DIR__ . '/includes/layout.php';

$id   = (string) ($_GET['id'] ?? '');
$name = (string) ($_GET['page'] ?? 'index');
$file = null;

if (preg_match(PLUGIN_ID_RE, $id) && preg_match(PLUGIN_PAGE_RE, $name) && plugin_active($id)) {
    $candidate = plugins_active()[$id]['_dir'] . "/pages/$name.php";
    $file = is_file($candidate) ? $candidate : null;
}

if (!$file) {
    http_response_code(404);
    render_page(['title' => 'errors.not_found_title'], function () { ?>
        <div class="panel empty">
          <span class="empty__icon"><i class="bi bi-signpost-split" aria-hidden="true"></i></span>
          <h2><?= e(t('errors.not_found_title')) ?></h2>
          <p><?= e(t('errors.not_found_text')) ?></p>
        </div>
    <?php });
    exit;
}

$plugin = plugins_active()[$id];               // available to the page
(static function (array $plugin, string $file) {
    require $file;
})($plugin, $file);
