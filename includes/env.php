<?php
/**
 * Settings that belong to one installation (passwords, tokens, addresses), read from the file .env in the project root.
 * .env is never in git; .env.example lists every key. Real environment variables win over the file.
 *
 *   env('SP_DB_PASS', '')   → text, or the default when the key is missing or empty
 *
 * Values are not put in getenv()/$_ENV, so they do not leak to other programs or to phpinfo().
 */
declare(strict_types=1);

const ENV_KEY_RE = '/^[A-Z][A-Z0-9_]*$/';

function env_path(): string
{
    return dirname(__DIR__) . '/.env';
}

/** KEY=value lines. Values may be in double quotes (\" \\ \n) or single quotes (as they are); # starts a comment. */
function env_parse(string $text): array
{
    $out = [];
    foreach (preg_split('/\R/', str_replace("\xEF\xBB\xBF", '', $text)) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        if (!preg_match(ENV_KEY_RE, $key)) {
            continue;
        }
        if (preg_match('/^"((?:[^"\\\\]|\\\\.)*)"/', $value, $m)) {
            $value = strtr($m[1], ['\\\\' => '\\', '\\"' => '"', '\\n' => "\n"]);
        } elseif (preg_match("/^'([^']*)'/", $value, $m)) {
            $value = $m[1];
        } else {
            $value = rtrim(preg_replace('/(^|\s)#.*$/', '', $value));
        }
        $out[$key] = $value;
    }
    return $out;
}

function env(string $key, ?string $default = null): ?string
{
    static $file = null;
    $value = getenv($key);
    if ($value !== false && $value !== '') {
        return $value;
    }
    $file ??= is_file(env_path()) ? env_parse((string) @file_get_contents(env_path())) : [];
    return ($file[$key] ?? '') !== '' ? $file[$key] : $default;
}

/** Writes keys to .env, keeping its comments and other keys. Starts from .env.example when .env is missing or empty. */
function env_write(array $values): bool
{
    $path = env_path();
    $text = is_file($path) ? (string) file_get_contents($path) : '';
    if (trim($text) === '') {
        $text = (string) @file_get_contents($path . '.example');
    }
    foreach ($values as $key => $value) {
        $line = $key . '="' . strtr((string) $value, ['\\' => '\\\\', '"' => '\\"', "\r" => '', "\n" => '\\n']) . '"';
        $text = preg_replace_callback('/^' . preg_quote($key, '/') . '[ \t]*=.*$/m', fn() => $line, $text, 1, $n);
        if (!$n) {
            $text = rtrim($text) . "\n" . $line . "\n";
        }
    }
    $tmp = $path . '.' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $text, LOCK_EX) === false) {
        return @file_put_contents($path, $text, LOCK_EX) !== false;   // folder read-only, .env writable
    }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}
