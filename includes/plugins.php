<?php
/**
 * Plugin loader. The contract (plugin.json, events, folders) is described in docs/PLUGINS.md and
 * plugins/plugin.schema.json; this file is its PHP implementation.
 *
 * A plugin is a folder plugins/<id>/ with:
 *   plugin.json        manifest (required)
 *   plugin.php         code run on every request while the plugin is active (optional)
 *   pages/<name>.php   pages, served at plugin.php?id=<id>&page=<name>
 *   lang/<code>.json   translations; keys must start with "<id>."
 *   migrations/*.sql   tables, applied when the plugin is enabled
 *   assets/            css / js / images (the only files served directly)
 *
 * A plugin is active when: its manifest is valid, it is compatible with this core version,
 * an administrator enabled it, and (paid edition only) the licence includes its feature.
 */
require_once __DIR__ . '/hooks.php';
require_once __DIR__ . '/license.php';
require_once __DIR__ . '/migrate.php';

const PLUGIN_ID_RE   = '/^[a-z][a-z0-9-]{1,39}$/';
const PLUGIN_PAGE_RE = '/^[a-z0-9][a-z0-9-]{0,39}$/';
const SEMVER_RE      = '/^\d+\.\d+\.\d+$/';

function plugins_dir(): string
{
    return APP_ROOT . '/plugins';
}

/**
 * Checks the fields every package (plugin or theme) shares: id, name, version, requires.core, edition, feature.
 * Returns a list of problems (empty = valid).
 */
function manifest_common_errors(mixed $m, string $folder, string $file = 'plugin.json'): array
{
    if (!is_array($m)) {
        return ["$file is not valid JSON"];
    }
    $err  = [];
    $text = fn($v) => is_string($v) || (is_array($v) && $v && array_filter($v, 'is_string') === $v);
    if (!is_string($m['id'] ?? null) || !preg_match(PLUGIN_ID_RE, $m['id'])) $err[] = 'id: lowercase letters, digits and "-", 2–40 characters';
    elseif ($m['id'] !== $folder)                                           $err[] = "id must match the folder name ($folder)";
    if (!$text($m['name'] ?? null))                                          $err[] = 'name: text or {"pt": "...", "en": "..."}';
    if (isset($m['description']) && !$text($m['description']))              $err[] = 'description: text or {"pt": "...", "en": "..."}';
    if (!is_string($m['version'] ?? null) || !preg_match(SEMVER_RE, $m['version'])) $err[] = 'version: x.y.z';
    if (!is_string($m['requires']['core'] ?? null) || !preg_match(SEMVER_RE, $m['requires']['core'])) $err[] = 'requires.core: x.y.z';
    if (!in_array($m['edition'] ?? null, ['community', 'pro'], true))       $err[] = 'edition: "community" or "pro"';
    if (($m['edition'] ?? null) === 'pro' && !is_string($m['feature'] ?? null)) $err[] = 'feature: required for the pro edition';
    return $err;
}

/** Checks a plugin manifest. Returns a list of problems (empty = valid). */
function plugin_manifest_errors(mixed $m, string $folder): array
{
    $err = manifest_common_errors($m, $folder);
    if (!is_array($m)) {
        return $err;
    }
    if (isset($m['entry']['php']) && !preg_match('/^[A-Za-z0-9_\-\/]+\.php$/', $m['entry']['php'])) $err[] = 'entry.php: a .php path inside the plugin';
    if (isset($m['entry']['php']) && !is_file(plugins_dir() . "/$folder/" . $m['entry']['php'])) $err[] = 'entry.php: file not found';
    foreach ((array) ($m['permissions'] ?? []) as $perm => $roles) {
        if (!is_string($perm) || !is_array($roles)) { $err[] = 'permissions: {"permission": ["role", ...]}'; break; }
    }
    $items = array_merge((array) ($m['menus']['drawer'] ?? []), (array) ($m['menus']['tabs'] ?? []),
        ...array_values(array_map('array_values', (array) ($m['menus']['sidebars'] ?? []))));
    foreach ($items as $item) {
        if (!is_string($item['id'] ?? null) || !is_string($item['label'] ?? null)
            || !is_string($item['page'] ?? null) || !preg_match(PLUGIN_PAGE_RE, $item['page'])) {
            $err[] = 'menus: each item needs id, label and page'; break;
        }
    }
    return $err;
}

/** Every plugin folder found, keyed by id, with '_dir' and '_errors'. */
function plugins_discover(): array
{
    static $found = null;
    if ($found !== null) {
        return $found;
    }
    $found = [];
    foreach (glob(plugins_dir() . '/*/plugin.json') ?: [] as $file) {
        $folder = basename(dirname($file));
        $m      = json_decode((string) file_get_contents($file), true);
        $errors = plugin_manifest_errors($m, $folder);
        $m      = is_array($m) ? $m : [];
        $m['id'] = $folder;
        $m['_dir']    = dirname($file);
        $m['_errors'] = $errors;
        $found[$folder] = $m;
    }
    ksort($found);
    return $found;
}

/** Ids switched on by an administrator (table `plugins`). Empty when there is no database yet. */
function plugins_enabled_ids(bool $refresh = false): array
{
    static $ids = null;
    if ($ids === null || $refresh) {
        try {
            $ids = db() ? db()->query('SELECT id FROM plugins WHERE enabled = 1')->fetchAll(PDO::FETCH_COLUMN) : [];
        } catch (PDOException) {
            $ids = [];                                    // table not created yet: run database/install.php
        }
    }
    return $ids;
}

/** Same major version, and at least the version the package (plugin or theme) asks for. */
function plugin_compatible(array $m): bool
{
    $core = config('app')['version'];
    $need = $m['requires']['core'] ?? '99.0.0';
    return strtok($core, '.') === strtok($need, '.') && version_compare($core, $need, '>=');
}

/** invalid | incompatible | disabled | needs_license | active */
function plugin_state(array $m): string
{
    return match (true) {
        (bool) $m['_errors']                                      => 'invalid',
        !plugin_compatible($m)                                    => 'incompatible',
        !in_array($m['id'], plugins_enabled_ids(), true)          => 'disabled',
        $m['edition'] === 'pro' && !license_has($m['feature'])    => 'needs_license',
        default                                                   => 'active',
    };
}

/**
 * Loads the active plugins: translations, then plugin.php. Called once per request,
 * after the language is chosen (includes/layout.php, api/*.php).
 */
function plugins_boot(): void
{
    if (isset($GLOBALS['__plugins'])) {
        return;
    }
    $GLOBALS['__plugins'] = [];
    foreach (plugins_discover() as $id => $m) {
        if (plugin_state($m) !== 'active') {
            continue;
        }
        $GLOBALS['__plugins'][$id] = $m;
        if (isset($GLOBALS['__lang'])) {
            plugin_load_lang($m);
        }
        if (isset($m['entry']['php'])) {
            (static function (array $plugin) {
                require $plugin['_dir'] . '/' . $plugin['entry']['php'];
            })($m);
        }
    }
    hook_emit('plugins.loaded', ['ids' => array_keys($GLOBALS['__plugins'])]);
}

/** Adds the plugin's translations. Only keys starting with "<id>." are taken, so a plugin cannot change core texts. */
function plugin_load_lang(array $m): void
{
    $app = config('app');
    foreach (['__i18n' => current_lang(), '__i18n_fallback' => $app['fallback_lang']] as $global => $lang) {
        $GLOBALS[$global] = ($GLOBALS[$global] ?? []) + plugin_lang_keys($m, $lang);
    }
}

/** A plugin's translations in one language (its own keys only). Also used for texts in another language (t_lang). */
function plugin_lang_keys(array $m, string $lang): array
{
    return array_filter(lang_read($m['_dir'] . "/lang/$lang.json"), fn($k) => str_starts_with((string) $k, $m['id'] . '.'), ARRAY_FILTER_USE_KEY);
}

function plugins_active(): array
{
    return $GLOBALS['__plugins'] ?? [];
}

function plugin_active(string $id): bool
{
    return isset(plugins_active()[$id]);
}

/** URL of a plugin page. */
function plugin_url(string $id, string $page = 'index', array $query = []): string
{
    return url('plugin.php?' . http_build_query(['id' => $id, 'page' => $page] + $query));
}

/** Path of a plugin's asset for render_page 'styles' / 'scripts'. */
function plugin_asset(string $id, string $path): string
{
    return "plugins/$id/assets/" . ltrim($path, '/');
}

/** Extra permissions per role given by active plugins (merged into config/roles.php by can()). */
function plugin_permissions(): array
{
    $byRole = [];
    foreach (plugins_active() as $m) {
        foreach ((array) ($m['permissions'] ?? []) as $perm => $roles) {
            foreach ($roles as $role) {
                $byRole[$role][] = $perm;
            }
        }
    }
    return $byRole;
}

/**
 * Core menus plus the items of active plugins, then the "menus" filter.
 * A plugin item may say 'after' => '<id of an existing item>' to choose its place; otherwise it goes last.
 */
function plugin_menus(array $menus): array
{
    $add = function (array $list, array $item, string $plugin): array {
        $item['href'] = 'plugin.php?' . http_build_query(['id' => $plugin, 'page' => $item['page']]);
        $item['id']   = $plugin . '.' . $item['id'];
        $at = isset($item['after']) ? array_search($item['after'], array_column($list, 'id'), true) : false;
        unset($item['after'], $item['page']);
        if ($at === false) {
            $list[] = $item;
        } else {
            array_splice($list, $at + 1, 0, [$item]);
        }
        return $list;
    };
    foreach (plugins_active() as $id => $m) {
        foreach (['drawer', 'tabs'] as $menu) {
            foreach ((array) ($m['menus'][$menu] ?? []) as $item) {
                $menus[$menu] = $add($menus[$menu], $item, $id);
            }
        }
        foreach ((array) ($m['menus']['sidebars'] ?? []) as $section => $items) {
            foreach ($items as $item) {
                $menus['sidebars'][$section] = $add($menus['sidebars'][$section] ?? [], $item, $id);
            }
        }
    }
    return hook_filter('menus', $menus);
}

/* =========================================================
   Enable / disable (admin page and tools/plugins.php)
   ========================================================= */

/** Applies the plugin's migrations and switches it on. Returns the migrations applied. */
function plugin_enable(PDO $pdo, array $m): array
{
    $done = migrate_dir($pdo, $m['_dir'] . '/migrations', $m['id'] . '/');
    $pdo->prepare('INSERT INTO plugins (id, enabled, version) VALUES (?, 1, ?)
                   ON DUPLICATE KEY UPDATE enabled = 1, version = VALUES(version)')
        ->execute([$m['id'], $m['version']]);
    return $done;
}

/** Switches a plugin off. Its tables and data are kept. */
function plugin_disable(PDO $pdo, string $id): void
{
    $pdo->prepare('UPDATE plugins SET enabled = 0 WHERE id = ?')->execute([$id]);
}
