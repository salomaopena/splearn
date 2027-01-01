<?php
/**
 * Generic page for tabs that have no page of their own yet (pages/tab.php?id=issues).
 * Copy it to pages/<id>.php and change the tab's href in config/menus.php when you build the real page.
 */
require __DIR__ . '/../includes/layout.php';

$tabs = array_column(config('menus')['tabs'], null, 'id');
$id   = isset($tabs[$_GET['id'] ?? '']) ? $_GET['id'] : 'assignments';
$tab  = $tabs[$id];

render_page([
    'title'      => $tab['label'],
    'active_tab' => $id,
    'permission' => $tab['perm'] ?? null,
], function () use ($tab) { ?>
    <div class="panel empty">
      <span class="empty__icon"><i class="bi <?= e($tab['icon']) ?>" aria-hidden="true"></i></span>
      <h2><?= e(t('empty.title')) ?></h2>
      <p><?= e(t('empty.text')) ?></p>
    </div>
<?php });
