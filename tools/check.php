<?php
/**
 * Checks to run before a pull request:  php tools/check.php
 *   - PHP syntax of every .php file
 *   - lang/*.json files are valid, have the same keys and :placeholders (plugins too, with the "<id>." prefix)
 *   - every courses/<slug>/course.json is valid and its local captions/images exist
 *   - every themes/<id>/theme.json is valid (the default theme must be a free one)
 *   - every plugins/<id>/plugin.json is valid
 * Exits with 1 when something is wrong.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/includes/helpers.php';
require APP_ROOT . '/includes/plugins.php';

$problems = 0;
$report   = function (string $msg) use (&$problems) { $problems++; echo "  ✗ $msg\n"; };

echo "PHP syntax\n";
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APP_ROOT, FilesystemIterator::SKIP_DOTS));
$n  = 0;
foreach ($it as $file) {
    $path = $file->getPathname();
    if ($file->getExtension() !== 'php' || preg_match('#[\\\\/](vendor|node_modules|\.git)[\\\\/]#', $path)) {
        continue;
    }
    $n++;
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1', $out, $code);
    if ($code !== 0) {
        $report(substr($path, strlen(APP_ROOT) + 1) . ': ' . trim(implode(' ', $out)));
    }
    $out = [];
}
echo "  $n files\n";

/**
 * Checks every lang/<code>.json in a folder: valid JSON object of strings, the same keys in every
 * language, the same :placeholders in every translation, and (plugins) the "<id>." prefix.
 */
$checkLang = function (string $dir, string $label, ?string $prefix = null) use ($report) {
    $sets = [];
    foreach (glob("$dir/*.php") ?: [] as $file) {
        $report("$label/" . basename($file) . ': translations must be JSON (lang/<code>.json)');
    }
    foreach (glob("$dir/*.json") ?: [] as $file) {
        $code = basename($file, '.json');
        $data = json_decode((string) file_get_contents($file), true);
        if (!is_array($data) || array_is_list($data) && $data) {
            $report("$label/$code.json: not a JSON object (" . json_last_error_msg() . ')');
            continue;
        }
        foreach ($data as $key => $value) {
            if (!is_string($value)) {
                $report("$label/$code.json: value of $key must be text");
            }
        }
        $sets[$code] = array_map('strval', $data);
    }
    if (!$sets) {
        return;
    }
    $all = array_unique(array_merge(...array_map('array_keys', array_values($sets))));
    $placeholders = fn(string $text) => preg_match_all('/:([a-z_]+)/', $text, $m) ? array_unique($m[1]) : [];
    foreach ($sets as $code => $texts) {
        foreach (array_diff($all, array_keys($texts)) as $missing) {
            $report("$label/$code.json: missing key $missing");
        }
        foreach ($texts as $key => $text) {
            if ($prefix !== null && !str_starts_with($key, "$prefix.")) {
                $report("$label/$code.json: key $key must start with \"$prefix.\"");
            }
            foreach ($sets as $other => $otherTexts) {
                if ($other !== $code && isset($otherTexts[$key])
                    && array_diff($placeholders($text), $placeholders($otherTexts[$key]))) {
                    $report("$label/$code.json: $key uses :" . implode(', :', array_diff($placeholders($text), $placeholders($otherTexts[$key]))) . " but $other.json does not");
                }
            }
        }
    }
    echo '  ' . $label . ': ' . count($all) . ' keys × ' . count($sets) . " languages\n";
};

echo "Translations\n";
$checkLang(APP_ROOT . '/lang', 'lang');
foreach (array_keys(config('app')['languages']) as $code) {
    if (!is_file(APP_ROOT . "/lang/$code.json")) {
        $report("config/app.php lists language $code but lang/$code.json does not exist");
    }
}

echo "Courses\n";
require_once APP_ROOT . '/includes/course.php';
$courses = courses_all();
foreach ($courses as $slug => $c) {
    foreach ($c['_errors'] as $err) {
        $report("courses/$slug/course.json: $err");
    }
    foreach ((array) ($c['videos'] ?? []) as $vid => $v) {       // local files must exist
        foreach (array_merge([$v['src'] ?? null, $v['poster'] ?? null], array_values((array) ($v['captions'] ?? []))) as $file) {
            if (is_string($file) && !preg_match('#^https?://#', $file) && !str_contains($file, '..') && !is_file("{$c['_dir']}/$file")
                && !str_ends_with($file, '.mp4') && !str_ends_with($file, '.webm')) {   // large videos may be added later / kept out of git
                $report("courses/$slug: videos.$vid → $file not found");
            }
        }
    }
    if (!$c['_errors']) {
        echo "  $slug ({$c['status']}) ok\n";
    }
}
$default = config('app')['default_course'] ?? null;
if ($default && !isset($courses[$default])) {
    $report("config/app.php default_course \"$default\" is not a folder in courses/");
}

echo "Themes\n";
require_once APP_ROOT . '/includes/themes.php';
$themes = themes_discover();
foreach ($themes as $id => $m) {
    foreach ($m['_errors'] as $err) {
        $report("themes/$id/theme.json: $err");
    }
    if (!$m['_errors']) {
        echo "  $id {$m['version']} ({$m['edition']}) ok\n";
    }
}
$defaultTheme = config('app')['default_theme'] ?? null;
if ($defaultTheme && (!isset($themes[$defaultTheme]) || $themes[$defaultTheme]['_errors'] || $themes[$defaultTheme]['edition'] !== 'community')) {
    $report("config/app.php default_theme \"$defaultTheme\" must be a valid community theme in themes/");
}

echo "Plugins\n";
foreach (plugins_discover() as $id => $m) {
    foreach ($m['_errors'] as $err) {
        $report("plugins/$id/plugin.json: $err");
    }
    $checkLang($m['_dir'] . '/lang', "plugins/$id/lang", $id);
    if (!$m['_errors']) {
        echo "  $id {$m['version']} ok\n";
    }
}

echo $problems ? "\n$problems problem(s).\n" : "\nAll checks passed.\n";
exit($problems ? 1 : 0);
