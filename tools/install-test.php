<?php
/**
 * Tests the web installer over HTTP, on a throwaway copy of the project that has no .env and no database:
 *
 *   php tools/install-test.php http://127.0.0.1:8001 --db=sp_fresh --user=root --pass=root
 *
 * Run it from that copy: the last step deletes its install/ folder. It refuses a copy that has .env or .git.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../includes/env.php';
$root = dirname(__DIR__);
$base = rtrim($argv[1] ?? '', '/');
$opt  = fn(string $k, string $d) => ($m = array_values(preg_grep("/^--$k=/", $argv))) ? substr($m[0], strlen($k) + 3) : $d;
if ($base === '' || file_exists("$root/.git") || is_file("$root/.env")) {
    fwrite(STDERR, "Use a throwaway copy without .git and .env (see the top of this file).\n");
    exit(1);
}
$failed = 0;
function check(bool $ok, string $label): void
{
    global $failed;
    echo ($ok ? '  ✓ ' : '  ✗ ') . $label . "\n";
    $failed += $ok ? 0 : 1;
}

check(env_parse("SP_A=x # note\n#SP_B=1\nbad line\nSP_C='a # b'\r\nSP_D=\"q\\\"s\\\\ #\"") === ['SP_A' => 'x', 'SP_C' => 'a # b', 'SP_D' => 'q"s\\ #'],
    '.env: comments, quotes and plain values');

$ch = curl_init();
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 60]);
$get = function (string $path, ?array $post = null) use ($ch, $base): array {
    curl_setopt($ch, CURLOPT_URL, $base . $path);
    if ($post === null) {
        curl_setopt($ch, CURLOPT_HTTPGET, true);
    } else {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = (string) curl_exec($ch);
    return [curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $body, (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL)];
};
$csrf = fn(string $html) => preg_match('/name="csrf" value="([^"]+)"/', $html, $m) ? $m[1] : '';

[$code, , $to] = $get('/auth/login.php');
check($code === 302 && str_ends_with($to, '/install/'), 'a new copy sends visitors to the installer');
[$code, $html] = $get('/install/');
check($code === 200 && str_contains($html, 'name="db_name"') && !preg_match('/(Warning|Notice|Fatal error|Deprecated)<?\/?b?>?:/', $html), 'the installer opens');
$data = ['action' => 'install', 'csrf' => $csrf($html), 'db_host' => '127.0.0.1', 'db_port' => $opt('port', '3306'), 'db_name' => $opt('db', 'sp_fresh'),
    'db_user' => $opt('user', 'root'), 'db_pass' => $opt('pass', ''), 'school' => 'Escola "Teste" \\ #1 $2', 'url' => $base,
    'name' => 'Teste', 'email' => 'dona@escola.local', 'password' => 'chuva-de-abril-9'];
check($get('/install/', ['csrf' => 'x'] + $data)[0] === 422, 'refused without a valid form token');
check($get('/install/', ['password' => '123'] + $data)[0] === 422, 'refused with a weak password');
[$code, $html] = $get('/install/', ['db_user' => 'nobody_x', 'db_pass' => 'wrong'] + $data);
check($code === 422 && !is_file("$root/.env") && !str_contains($html, 'chuva-de-abril-9'), 'wrong database password: message, nothing written, password not shown');
[$code] = $get('/install/', $data);
clearstatcache();
check($code === 303 && is_file("$root/.env"), 'installs and writes .env');
$env = env_parse((string) @file_get_contents("$root/.env"));
check(($env['SP_INSTITUTION'] ?? '') === $data['school'] && ($env['SP_DB_PASS'] ?? '') === $data['db_pass'] && !empty($env['SP_INSTALLED'])
    && !str_contains((string) @file_get_contents("$root/.env"), $data['password']), '.env has the settings (read back the same), and not the administrator password');

[$code, $html] = $get('/auth/login.php');
check($code === 503 && str_contains($html, 'install/'), 'the site is blocked while install/ exists');
check($get('/api/progress.php', ['x' => 1])[0] === 503, 'the API is blocked too');
[, $html] = $get('/install/');
check(str_contains($html, 'value="delete"') && !str_contains($html, 'name="db_name"'), 'the last page offers to delete the folder, not to install again');
$visitor = curl_init($base . '/install/');
curl_setopt($visitor, CURLOPT_RETURNTRANSFER, true);
$body = (string) curl_exec($visitor);
check(curl_getinfo($visitor, CURLINFO_RESPONSE_CODE) === 503 && !str_contains($body, '<form'), 'another visitor cannot install again');
[$code] = $get('/install/', ['action' => 'delete', 'csrf' => $csrf($html)]);
clearstatcache();
check($code === 303 && !is_dir("$root/install"), 'the button deletes the folder');
[$code, $html] = $get('/auth/login.php');
check($code === 200, 'the site opens');
[$code] = $get('/auth/login.php', ['csrf' => $csrf($html), 'email' => $data['email'], 'password' => $data['password'], 'next' => '']);
[$admin, $html] = $get('/pages/admin/users.php');
check($code === 303 && $admin === 200 && str_contains($html, 'dona@escola.local'), 'the administrator signs in and manages users');

// Real site (SP_ENV=production): the reset link ignores a forged Host, and errors show nothing internal.
$reset = curl_init($base . '/auth/forgot.php');
curl_setopt_array($reset, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_HTTPHEADER => ['Host: evil.test']]);
$form = (string) curl_exec($reset);
curl_setopt_array($reset, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['csrf' => $csrf($form), 'email' => $data['email']])]);
curl_exec($reset);
$mail = (string) @file_get_contents("$root/storage/mail.log");
check(str_contains($mail, $base . '/auth/reset.php?token=') && !str_contains($mail, 'evil.test'), 'the password link uses SP_PUBLIC_URL, not the Host header');
file_put_contents("$root/pages/zz-error.php", "<?php require __DIR__ . '/../includes/layout.php'; db()->query('SELECT secret_column FROM no_such_table');");
[$code, $html] = $get('/pages/zz-error.php');
unlink("$root/pages/zz-error.php");
check($code === 500 && str_contains($html, 'Algo correu mal') && !preg_match('/no_such_table|zz-error|SQLSTATE/', $html), 'an error shows a plain page without details');
echo $failed ? "\n$failed failed\n" : "\nInstaller OK\n";
exit($failed ? 1 : 0);
