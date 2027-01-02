<?php
/**
 * Plugins from the command line (same as the admin Plugins page).
 *
 *   php tools/plugins.php list
 *   php tools/plugins.php enable <id>     applies the plugin's migrations and turns it on
 *   php tools/plugins.php disable <id>    turns it off (its data stays)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/includes/helpers.php';
require APP_ROOT . '/includes/db.php';
require APP_ROOT . '/includes/plugins.php';

[$cmd, $id] = [$argv[1] ?? 'list', $argv[2] ?? null];
$pdo   = db() ?? exit("Database unavailable: run php database/install.php first.\n");
$found = plugins_discover();

switch ($cmd) {
    case 'list':
        if (!$found) {
            echo "No plugins in plugins/.\n";
        }
        foreach ($found as $pid => $m) {
            printf("%-24s %-8s %-10s %s\n", $pid, $m['version'] ?? '?', $m['edition'] ?? '?', plugin_state($m));
            foreach ($m['_errors'] as $err) {
                echo "    ! $err\n";
            }
        }
        $lic = license_status();
        echo "\nLicence: {$lic['state']}" . ($lic['license'] ? ' (' . ($lic['license']['licensee'] ?? '') . ')' : '') . "\n";
        break;

    case 'enable':
    case 'disable':
        $m = $found[$id ?? ''] ?? exit("Unknown plugin: $id\n");
        if ($cmd === 'disable') {
            plugin_disable($pdo, $id);
            echo "Disabled $id (data kept).\n";
            break;
        }
        $state = plugin_state($m);
        if (in_array($state, ['invalid', 'incompatible'], true)) {
            exit("Cannot enable $id: $state\n" . implode("\n", $m['_errors']) . "\n");
        }
        foreach (plugin_enable($pdo, $m) as $name) {
            echo "Applied $name\n";
        }
        plugins_enabled_ids(true);
        echo "Enabled $id → " . plugin_state($m) . "\n";
        break;

    default:
        exit("Usage: php tools/plugins.php list | enable <id> | disable <id>\n");
}
