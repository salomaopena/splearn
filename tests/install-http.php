<?php

use App\Support\EnvFile;

/**
 * Tests the web installer over HTTP, on a throwaway copy that has no .env and no database:
 *
 *   php tests/install-http.php http://127.0.0.1:8001 --db=splearn_fresh --user=root --pass=root
 *
 * Run it from that copy: the last step deletes its public/install/ folder. It refuses a folder that has .env.
 */
$root = dirname(__DIR__);
$base = rtrim($argv[1] ?? '', '/');
$opt = fn (string $k, string $d) => ($m = array_values(preg_grep("/^--$k=/", $argv))) ? substr($m[0], strlen($k) + 3) : $d;
if ($base === '' || is_file("$root/.env") || file_exists("$root/.git")) {
    fwrite(STDERR, "Use a throwaway copy without .git and .env (see the top of this file).\n");
    exit(1);
}
require "$root/vendor/autoload.php";

$failed = 0;
function check(bool $ok, string $label): void
{
    global $failed;
    echo ($ok ? '  ok  ' : '  FAILED  ').$label."\n";
    $failed += $ok ? 0 : 1;
}

/** One browser, with its cookies. Returns [status, body, address it redirects to]. */
function browser(string $base): Closure
{
    $ch = curl_init();
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 60]);

    return function (string $path, ?array $post = null, array $headers = []) use ($ch, $base): array {
        curl_setopt_array($ch, [CURLOPT_URL => $base.$path, CURLOPT_HTTPHEADER => ['Accept-Language: pt', ...$headers]]);
        curl_setopt_array($ch, $post === null ? [CURLOPT_HTTPGET => true] : [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]);
        $body = (string) curl_exec($ch);

        return [curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $body, (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL)];
    };
}
$token = fn (string $html) => preg_match('/name="_token" value="([^"]+)"/', $html, $m) ? $m[1] : '';
$env = new EnvFile("$root/.env");
$installed = fn () => ! empty($env->read()['SP_INSTALLED']);

$go = browser($base);
[$code, , $to] = $go('/login');
check($code === 302 && str_ends_with($to, '/install/'), "a new copy sends visitors to the installer ($code $to)");
[$code, $html] = $go('/install/');
check($code === 200 && str_contains($html, 'name="db_name"') && str_contains($html, 'action="'.$base.'/install/"'), "the installer opens ($code)");
preg_match('#href="([^"]+css/app\.css[^"]*)"#', $html, $css);
check($go(str_replace($base, '', $css[1] ?? '/none'))[0] === 200 && $go('/sw.js')[0] === 200 && $go('/offline.html')[0] === 200, 'its styles and the offline files open');
$data = ['_token' => $token($html), 'db_host' => '127.0.0.1', 'db_port' => $opt('port', '3306'), 'db_name' => $opt('db', 'splearn_fresh'),
    'db_user' => $opt('user', 'root'), 'db_pass' => $opt('pass', ''), 'school' => 'Escola "Teste" \\ #1 $2', 'url' => $base,
    'name' => 'Teste', 'email' => 'dona@escola.local', 'password' => 'chuva-de-abril-9'];

$go('/install/', ['_token' => 'x'] + $data);
check(! $installed(), 'refused without a valid form token');
$go('/install/', ['password' => '123'] + $data);
check(! $installed() && str_contains($go('/install/')[1], 'pelo menos 8 caracteres'), 'refused with a weak password');
$go('/install/', ['db_user' => 'nobody_x', 'db_pass' => 'wrong'] + $data);
$html = $go('/install/')[1];
check(! $installed() && str_contains($html, 'recusou o utilizador') && ! str_contains($html, 'chuva-de-abril-9'), 'wrong database password: message, and the password is not shown');

[$code] = $go('/install/', $data);
$saved = $env->read();
check($code === 302 && $installed(), "installs and writes .env ($code)");
check(($saved['SP_INSTITUTION'] ?? '') === $data['school'] && ($saved['SP_DB_PASS'] ?? '') === $data['db_pass'] && ($saved['APP_KEY'] ?? '') !== ''
    && ! str_contains(file_get_contents("$root/.env"), $data['password']), '.env has the settings, and not the administrator password');

[$code, $html] = $go('/login');
check($code === 503 && str_contains($html, 'install/'), "the site is blocked while the folder exists ($code)");
[$code, $html] = browser($base)('/install/');
check($code === 503 && ! str_contains($html, '<form'), 'another visitor cannot install again');
$html = $go('/install/')[1];
check(str_contains($html, 'value="delete"') && ! str_contains($html, 'name="db_name"'), 'the last page offers to delete the folder');
[$code, , $to] = $go('/install-folder', ['_token' => $token($html), '_method' => 'delete']);
clearstatcache();
check($code === 302 && ! is_dir("$root/public/install"), "the button deletes the folder ($code)");
[$code, $html] = $go('/login');
check($code === 200 && str_contains($html, 'Pasta de instalação apagada'), "the site opens ($code)");
check($go('/install')[0] === 404, 'the installer no longer answers');

[$code, , $to] = $go('/login', ['_token' => $token($html), 'email' => $data['email'], 'password' => $data['password']]);
[$catalogue, $html] = $go('/courses');
check($to === "$base/courses" && $catalogue === 200 && str_contains($html, 'role-badge--admin'), "the administrator signs in and sees the catalogue ($code $catalogue)");
preg_match('#<h2 class="catalog__title"><a href="([^"]+)"#', $html, $course);
check($go(str_replace($base, '', $course[1] ?? '/none'))[0] === 200, 'a course opens');
check($go('/')[2] === "$base/courses", 'the first page leads to the catalogue');

// The address in the e-mail is the one in .env, even when the request says otherwise.
$other = browser($base);
$form = $other('/forgot-password', null, ['Host: evil.test'])[1];
$other('/forgot-password', ['_token' => $token($form), 'email' => $data['email']], ['Host: evil.test']);
for ($i = 0; $i < 20 && ! str_contains($mail = (string) @file_get_contents("$root/storage/logs/mail.log"), 'reset-password'); $i++) {
    usleep(250000);                                       // sent after the page
}
check(str_contains($mail, $base.'/reset-password/') && ! str_contains($mail, 'evil.test'), 'the password link uses SP_PUBLIC_URL, not the Host header');

foreach (['/../.env', '/.env', '/storage/logs/mail.log', '/composer.json', '/config/app.php', '/legacy/plugin.php', '/course-files/programacao-web/course.json'] as $path) {
    $code = $go($path)[0];
    check(in_array($code, [403, 404], true), "$path is not handed out ($code)");
}

(new PDO('mysql:host=127.0.0.1;port='.$data['db_port'].';dbname='.$data['db_name'], $data['db_user'], $data['db_pass']))->exec('RENAME TABLE users TO users_away');
[$code, $html] = $go('/courses');
check($code === 500 && str_contains($html, 'Algo correu mal') && ! preg_match('/users|SQLSTATE|vendor/', $html), "an error shows a plain page without details ($code)");

echo $failed ? "\n$failed failed\n" : "\nInstaller OK\n";
exit($failed ? 1 : 0);
