<?php
/**
 * Runs on every request while the plugin is active. Only register listeners here: no output.
 * $plugin holds this plugin's manifest.
 */

// Show the number of terms on the tab, like the core tabs do.
hook_on('menus', function (array $menus): array {
    $stmt = db()->prepare('SELECT COUNT(*) FROM glossary_terms WHERE course_slug = ?');
    require_once APP_ROOT . '/includes/course.php';
    $stmt->execute([current_course_slug() ?? '']);
    foreach ($menus['tabs'] as &$tab) {
        if ($tab['id'] === 'glossary.terms') {
            $tab['count'] = (int) $stmt->fetchColumn();
        }
    }
    return $menus;
});
