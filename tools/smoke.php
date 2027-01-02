<?php
/**
 * End-to-end smoke test over HTTP, against a running installation with the demo accounts
 * (php database/install.php --demo):
 *
 *   php tools/smoke.php http://localhost/splearn
 *   php tools/smoke.php http://127.0.0.1:8000 --glossary     (also expects the glossary plugin to be on)
 *   php tools/smoke.php http://127.0.0.1:8000 --write        (also changes site-wide settings, e.g. the theme:
 *                                                             only on a throwaway database, as in CI)
 *   php tools/smoke.php http://localhost/splearn --write-courses
 *                                                            (also saves in the course editor and tests enrollment, on a
 *                                                             throwaway course it creates and deletes; implied by --write)
 *
 * Checks sign-in, permissions per role, CSRF, the progress API, the language switch and that no page
 * prints PHP errors. On Apache it also checks that internal folders are not served.
 * Exits with 1 when something fails. Needs the curl extension.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$base     = rtrim($argv[1] ?? 'http://localhost/splearn', '/');
$glossary = in_array('--glossary', $argv, true);
// --plugins=discussion,cohorts: also test these plugins (they must be on).
$plugins  = array_filter(explode(',', (string) (preg_grep('/^--plugins=/', $argv) ? substr(array_values(preg_grep('/^--plugins=/', $argv))[0], 10) : '')));
$write    = in_array('--write', $argv, true);
$writeCourses = $write || in_array('--write-courses', $argv, true);
$failed   = 0;

/** RSA public key in PEM from a JWK (n, e), to check signatures without trusting the server's own code. */
function jwk_to_pem(array $jwk): string
{
    $b64 = fn(string $s) => (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4));
    $len = fn(int $n) => $n < 128 ? chr($n) : ($n < 256 ? "\x81" . chr($n) : "\x82" . pack('n', $n));
    $int = function (string $b) use ($len) { if (ord($b[0] ?? "\0") > 127) { $b = "\0" . $b; } return "\x02" . $len(strlen($b)) . $b; };
    $seq = fn(string $b) => "\x30" . $len(strlen($b)) . $b;
    $rsa = $seq($int($b64($jwk['n'] ?? '')) . $int($b64($jwk['e'] ?? '')));
    $spki = $seq($seq("\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00") . "\x03" . $len(strlen($rsa) + 1) . "\0" . $rsa);
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** A date as the pages print it in Portuguese (fmt_date), e.g. "4 de dez. de 2026". */
function fmt_date_smoke(string $ymd): string
{
    $m = ['jan.', 'fev.', 'mar.', 'abr.', 'mai.', 'jun.', 'jul.', 'ago.', 'set.', 'out.', 'nov.', 'dez.'];
    [$y, $mo, $d] = array_map('intval', explode('-', $ymd));
    return "$d de {$m[$mo - 1]} de $y";
}

function check(bool $ok, string $label): void
{
    global $failed;
    echo ($ok ? '  ✓ ' : '  ✗ ') . $label . "\n";
    $failed += $ok ? 0 : 1;
}

/** One browser: keeps its own cookies. */
final class Client
{
    private CurlHandle $ch;
    public array $last = ['code' => 0, 'body' => '', 'headers' => ''];

    public function __construct(private string $base)
    {
        $this->ch = curl_init();
        curl_setopt_array($this->ch, [
            CURLOPT_COOKIEFILE     => '',            // in-memory cookie jar
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 20,
        ]);
    }

    public function request(string $path, ?array $form = null, ?array $json = null): int
    {
        $headers = [];
        $body    = null;
        if ($json !== null) {
            $headers[] = 'Content-Type: application/json';
            $body      = json_encode($json);
        } elseif ($form !== null) {
            // A file (CURLFile) makes it multipart/form-data, as a browser sends uploads.
            $body = array_filter($form, fn($v) => $v instanceof CURLFile) ? $form : http_build_query($form);
        }
        curl_setopt_array($this->ch, [
            CURLOPT_URL           => $this->base . '/' . ltrim($path, '/'),
            CURLOPT_CUSTOMREQUEST => $body === null ? 'GET' : 'POST',
            CURLOPT_POSTFIELDS    => $body,
            CURLOPT_HTTPHEADER    => $headers,
        ]);
        if ($body === null) {
            curl_setopt($this->ch, CURLOPT_HTTPGET, true);
        }
        $raw = curl_exec($this->ch);
        if ($raw === false) {
            fwrite(STDERR, 'Request failed: ' . curl_error($this->ch) . " ($path)\n");
            exit(1);
        }
        $size = curl_getinfo($this->ch, CURLINFO_HEADER_SIZE);
        $this->last = [
            'code'    => curl_getinfo($this->ch, CURLINFO_RESPONSE_CODE),
            'headers' => substr($raw, 0, $size),
            'body'    => substr($raw, $size),
        ];
        return $this->last['code'];
    }

    public function csrf(string $path): string
    {
        $this->request($path);
        preg_match('/name="csrf" value="([^"]+)"/', $this->last['body'], $m);
        return $m[1] ?? '';
    }

    public function login(string $email, string $password = 'demo-1234'): int
    {
        $token = $this->csrf('auth/login.php');
        return $this->request('auth/login.php', ['csrf' => $token, 'email' => $email, 'password' => $password]);
    }

    public function clean(): bool
    {
        return !preg_match('/<b>(Warning|Fatal error|Notice|Deprecated)<\/b>|Uncaught /', $this->last['body']);
    }
}

echo "Smoke test: $base\n";

/* ---------- Signed out ---------- */
$guest = new Client($base);
check($guest->request('auth/login.php') === 200 && $guest->clean(), 'login page loads');
$apache = (bool) preg_match('/^Server: .*Apache/mi', $guest->last['headers']);
check($guest->request('pages/overview.php') === 303 && str_contains($guest->last['headers'], 'auth/login.php'), 'pages redirect to login');
check($guest->request('api/progress.php', null, ['action' => 'prefs']) === 401, 'API refuses signed-out users');
// Always the same unknown e-mail: after 5 failures it is throttled (429) and stops adding failures for this IP.
check(in_array($guest->login('nobody@demo.local', 'wrong-password'), [401, 429], true), 'unknown account is refused');
check($guest->request('auth/login.php', ['csrf' => 'x', 'email' => 'aluno@demo.local', 'password' => 'demo-1234']) !== 303, 'login without CSRF is refused');
foreach (['X-Content-Type-Options: nosniff', 'X-Frame-Options: SAMEORIGIN', "frame-ancestors 'self'", 'Referrer-Policy:', 'HttpOnly', 'SameSite=Lax'] as $h) {
    $first = new Client($base);
    $first->request('auth/login.php');
    check(stripos($first->last['headers'], $h) !== false, "pages send: $h");
}
if ($write) {
    // A new password signs out the other devices, and only those.
    [$here, $there] = [new Client($base), new Client($base)];
    $here->login('aluno@demo.local');
    $there->login('aluno@demo.local');
    $change = fn(string $old, string $new) => $here->request('pages/profile.php', ['csrf' => $here->csrf('pages/profile.php'), 'action' => 'password',
        'current' => $old, 'password' => $new, 'password_confirm' => $new]);
    $before = $there->request('pages/overview.php');
    $change('demo-1234', 'outra-chuva-88');
    check($before === 200 && $there->request('pages/overview.php') === 303 && $here->request('pages/overview.php') === 200, 'changing the password signs out the other devices only');
    $change('outra-chuva-88', 'demo-1234');
    check((new Client($base))->login('aluno@demo.local') === 303, 'the demo password is back');
}
// The bar under the top bar: at most 6 fixed pages and the open one.
$bar = new Client($base);
$bar->login('formador@demo.local');
$tabs = function (string $page) use ($bar): array {
    $bar->request($page);
    preg_match_all('/class="tabs__item" data-tab="([^"]+)"/', $bar->last['body'], $m);
    return $m[1];
};
$fixed = $tabs('pages/overview.php');
$open  = $tabs('pages/course-edit.php');
check(count($fixed) === 6 && !in_array('settings', $fixed, true) && array_diff($open, $fixed) === [count($open) - 1 => 'settings'], 'the bar keeps 6 pages; another one shows only while it is open');

/* ---------- Public certificate page ---------- */
check($guest->request('certificate.php') === 200 && $guest->clean(), 'certificate check form is public');
check($guest->request('certificate.php?c=2222-2222-2222') === 404 && str_contains($guest->last['body'], 'cert-verify'), 'unknown certificate code → 404');
check($guest->request('certificate.php?c=%3Cscript%3E') === 404 && !str_contains($guest->last['body'], '<script>alert'), 'invalid certificate code is refused');

/* ---------- Language ---------- */
$guest->request('auth/login.php?lang=en');
check($guest->last['code'] === 302, '?lang=en redirects');
$guest->request('auth/login.php');
check(str_contains($guest->last['body'], '<html lang="en"'), 'language is remembered (en)');

/* ---------- Roles ---------- */
$expect = [
    //                         student teacher admin
    'pages/overview.php'      => [200, 200, 200],
    'pages/courses.php'       => [200, 200, 200],
    'pages/lessons.php'       => [200, 200, 200],
    'pages/reports.php'       => [403, 200, 200],
    'pages/quizzes.php'       => [200, 200, 200],
    'pages/grades.php'        => [403, 200, 200],
    'pages/notifications.php' => [200, 200, 200],
    'pages/profile.php'       => [200, 200, 200],
    'pages/search.php?q=html' => [200, 200, 200],
    'pages/offline.php'       => [200, 200, 200],
    'pages/admin/mail.php'    => [403, 403, 200],
    'pages/admin/users.php'   => [403, 403, 200],
    'pages/admin/plugins.php' => [403, 403, 200],
    'pages/admin/themes.php'  => [403, 403, 200],
    'pages/course-edit.php'   => [403, 200, 200],
    'pages/course-edit.php?new=1' => [403, 200, 200],
    'pages/certificates.php'  => [200, 200, 200],
    'pages/participants.php'  => [403, 200, 200],
    'plugin.php?id=nothing'   => [404, 404, 404],
];
if ($glossary) {
    $expect['plugin.php?id=glossary&page=index'] = [200, 200, 200];
}
$clients = [];
foreach (['aluno' => 0, 'formador' => 1, 'admin' => 2] as $who => $col) {
    $c = $clients[$who] = new Client($base);
    check($c->login("$who@demo.local") === 303, "$who signs in");
    foreach ($expect as $path => $codes) {
        $code = $c->request($path);
        check($code === $codes[$col] && $c->clean(), "$who $path → $code" . ($code === $codes[$col] ? '' : " (expected {$codes[$col]})"));
    }
}

/* ---------- Offline mode (PWA) ---------- */
$pwa = $clients['aluno'];
$pwa->request('manifest.php');
$man = json_decode($pwa->last['body'], true);
check($pwa->last['code'] === 200 && str_contains($pwa->last['headers'], 'manifest+json') && !empty($man['icons']) && !empty($man['start_url']), 'manifest.php is a web app manifest');
$pwa->request('sw.js');
check($pwa->last['code'] === 200 && str_contains($pwa->last['body'], 'clear-user-data'), 'sw.js is served');
$pwa->request('offline.html');
check($pwa->last['code'] === 200 && str_contains($pwa->last['body'], 'sp.offline'), 'offline.html fallback is served');
$pwa->request('pages/overview.php');
check(str_contains($pwa->last['body'], 'rel="manifest"') && str_contains($pwa->last['body'], 'name="csrf"'), 'pages link the manifest and expose the csrf meta');
$pwa->request('pages/lessons.php?course=programacao-web&l=1-1');
check(str_contains($pwa->last['body'], 'id="btnOffline"') && str_contains($pwa->last['body'], 'id="btnOfflineModule"'), 'lesson offers “save for offline” for the lesson and its module');

/* ---------- Video, audio only, text only ---------- */
$lessonPath = 'pages/lessons.php?course=programacao-web&l=1-2';
$pwa->request($lessonPath);
check(str_contains($pwa->last['body'], 'id="paneTranscript"') && str_contains($pwa->last['body'], 'class="transcript__cue"'), 'lesson has a transcript made from the captions');
check($pwa->request($lessonPath . '&mode=audio') === 303, 'choosing “audio only” redirects to the lesson');
$pwa->request($lessonPath);
check(str_contains($pwa->last['body'], 'bunny-audio.m4a') && str_contains($pwa->last['body'], 'player--audio'), 'audio only plays the audio file');
$pwa->request($lessonPath . '&mode=text');
$pwa->request($lessonPath);
check(str_contains($pwa->last['body'], 'transcript--read') && !str_contains($pwa->last['body'], '<source'), 'text only loads no video');
$pwa->request('pages/lessons.php?course=programacao-web&l=1-1');
check(!str_contains($pwa->last['body'], 'mode=audio'), '“audio only” is offered only when the lesson has an audio file');
$pwa->request($lessonPath . '&mode=video');
$pwa->request($lessonPath);
check(str_contains($pwa->last['body'], '<source') && !str_contains($pwa->last['body'], 'player--audio'), 'back to video');

/* ---------- Themes (admin; changes the site theme, so only with --write) ---------- */
$admin = $clients['admin'];
if (!$write) {
    echo "  · theme switching skipped (add --write on a throwaway database)\n";
} else {
$token = $admin->csrf('pages/admin/themes.php');
preg_match('/data-site-theme="([a-z0-9-]+)"/', $admin->last['body'], $m);
$original = $m[1] ?? 'sp-cyber';
$admin->request('pages/admin/themes.php', ['csrf' => $token, 'id' => 'savana']);
$admin->request('pages/overview.php');
check(str_contains($admin->last['body'], 'themes/savana/theme.css'), 'admin applies a theme');
$admin->request('pages/admin/themes.php', ['csrf' => 'bad', 'id' => 'sp-cyber']);
$admin->request('pages/overview.php');
check(str_contains($admin->last['body'], 'data-site-theme="savana"'), 'theme change without CSRF is refused');
$admin->request('pages/admin/plugins.php');
$licensed = !str_contains($admin->last['body'], 'plugin-license__state--none');
$admin->request('pages/admin/themes.php', ['csrf' => $token, 'id' => 'escola-pro']);
$admin->request('pages/overview.php');
$pro = str_contains($admin->last['body'], 'data-site-theme="escola-pro"');
check($licensed || !$pro, 'a pro theme cannot be chosen without a licence');
$admin->request('pages/admin/themes.php', ['csrf' => $token, 'id' => $original]);
$admin->request('pages/overview.php');
check(str_contains($admin->last['body'], 'data-site-theme="' . $original . '"'), "theme restored ($original)");
}

/* ---------- Courses ---------- */
$student = $clients['aluno'];
$student->request('pages/courses.php');
check(substr_count($student->last['body'], 'catalog__card') >= 1, 'catalogue lists courses');
$clients['formador']->request('pages/overview.php?course=ciberseguranca-essencial');
$clients['formador']->request('pages/lessons.php');
check(str_contains($clients['formador']->last['body'], '"course":"ciberseguranca-essencial"'), 'opening a course makes it current');
$clients['formador']->request('pages/overview.php?course=programacao-web');

/* ---------- Enrollment (read-only: a course the demo student did not join) ---------- */
$student->request('pages/overview.php?course=ciberseguranca-essencial');
if (str_contains($student->last['body'], 'course-entry')) {
    check(str_contains($student->last['body'], 'pages/enroll.php') && $student->clean(), 'not enrolled: course page shows the enroll button');
    check(str_contains($student->last['body'], 'course-hero__cover'), 'not enrolled: the course page shows the cover');
    $student->request('pages/lessons.php');
    check(!str_contains($student->last['body'], 'id="video"') && str_contains($student->last['body'], 'course-entry'), 'not enrolled: lessons are closed');
    preg_match('/name="csrf" value="([^"]+)"/', $student->last['body'], $m);
    $code = $student->request('api/progress.php', null, ['action' => 'complete', 'csrf' => $m[1] ?? '', 'course' => 'ciberseguranca-essencial', 'lesson' => '1-1', 'done' => true]);
    check($code === 403 && str_contains($student->last['body'], 'not_enrolled'), 'not enrolled: the API refuses progress');
} else {
    echo "  · the demo student is enrolled in every course: entry page checks skipped\n";
}
$student->request('pages/overview.php?course=programacao-web');

/* ---------- Progress API (student) ---------- */
$student = $clients['aluno'];
$student->request('pages/lessons.php');
preg_match('/"csrf":"([^"]+)"/', $student->last['body'], $m);
$csrf = $m[1] ?? '';
check($csrf !== '', 'lessons page gives the player a CSRF token');
check($student->request('api/progress.php') === 405, 'API: GET is refused');
check($student->request('api/progress.php', null, ['action' => 'complete', 'lesson' => '1-1', 'done' => true]) === 403, 'API: missing CSRF is refused');
check($student->request('api/progress.php', null, ['action' => 'complete', 'csrf' => $csrf, 'course' => 'programacao-web', 'lesson' => 'nope', 'done' => true]) === 404, 'API: unknown lesson');
check($student->request('api/progress.php', null, ['action' => 'complete', 'csrf' => $csrf, 'course' => 'no-such-course', 'lesson' => '1-1', 'done' => true]) === 404, 'API: unknown course');
$code = $student->request('api/progress.php', null, ['action' => 'note_add', 'csrf' => $csrf, 'course' => 'programacao-web', 'lesson' => '1-1', 't' => 12, 'text' => 'smoke test note']);
$note = json_decode($student->last['body'], true)['note']['id'] ?? null;
check($code === 201 && $note, 'API: add a note');
check($student->request('api/progress.php', null, ['action' => 'note_delete', 'csrf' => $csrf, 'id' => $note]) === 200, 'API: delete the note');

/* ---------- Reports (teacher, current course: programacao-web) ---------- */
$rep = $clients['formador'];
$rep->request('pages/overview.php?course=programacao-web');
foreach (['summary', 'risk', 'progress', 'lessons', 'activity', 'certificates'] as $sec) {
    check($rep->request("pages/reports.php?sec=$sec") === 200 && $rep->clean() && !str_contains($rep->last['body'], 'Miguel Kiala'), "report $sec: real data");
}
$rep->request('pages/reports.php?sec=progress&export=csv');
check(str_contains($rep->last['headers'], 'text/csv') && str_contains($rep->last['body'], 'aluno@demo.local'), 'report CSV export lists enrolled students');
$rep->request('pages/overview.php');
check(!str_contains($rep->last['body'], 'tab.php?id=forum'), 'unfinished sections are not in the menus');

/* ---------- Search ---------- */
$student->request('pages/search.php?q=navegadores');
check(str_contains($student->last['body'], '<mark>Navegadores</mark>'), 'search finds a lesson and marks the match');
$student->request('pages/search.php?q=formularios');
check(str_contains($student->last['body'], 'Formulários acessíveis'), 'search ignores accents');
$student->request('pages/search.php?q=%3Cscript%3E');
check(str_contains($student->last['body'], 'value="&lt;script&gt;"') && !str_contains($student->last['body'], '«<script>»'), 'search escapes the query');
$student->request('pages/profile.php?export=json');
check(str_contains($student->last['headers'], 'application/json') && str_contains($student->last['body'], '"aluno@demo.local"'), 'a user downloads their data (JSON)');

/* ---------- Profile photo (only when the demo student has none, so nothing of theirs is lost) ---------- */
$student->request('pages/profile.php');
if (!$writeCourses || str_contains($student->last['body'], 'avatar--img')) {
    echo "  · profile photo skipped (add --write-courses; the demo student must have no photo)\n";
} else {
    $img = tempnam(sys_get_temp_dir(), 'sp');
    $gd  = imagecreatetruecolor(400, 300);
    imagefill($gd, 0, 0, imagecolorallocate($gd, 30, 160, 200));
    imagejpeg($gd, $img);
    $token = $student->csrf('pages/profile.php');
    $student->request('pages/profile.php', ['csrf' => $token, 'action' => 'photo', 'photo' => new CURLFile($img, 'image/jpeg', 'foto.jpg')]);
    $student->request('pages/profile.php');
    preg_match('#<span class="avatar avatar--lg avatar--img"><img src="([^"]+)"#', $student->last['body'], $m);
    check(isset($m[1]), 'a student uploads a profile photo');
    $photo = html_entity_decode($m[1] ?? '');
    $guest->request(preg_replace('#^.*?/uploads/#', 'uploads/', $photo));
    check($guest->last['code'] === 200 && str_contains($guest->last['headers'], 'image/webp'), 'the photo is served as a small WebP');
    check(!preg_match('#/uploads/avatars/1\.webp#', $photo), 'the photo file name cannot be guessed from the user id');
    $student->request('pages/overview.php');
    check(str_contains($student->last['body'], 'avatar--img'), 'the photo shows in the top bar');
    $guest->request('uploads/avatars/');
    check($guest->last['code'] === 403 || $guest->last['code'] === 404, 'the photos folder cannot be listed');
    file_put_contents($img, '<?php echo "x"; ?>');
    $token = $student->csrf('pages/profile.php');
    $student->request('pages/profile.php', ['csrf' => $token, 'action' => 'photo', 'photo' => new CURLFile($img, 'image/jpeg', 'foto.jpg')]);
    $student->request('pages/profile.php');
    check(str_contains($student->last['body'], 'avatar--img') && str_contains($student->last['body'], 'flash--danger'), 'a file that is not a photo is refused and the old photo stays');
    $token = $student->csrf('pages/profile.php');
    $student->request('pages/profile.php', ['csrf' => $token, 'action' => 'photo_delete']);
    $student->request('pages/profile.php');
    check(!str_contains($student->last['body'], 'avatar--img'), 'the student removes the photo');
    @unlink($img);
}

/* ---------- Course editor (teacher) ---------- */
/** The editor form as a browser would post it, built from a course.json. */
function editor_form(array $c, string $csrf, string $rev, string $action): array
{
    $form = ['csrf' => $csrf, 'rev' => $rev, 'action' => $action, 'title' => (array) $c['title'], 'status' => $c['status'],
             'level' => $c['level'] ?? '', 'videos' => [], 'modules' => []];
    foreach ($c['videos'] as $key => $v) {
        $form['videos'][] = ['key' => $key] + $v;
    }
    foreach ($c['modules'] as $m) {
        $form['modules'][] = ['title' => (array) $m['title'], 'hours' => $m['hours'] ?? '',
                              'lessons' => array_map(fn($l) => ['id' => $l['id'], 'title' => (array) $l['title'], 'video' => $l['video']], $m['lessons'])];
    }
    return $form;
}
$teacher = $clients['formador'];
$courseFile = dirname(__DIR__) . '/courses/programacao-web/course.json';
$teacher->request('pages/course-edit.php?course=programacao-web');
preg_match('/name="csrf" value="([^"]+)"/', $teacher->last['body'], $m);
$edCsrf = $m[1] ?? '';
preg_match('/name="rev" value="([0-9a-f]*)"/', $teacher->last['body'], $m);
$edRev = $m[1] ?? '';
check($edCsrf !== '' && $edRev !== '' && $teacher->clean(), 'editor opens a course');
if (is_file($courseFile)) {
    $before = sha1_file($courseFile);
    $code   = $teacher->request('pages/course-edit.php?course=programacao-web',
        editor_form(json_decode(file_get_contents($courseFile), true), $edCsrf, $edRev, 'add_lesson:0'));
    check($code === 200 && $teacher->clean() && sha1_file($courseFile) === $before, '"add lesson" changes the form, not the file');
}
check($student->request('pages/course-edit.php?course=programacao-web', ['csrf' => 'x', 'action' => 'save']) === 403, 'students cannot post to the editor');

if (!$writeCourses) {
    echo "  · editor saves skipped (add --write-courses)\n";
} else {
    $slug  = 'smoke-' . bin2hex(random_bytes(3));
    $dir   = dirname(__DIR__) . "/courses/$slug";
    $token = $teacher->csrf('pages/course-edit.php?new=1');
    $teacher->request('pages/course-edit.php?new=1', ['csrf' => $token, 'action' => 'create', 'slug' => $slug, 'title' => ['pt' => 'Teste', 'en' => 'Test']]);
    check($teacher->last['code'] === 303 && is_file("$dir/course.json"), 'editor creates a draft course');
    if (is_file("$dir/course.json")) {
        $teacher->request("pages/course-edit.php?course=$slug");
        preg_match('/name="rev" value="([0-9a-f]*)"/', $teacher->last['body'], $m);
        $rev    = $m[1] ?? '';
        $course = json_decode(file_get_contents("$dir/course.json"), true);
        $before = sha1_file("$dir/course.json");

        $teacher->request("pages/course-edit.php?course=$slug", editor_form($course, 'bad', $rev, 'save'));
        check(sha1_file("$dir/course.json") === $before, 'save without CSRF is refused');

        $bad = editor_form($course, $token, $rev, 'save');
        $bad['modules'][0]['lessons'][0]['video'] = 'no-such-video';
        $teacher->request("pages/course-edit.php?course=$slug", $bad);
        check(sha1_file("$dir/course.json") === $before && str_contains($teacher->last['body'], 'ed-errors'), 'an invalid course is not saved');

        $good = editor_form($course, $token, $rev, 'save');
        $good['title']['pt'] = 'Teste guardado';
        $good['tags'] = 'a, b';
        $teacher->request("pages/course-edit.php?course=$slug", $good);
        $saved = json_decode((string) file_get_contents("$dir/course.json"), true);
        check($teacher->last['code'] === 303 && ($saved['title']['pt'] ?? '') === 'Teste guardado' && ($saved['tags'] ?? []) === ['a', 'b']
              && ($saved['$schema'] ?? '') === '../course.schema.json', 'editor saves a valid course (and keeps $schema)');

        $teacher->request("pages/course-edit.php?course=$slug", $good);      // same, stale revision
        check(str_contains($teacher->last['body'], 'ed-errors') && sha1_file("$dir/course.json") !== $before, 'a stale revision is refused');

        // Video upload in pieces: refused without rights, resumes, checks the content, and the file ends up in media/.
        $video = "\0\0\0\x18ftypmp42" . random_bytes(70_000);
        $tmp   = tempnam(sys_get_temp_dir(), 'spv');
        $up    = function (Client $who, array $more, ?string $bytes = null, string $name = 'Aula nº 1.mp4') use ($slug, $token, $video, $tmp): array {
            if ($bytes !== null) {
                file_put_contents($tmp, $bytes);
                $more['piece'] = new CURLFile($tmp, 'application/octet-stream', 'piece');
            }
            $code = $who->request('api/video-upload.php', $more + ['csrf' => $token, 'course' => $slug, 'name' => $name, 'size' => (string) strlen($video), 'modified' => '1']);
            return [$code, json_decode($who->last['body'], true) ?? []];
        };
        check($up($guest, [])[0] === 401 && $up($student, [])[0] === 403, 'only course editors can upload videos');
        check($up($teacher, ['csrf' => 'bad'])[0] === 403 && $up($teacher, ['course' => '../x'])[0] === 404, 'video upload needs CSRF and a real course');
        check($up($teacher, [], null, 'aula.php')[0] === 422 && $up($teacher, ['size' => '99999999999999'])[0] === 422, 'other file types and huge videos are refused');
        check($up($teacher, ['offset' => '0'], '<?php echo 1; // not a video')[0] === 422, 'a file that is not a video is refused at the first piece');
        [$c1, $r1] = $up($teacher, ['offset' => '0'], substr($video, 0, 40_000));
        [$c2, $r2] = $up($teacher, ['offset' => '0'], substr($video, 0, 40_000));
        check($c1 === 200 && $r1['offset'] === 40_000 && $c2 === 409 && $r2['offset'] === 40_000, 'a repeated piece is not added twice');
        check(($up($teacher, [])[1]['offset'] ?? 0) === 40_000 && !glob("$dir/media/*.mp4"), 'an interrupted upload knows where to continue, and is not in the course yet');
        [$c3, $r3] = $up($teacher, ['offset' => '40000'], substr($video, 40_000));
        $file = $r3['file'] ?? '-';
        check($c3 === 200 && preg_match('#^media/[a-z0-9_-]+\.mp4$#', $file) && @file_get_contents("$dir/$file") === $video, 'the finished video is identical and has a safe name');
        unlink($tmp);

        // The uploaded video in one lesson; a file in use cannot be deleted. Then a YouTube address.
        $saveVideo = function (string $src) use ($teacher, $slug, $dir, $token): array {
            $teacher->request("pages/course-edit.php?course=$slug");
            preg_match('/name="rev" value="([0-9a-f]*)"/', $teacher->last['body'], $m);
            $f = editor_form(json_decode(file_get_contents("$dir/course.json"), true), $token, $m[1] ?? '', 'save');
            $f['videos'][array_key_first($f['videos'])]['src'] = $src;
            $teacher->request("pages/course-edit.php?course=$slug", $f);
            return $f;
        };
        $f = $saveVideo($file);
        $f['action'] = 'del_media:' . basename($file);
        $teacher->request("pages/course-edit.php?course=$slug", $f);
        check(is_file("$dir/$file") && str_contains($teacher->last['body'], 'ed-errors'), 'a video in use cannot be deleted');
        $saveVideo('https://youtu.be/aqz-KE-bpKQ?t=3');
        $teacher->request("pages/lessons.php?course=$slug");
        check($teacher->clean() && str_contains($teacher->last['body'], 'data-youtube="aqz-KE-bpKQ"') && str_contains($teacher->last['body'], 'assets/js/youtube.js')
              && !str_contains($teacher->last['body'], 'youtube.com/embed'), 'a YouTube address plays as a lesson, and loads nothing from YouTube before play');
        $before = sha1_file("$dir/course.json");
        $f = $saveVideo('https://www.youtube.com/@some-channel');
        check(sha1_file("$dir/course.json") === $before, 'a YouTube address that is not a video is refused');
        $teacher->request("pages/course-edit.php?course=$slug", ['action' => 'del_media:' . basename($file)] + $f);
        clearstatcache();                                    // the server deleted it: do not answer from this process's memory
        check(!is_file("$dir/$file"), 'a video no longer in use can be deleted');

        // Cover: a big picture becomes a light WebP, shown in the catalogue and on the course page once saved.
        if (function_exists('imagewebp')) {
            $tmp = tempnam(sys_get_temp_dir(), 'spc');
            imagepng(imagecreatetruecolor(2400, 1050), $tmp);
            $sendCover = function (string $action, ?string $path) use ($teacher, $slug, $dir, $token): array {
                $teacher->request("pages/course-edit.php?course=$slug");
                preg_match('/name="rev" value="([0-9a-f]*)"/', $teacher->last['body'], $m);
                $f    = editor_form(json_decode(file_get_contents("$dir/course.json"), true), $token, $m[1] ?? '', $action);
                $flat = [];
                foreach (explode('&', http_build_query($f)) as $pair) {      // CURLFile needs a flat list of fields
                    [$k, $v] = explode('=', $pair, 2);
                    $flat[urldecode($k)] = urldecode($v);
                }
                $teacher->request("pages/course-edit.php?course=$slug", $path ? $flat + ['cover_file' => new CURLFile($path, 'image/png', 'Capa.png')] : $flat);
                preg_match('/name="cover"[^>]*? value="([^"]*)"/', $teacher->last['body'], $c);
                return [$f, $c[1] ?? ''];
            };
            [$f, $cover] = $sendCover('upload_cover', $tmp);
            $size = @getimagesize("$dir/$cover");
            check(preg_match('#^media/capa-[0-9a-f]{10}\.webp$#', $cover) && $size && $size[0] === 1600 && $size[2] === IMAGETYPE_WEBP
                  && !str_contains(file_get_contents("$dir/course.json"), $cover), 'a cover is made smaller, and waits for "Save"');
            $teacher->request("pages/course-edit.php?course=$slug", ['cover' => $cover, 'action' => 'save'] + $f);
            $teacher->request('pages/courses.php');
            $inCatalog = str_contains($teacher->last['body'], "courses/$slug/$cover");
            $teacher->request("pages/overview.php?course=$slug");
            check($inCatalog && $teacher->clean() && str_contains($teacher->last['body'], "courses/$slug/$cover"), 'the cover shows in the catalogue and on the course page');
            file_put_contents($tmp, '<?php echo 1;');
            check($sendCover('upload_cover', $tmp)[1] !== 'media/Capa.png' && str_contains($teacher->last['body'], 'ed-errors'), 'a cover that is not a picture is refused');
            unlink($tmp);
        }

        // Enrollment with approval, on the throwaway course: request → approve → access → remove.
        $teacher->request("pages/course-edit.php?course=$slug");
        preg_match('/name="rev" value="([0-9a-f]*)"/', $teacher->last['body'], $m);
        $pub = editor_form(json_decode(file_get_contents("$dir/course.json"), true), $token, $m[1] ?? '', 'save');
        $pub['status'] = 'published';
        $pub['enrollment'] = 'approval';
        $teacher->request("pages/course-edit.php?course=$slug", $pub);
        check($teacher->last['code'] === 303, 'course published with enrollment by approval');

        $student->request("pages/overview.php?course=$slug");
        preg_match('/name="csrf" value="([^"]+)"/', $student->last['body'], $m);
        $student->request('pages/enroll.php', ['csrf' => $m[1] ?? '', 'course' => $slug, 'action' => 'enroll']);
        $student->request('pages/lessons.php');
        check(str_contains($student->last['body'], 'enroll-state--pending') && !str_contains($student->last['body'], 'id="video"'), 'student asks to join: request pending, lessons closed');

        $teacher->request("pages/overview.php?course=$slug");
        $teacher->request('pages/participants.php');
        preg_match('/value="approve:(\d+)"/', $teacher->last['body'], $m);
        $sid = $m[1] ?? '';
        check($sid !== '' && str_contains($teacher->last['body'], 'aluno@demo.local'), 'teacher sees the request');
        $teacher->request('pages/notifications.php');
        check(str_contains($teacher->last['body'], 'Ana Ventura') && str_contains($teacher->last['body'], 'is-unread'), 'teachers are notified of the request');
        $teacher->request('pages/participants.php', ['csrf' => $token, 'action' => "approve:$sid"]);
        $student->request('pages/lessons.php');
        check(str_contains($student->last['body'], '"course":"' . $slug . '"'), 'after approval the student opens the lessons');
        $student->request('pages/notifications.php');
        check(str_contains($student->last['body'], 'Teste guardado') && str_contains($student->last['body'], 'bell-btn__count'), 'the student is notified of the approval (bell shows a count)');

        // Quiz: the teacher adds one (pass 60%, 2 attempts, certificate needs 50%); the student fails, then passes.
        $teacher->request("pages/course-edit.php?course=$slug");
        preg_match('/name="rev" value="([0-9a-f]*)"/', $teacher->last['body'], $m);
        $qrev  = $m[1] ?? '';
        $qform = editor_form(json_decode(file_get_contents("$dir/course.json"), true), $token, $qrev, 'add_quiz:0');
        $qform['status'] = 'published';
        $qform['enrollment'] = 'approval';
        $teacher->request("pages/course-edit.php?course=$slug", $qform);
        check(str_contains($teacher->last['body'], 'class="ed-quiz"') && str_contains($teacher->last['body'], 'value="m1-quiz"'), '"add quiz" shows a quiz form');
        $qform['action'] = 'save';
        $qform['certificate_grade'] = '50';
        $qform['modules'][0]['quiz'] = ['id' => 'm1-quiz', 'title' => ['pt' => 'Teste rápido', 'en' => 'Quick test'], 'pass' => '60', 'attempts' => '2',
            'questions' => [
                ['id' => 'q1', 'type' => 'single', 'text' => ['pt' => 'Qual?'], 'options' => ['pt' => "Errada\n* Certa", 'en' => "Wrong\nRight"], 'explain' => ['pt' => 'SEGREDO-EXPLICACAO']],
                ['id' => 'q2', 'type' => 'truefalse', 'text' => ['pt' => 'Falso?'], 'answer_tf' => '0'],
                ['id' => 'q3', 'type' => 'short', 'text' => ['pt' => 'Protocolo?'], 'answer_short' => "HTTP\nprotocolo http"],
            ]];
        $teacher->request("pages/course-edit.php?course=$slug", $qform);
        $q = json_decode(file_get_contents("$dir/course.json"), true)['modules'][0]['quiz'] ?? [];
        check($teacher->last['code'] === 303 && ($q['questions'][0]['answer'] ?? null) === 1 && ($q['questions'][0]['options'][1] ?? null) === ['pt' => 'Certa', 'en' => 'Right']
              && ($q['questions'][1]['answer'] ?? null) === false && ($q['questions'][2]['answer'] ?? null) === ['HTTP', 'protocolo http'] && ($q['attempts'] ?? null) === 2,
              'editor saves a quiz (right options marked with *)');

        $student->request('pages/quizzes.php?id=m1-quiz');
        check($student->last['code'] === 200 && str_contains($student->last['body'], 'Qual?') && !str_contains($student->last['body'], 'SEGREDO'), 'the student opens the quiz (no answers in the page)');
        preg_match('/name="csrf" value="([^"]+)"/', $student->last['body'], $m);
        $qcsrf = $m[1] ?? '';
        $student->request('pages/quizzes.php?id=m1-quiz', ['csrf' => $qcsrf, 'a' => ['q1' => '0', 'q2' => '1', 'q3' => 'ftp']]);
        preg_match('/^Location: (.*attempt=\d+)/mi', $student->last['headers'], $m);
        $student->request('pages/quizzes.php?id=m1-quiz&attempt=' . preg_replace('/.*attempt=/', '', trim($m[1] ?? '')));
        check(str_contains($student->last['body'], 'quiz-review__item is-wrong') && !str_contains($student->last['body'], 'SEGREDO'), 'a wrong attempt is graded 0 and the answers stay hidden');

        preg_match('/"csrf":"([^"]+)"/', ($student->request('pages/lessons.php') ? $student->last['body'] : ''), $m);
        $student->request('api/progress.php', null, ['action' => 'complete', 'csrf' => $m[1] ?? '', 'course' => $slug, 'lesson' => '1-1', 'done' => true]);
        $student->request("pages/overview.php?course=$slug");
        check(!str_contains($student->last['body'], 'value="issue"') && str_contains($student->last['body'], 'next-list'), 'below the minimum grade there is no certificate (quiz in next activities)');

        $student->request('pages/quizzes.php?id=m1-quiz', ['csrf' => $qcsrf, 'a' => ['q1' => '1', 'q2' => '0', 'q3' => ' Protocolo HTTP ']]);
        preg_match('/^Location: (.*attempt=\d+)/mi', $student->last['headers'], $m);
        $student->request('pages/quizzes.php?id=m1-quiz&attempt=' . preg_replace('/.*attempt=/', '', trim($m[1] ?? '')));
        check(str_contains($student->last['body'], 'quiz-result is-passed') && str_contains($student->last['body'], 'SEGREDO-EXPLICACAO'), 'a right attempt passes and shows the explanations');
        $student->request('pages/quizzes.php?id=m1-quiz');
        check($student->last['code'] === 303, 'with no attempts left the quiz opens on the result');
        $teacher->request("pages/overview.php?course=$slug");
        $teacher->request('pages/grades.php');
        check(str_contains($teacher->last['body'], 'aluno@demo.local') && str_contains($teacher->last['body'], 'grade grade--ok">100%'), 'the gradebook shows the best score');
        $teacher->request('pages/grades.php?export=csv');
        check(str_contains($teacher->last['headers'], 'text/csv') && str_contains($teacher->last['body'], 'Teste rápido'), 'gradebook CSV export');
        $teacher->request('pages/reports.php?sec=risk', ['csrf' => $token, 'action' => "remind:$sid"]);
        $teacher->request('pages/reports.php?sec=risk', ['csrf' => $token, 'action' => "remind:$sid"]);
        check(str_contains($teacher->last['body'] . $teacher->request('pages/reports.php?sec=risk') . $teacher->last['body'], 'flash--warning'), 'a second reminder on the same day is refused');
        $student->request('pages/notifications.php');
        check(substr_count($student->last['body'], 'bi-alarm') === 1, 'the student gets one reminder');

        if (in_array('discussion', $plugins, true)) {
            // Class questions: ask at a minute, the teacher answers and marks it best, the student is told.
            $lessonPath = "pages/lessons.php?course=$slug&l=1-1";
            $t = $student->csrf($lessonPath);
            check(str_contains($student->last['body'], 'id="paneQuestions"'), 'discussion: the lesson has a Questions tab');
            $student->request('plugin.php?id=discussion&page=post', ['csrf' => $t, 'action' => 'ask', 'course' => $slug, 'lesson' => '1-1', 'time' => '42.6', 'body' => "Porque <b>isto</b>?\nSegunda linha"]);
            check($student->last['code'] === 303 && preg_match('/#q-(\d+)/', $student->last['headers'], $qm), 'discussion: a student asks at a minute');
            $qid = (int) ($qm[1] ?? 0);
            $student->request($lessonPath);
            check(str_contains($student->last['body'], 'Porque &lt;b&gt;isto&lt;/b&gt;?<br />') && str_contains($student->last['body'], 'data-t="43"'), 'discussion: the question shows escaped, at 0:43');
            $t = $teacher->csrf($lessonPath);
            $teacher->request('plugin.php?id=discussion&page=index&filter=open');
            check(str_contains($teacher->last['body'], "id=\"q-$qid\""), 'discussion: the teacher sees it as unanswered');
            $teacher->request('plugin.php?id=discussion&page=post', ['csrf' => $t, 'action' => 'answer', 'id' => $qid, 'body' => 'Porque sim.', 'back' => $lessonPath]);
            $teacher->request($lessonPath);
            preg_match('/name="id" value="(\d+)">\s*<input type="hidden" name="back"[^>]*>\s*<button class="btn btn-link btn-sm" name="action" value="accept"/', $teacher->last['body'], $am);
            $teacher->request('plugin.php?id=discussion&page=post', ['csrf' => $t, 'action' => 'accept', 'id' => (int) ($am[1] ?? 0), 'back' => $lessonPath]);
            $student->request($lessonPath);
            check(str_contains($student->last['body'], 'dq-post--best') && str_contains($student->last['body'], 'is-solved'), 'discussion: the teacher answers and marks the best answer');
            $student->request('pages/notifications.php');
            check(str_contains($student->last['body'], 'respondeu à tua pergunta'), 'discussion: the student is told about the answer');
            $t = $student->csrf($lessonPath);
            $student->request('plugin.php?id=discussion&page=post', ['csrf' => $t, 'action' => 'accept', 'id' => (int) ($am[1] ?? 0), 'back' => $lessonPath]);
            check($student->last['code'] === 403, 'discussion: a student cannot mark the best answer');
            $student->request('plugin.php?id=discussion&page=post', ['csrf' => $t, 'action' => 'delete', 'id' => $qid, 'back' => $lessonPath]);
            $student->request($lessonPath);
            check(!str_contains($student->last['body'], 'Segunda linha') && str_contains($student->last['body'], 'Porque sim.'), 'discussion: the author deletes the question; the answers stay');
            $student->request('plugin.php?id=discussion&page=post', ['csrf' => $t, 'action' => 'ask', 'course' => 'programacao-web-nao-existe', 'lesson' => '1-1', 'body' => 'x']);
            check($student->last['code'] === 403, 'discussion: no questions on courses the student cannot open');
        }

        if (in_array('cohorts', $plugins, true)) {
            // Class groups: own dates for the student, and a private iCal feed.
            $teacher->request("pages/overview.php?course=$slug");
            $t = $teacher->csrf('plugin.php?id=cohorts');
            $starts = date('Y-m-d', strtotime('-10 days'));
            $ends   = date('Y-m-d', strtotime('+20 days'));
            $teacher->request('plugin.php?id=cohorts', ['csrf' => $t, 'action' => 'save', 'name' => 'Turma <A>', 'starts' => $ends, 'ends' => $starts]);
            $teacher->request('plugin.php?id=cohorts');
            check(str_contains($teacher->last['body'], 'flash--danger'), 'cohorts: a group that ends before it starts is refused');
            $teacher->request('plugin.php?id=cohorts', ['csrf' => $t, 'action' => 'save', 'name' => 'Turma <A>', 'starts' => $starts, 'ends' => $ends]);
            $teacher->request('plugin.php?id=cohorts');
            preg_match('/id="g-(\d+)"/', $teacher->last['body'], $gm);
            $gid = (int) ($gm[1] ?? 0);
            check($gid > 0 && str_contains($teacher->last['body'], 'Turma &lt;A&gt;'), 'cohorts: a teacher creates a group (name escaped)');
            $teacher->request('plugin.php?id=cohorts', ['csrf' => $t, 'action' => 'add', 'group' => $gid, 'users' => [$sid, 3]]);
            $student->request("pages/overview.php?course=$slug");
            check(str_contains($student->last['body'], fmt_date_smoke($starts)), 'cohorts: the student sees the group dates on the course page');
            $student->request('plugin.php?id=cohorts');
            check(str_contains($student->last['body'], 'Turma &lt;A&gt;') && str_contains($student->last['body'], 'coh-item--module'), 'cohorts: the student sees the group and the study calendar');
            preg_match('/id="coh-url" value="([^"]+)"/', $student->last['body'], $im);
            $feed = preg_replace('#^.*?/(plugin\.php\?)#', '$1', html_entity_decode($im[1] ?? ''));
            $guest->request($feed);
            $ics   = $guest->last['body'];
            $lines = explode("\r\n", rtrim($ics, "\r\n"));
            check($guest->last['code'] === 200 && str_contains($guest->last['headers'], 'text/calendar') && str_starts_with($ics, "BEGIN:VCALENDAR\r\n")
                  && str_contains($ics, 'DTSTART;VALUE=DATE:' . str_replace('-', '', $starts)) && !array_filter($lines, fn($l) => strlen($l) > 75 || str_contains($l, "\n")),
                  'cohorts: the private calendar feed is valid iCal (group dates, lines folded)');
            check($guest->request(preg_replace('/k=[0-9a-f]+/', 'k=0000', $feed)) === 404, 'cohorts: a wrong calendar key gives nothing');
            $t = $student->csrf('plugin.php?id=cohorts');
            check($student->request('plugin.php?id=cohorts', ['csrf' => $t, 'action' => 'delete', 'group' => $gid]) === 403, 'cohorts: a student cannot change groups');
            $teacher->request('plugin.php?id=cohorts');
            check(substr_count($teacher->last['body'], '<li>') >= 1 && !str_contains($teacher->last['body'], 'admin@demo.local</small>'), 'cohorts: only enrolled students can be added');
        }

        if (in_array('messaging', $plugins, true)) {
            // Phone alerts: works without tokens (says so), and the webhook only answers Telegram.
            // The full flow (codes, /start, /stop, WhatsApp) needs a fake API server: see plugins/messaging/README.md.
            $student->request('plugin.php?id=messaging');
            check($student->last['code'] === 200 && $student->clean() && str_contains($student->last['body'], 'Avisos no telem'), 'messaging: the phone alerts page opens');
            check($guest->request('plugin.php?id=messaging&page=webhook') === 405, 'messaging: the webhook only takes POST');
            check($guest->request('plugin.php?id=messaging&page=webhook', null, ['update_id' => 1]) === 403, 'messaging: the webhook refuses calls without the secret');
            check($student->request('plugin.php?id=messaging&page=admin') === 403, 'messaging: a student cannot open the admin page');
            $t = $student->csrf('plugin.php?id=messaging');
            $student->request('plugin.php?id=messaging', ['csrf' => $t, 'action' => 'wa_verify', 'code' => '123456']);
            check($student->last['code'] === 303 && !str_contains($student->last['headers'], 't.me'), 'messaging: actions without a channel set up do nothing');
        }

        if (in_array('ctf', $plugins, true)) {
            // CTF challenges: flag kept as a hash, hints cost points, tries are limited.
            $teacher->request("pages/overview.php?course=$slug");
            $t = $teacher->csrf('plugin.php?id=ctf&page=edit');
            $teacher->request('plugin.php?id=ctf&page=edit', ['csrf' => $t, 'action' => 'save', 'title' => 'Smoke <b>', 'category' => 'Web', 'body' => 'Use `x`.',
                'points' => 100, 'flag' => 'SP{smoke-flag}', 'lab_url' => 'https://lab.example.org/', 'published' => 1, 'hint_body' => ['Pista um', '', ''], 'hint_cost' => [30, 0, 0]]);
            preg_match('/[?&]c=(\d+)/', $teacher->last['headers'], $cm);
            $cid = (int) ($cm[1] ?? 0);
            check($cid > 0, 'ctf: a teacher creates a challenge');
            $student->request("pages/overview.php?course=$slug");
            $student->request("plugin.php?id=ctf&page=challenge&c=$cid");
            check($student->clean() && str_contains($student->last['body'], 'Smoke &lt;b&gt;') && str_contains($student->last['body'], '<code>x</code>') && !str_contains($student->last['body'], 'smoke-flag'), 'ctf: the student sees the challenge (escaped, no flag in the page)');
            $t = $student->csrf("plugin.php?id=ctf&page=challenge&c=$cid");
            $student->request("plugin.php?id=ctf&page=challenge&c=$cid", ['csrf' => $t, 'action' => 'flag', 'flag' => 'SP{wrong}']);
            $student->request("plugin.php?id=ctf&page=challenge&c=$cid");
            check(str_contains($student->last['body'], 'flash--danger'), 'ctf: a wrong flag is refused');
            preg_match('/name="hint" value="(\d+)"/', $student->last['body'], $hm);
            $student->request("plugin.php?id=ctf&page=challenge&c=$cid", ['csrf' => $t, 'action' => 'hint', 'hint' => (int) ($hm[1] ?? 0)]);
            $student->request("plugin.php?id=ctf&page=challenge&c=$cid", ['csrf' => $t, 'action' => 'flag', 'flag' => ' SP{smoke-flag} ']);
            $student->request('plugin.php?id=ctf');
            check(str_contains($student->last['body'], '<strong>70</strong>') && str_contains($student->last['body'], 'ctf-card is-solved'), 'ctf: the right flag scores the points minus the hint');
            check($student->request("plugin.php?id=ctf&page=edit&c=$cid") === 403, 'ctf: a student cannot edit challenges');
        }

        if (in_array('exercises', $plugins, true)) {
            // Code exercises: the code runs in the browser; the server keeps submissions and guards access.
            $teacher->request("pages/overview.php?course=$slug");
            $t = $teacher->csrf('plugin.php?id=exercises&page=edit');
            $teacher->request('plugin.php?id=exercises&page=edit', ['csrf' => $t, 'action' => 'save', 'title' => 'Smoke <b>', 'lang' => 'js', 'lesson_id' => '',
                'body' => 'Use `x`.', 'starter' => '', 'tests' => 'um :: f() === 1', 'solution' => 'function f() { return 98765; }', 'position' => 0, 'published' => 1]);
            preg_match('/[?&]x=(\d+)/', $teacher->last['headers'], $xm);
            $xid = (int) ($xm[1] ?? 0);
            check($xid > 0, 'exercises: a teacher creates an exercise');
            $url = "plugin.php?id=exercises&page=exercise&x=$xid";
            $student->request("pages/overview.php?course=$slug");
            $student->request($url);
            check($student->clean() && str_contains($student->last['body'], 'Smoke &lt;b&gt;') && !str_contains($student->last['body'], '98765'), 'exercises: the student sees it (escaped, without the solution)');
            preg_match('/<meta name="csrf" content="([^"]+)"/', $student->last['body'], $mm);
            check($student->request($url, null, ['code' => 'x', 'results' => [true]]) === 403, 'exercises: submitting needs the CSRF token');
            $student->request($url, null, ['csrf' => $mm[1] ?? '', 'code' => 'function f() { return 1; }', 'results' => [true]]);
            $r = json_decode($student->last['body'], true);
            check(($r['passed'] ?? false) === true && str_contains($r['solution'] ?? '', '98765'), 'exercises: passing stores the submission and shows the solution');
            check($student->request("plugin.php?id=exercises&page=results&x=$xid") === 403
                && $student->request("plugin.php?id=exercises&page=edit&x=$xid") === 403, 'exercises: a student cannot see results or edit');
            check($teacher->request("plugin.php?id=exercises&page=results&x=$xid") === 200 && $teacher->clean() && str_contains($teacher->last['body'], 'return 1;'), 'exercises: the teacher sees the submission');

            // Exam mode: nothing before "Start", explanation required, the solution is never sent.
            $t = $teacher->csrf("plugin.php?id=exercises&page=edit&x=$xid");
            $teacher->request("plugin.php?id=exercises&page=edit&x=$xid", ['csrf' => $t, 'action' => 'save', 'title' => 'Smoke exam', 'lang' => 'js', 'lesson_id' => '',
                'body' => 'STATEMENT-X', 'starter' => '', 'tests' => 'um :: f() === 1', 'solution' => 'function f() { return 98765; }', 'position' => 0, 'published' => 1, 'exam' => 1]);
            $student->request($url);
            check(str_contains($student->last['body'], 'value="start"') && !str_contains($student->last['body'], 'STATEMENT-X'), 'exam: only the rules before starting');
            preg_match('/name="csrf" value="([^"]+)"/', $student->last['body'], $sm);
            $examToken = $sm[1] ?? '';
            $send  = ['csrf' => $examToken, 'code' => 'function f() { return 1; }', 'results' => [true]];
            check($student->request($url, null, $send) === 403, 'exam: submitting before starting is refused');
            $student->request($url, ['csrf' => $examToken, 'action' => 'start']);
            check($student->request($url, null, $send) === 400, 'exam: an explanation is required');
            $student->request($url, null, ['csrf' => $examToken, 'seen' => ['pastes' => 2, 'leaves' => 1, 'typed' => 5]]);
            $student->request($url, null, $send + ['explanation' => 'This function just returns the number one.']);
            $r = json_decode($student->last['body'], true);
            check(($r['passed'] ?? false) === true && !isset($r['solution']), 'exam: submitted, without the solution');
            $teacher->request("plugin.php?id=exercises&page=results&x=$xid");
            check($teacher->clean() && str_contains($teacher->last['body'], 'returns the number one') && substr_count($teacher->last['body'], 'ex-signal is-warn') >= 1, 'exam: the teacher sees the explanation and the signals');
        }

        if (in_array('institution-reports', $plugins, true)) {
            // Advanced reports (pro): admins only; every page renders and the CSV has a BOM.
            $admin = $clients['admin'];
            $admin->request("plugin.php?id=institution-reports&page=institution");
            check($admin->last['code'] === 200 && $admin->clean() && str_contains($admin->last['body'], 'ir-kpis'), 'reports: the institution overview renders');
            $admin->request("plugin.php?id=institution-reports&page=funnel&course=$slug");
            check($admin->last['code'] === 200 && $admin->clean() && str_contains($admin->last['body'], 'ir-funnel'), 'reports: the module funnel renders');
            $admin->request("plugin.php?id=institution-reports&page=items&course=$slug");
            check($admin->last['code'] === 200 && $admin->clean(), 'reports: the question analysis renders');
            $admin->request("plugin.php?id=institution-reports&page=items&course=$slug&format=csv");
            check(str_starts_with($admin->last['body'], "\xEF\xBB\xBF") && str_contains($admin->last['headers'], 'text/csv'), 'reports: CSV export');
            check($teacher->request('plugin.php?id=institution-reports&page=institution') === 403, 'reports: a teacher cannot open them');
        }

        // Certificate: complete the only lesson, get it, check it publicly, revoke it.
        preg_match('/"csrf":"([^"]+)"/', $student->last['body'], $m);
        $student->request('api/progress.php', null, ['action' => 'complete', 'csrf' => $m[1] ?? '', 'course' => $slug, 'lesson' => '1-1', 'done' => true]);
        $student->request("pages/overview.php?course=$slug");
        check(str_contains($student->last['body'], 'value="issue"'), 'a completed course offers the certificate');
        preg_match('/name="csrf" value="([^"]+)"/', $student->last['body'], $m);
        $student->request('pages/certificates.php', ['csrf' => $m[1] ?? '', 'course' => $slug, 'action' => 'issue']);
        preg_match('/^Location: .*certificate\.php\?c=([A-Z0-9-]+)/mi', $student->last['headers'], $m);
        $code = $m[1] ?? '';
        check($student->last['code'] === 303 && $code !== '', 'the student gets a certificate');
        $guest->request("certificate.php?c=$code");
        check($guest->last['code'] === 200 && str_contains($guest->last['body'], 'Ana Ventura') && str_contains($guest->last['body'], 'flash--success')
              && str_contains($guest->last['body'], '<svg class="cert__qr"'), 'anyone can check the certificate (with a QR code)');

        // Open Badges 3.0: the JSON-LD credential, the signed VC-JWT, checked with the published key.
        $student->request("certificate.php?c=$code");
        check(str_contains($student->last['body'], "badge.php?c=$code&amp;format=jwt"), 'the owner can download the certificate as an Open Badge');
        $guest->request("badge.php?c=$code");
        $vc = json_decode($guest->last['body'], true);
        check($guest->last['code'] === 200 && in_array('OpenBadgeCredential', (array) ($vc['type'] ?? []), true)
              && in_array('https://purl.imsglobal.org/spec/ob/v3p0/context-3.0.3.json', (array) ($vc['@context'] ?? []), true), 'the badge is an OpenBadgeCredential (OB 3.0 context)');
        $ident = $vc['credentialSubject']['identifier'][0] ?? [];
        check(!str_contains($guest->last['body'], 'aluno@demo.local') && ($ident['identityHash'] ?? '') === 'sha256$' . hash('sha256', 'aluno@demo.local' . ($ident['salt'] ?? '')), 'the student is identified by a salted e-mail hash, not the e-mail');
        $guest->request("badge.php?c=$code&format=jwt");
        $jwt = explode('.', trim($guest->last['body']));
        $guest->request('badge.php?jwks');
        $jwk = json_decode($guest->last['body'], true)['keys'][0] ?? [];
        $b64 = fn(string $s) => (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4));
        $hdr = json_decode($b64($jwt[0] ?? ''), true);
        $pay = json_decode($b64($jwt[1] ?? ''), true);
        check(count($jwt) === 3 && ($hdr['alg'] ?? '') === 'RS256' && str_ends_with((string) ($hdr['kid'] ?? ''), '#' . ($jwk['kid'] ?? '-'))
              && openssl_verify($jwt[0] . '.' . $jwt[1], $b64($jwt[2]), jwk_to_pem($jwk), OPENSSL_ALGO_SHA256) === 1, 'the signed badge (VC-JWT RS256) verifies with the published key');
        $guest->request('badge.php?issuer');
        check(($pay['iss'] ?? 1) === (json_decode($guest->last['body'], true)['id'] ?? 2) && ($pay['jti'] ?? '') === ($vc['id'] ?? '-'), 'the badge names the issuer profile and the certificate');
        $teacher->request('pages/participants.php', ['csrf' => $token, 'action' => "revoke_cert:$sid"]);
        $guest->request('certificate.php?c=' . strtolower($code));
        check(str_contains($guest->last['body'], 'cert--revoked'), 'a revoked certificate shows as revoked (code typed in lower case)');
        check($guest->request("badge.php?c=$code&format=jwt") === 410, 'a revoked certificate gives no badge (410)');

        $teacher->request('pages/participants.php', ['csrf' => $token, 'action' => "remove:$sid"]);
        $student->request("pages/lessons.php?course=$slug");
        check(str_contains($student->last['body'], 'course-entry'), 'after removal the lessons are closed again');

        // CSV import: a teacher cannot create accounts (default); an admin can, and the new student gets a welcome e-mail.
        $newEmail = "$slug@example.invalid";
        $teacher->request('pages/participants.php', ['csrf' => $token, 'action' => 'import', 'rows' => "Nome;Email\nPessoa Nova;$newEmail"]);
        $teacher->request('pages/participants.php');
        check(str_contains($teacher->last['body'], $newEmail) && str_contains($teacher->last['body'], 'flash--warning'), 'a teacher import skips unknown e-mails');
        $admin = $clients['admin'];
        $admin->request("pages/overview.php?course=$slug");
        $admin->request('pages/participants.php');
        preg_match('/name="csrf" value="([^"]+)"/', $admin->last['body'], $m);
        $admin->request('pages/participants.php', ['csrf' => $m[1] ?? '', 'action' => 'import', 'rows' => "Nome;Email\nPessoa Nova;$newEmail\nAna;aluno@demo.local"]);
        $admin->request('pages/participants.php');
        check(str_contains($admin->last['body'], 'Pessoa Nova') && str_contains($admin->last['body'], 'Ana Ventura'), 'an admin import creates the account and enrols both');
        check(str_contains((string) @file_get_contents(dirname(__DIR__) . '/storage/mail.log'), "To: $newEmail"), 'the new student gets a welcome e-mail (mail.log)');

        // Duplicate the course: a draft with the same modules and quiz.
        $teacher->request('pages/course-edit.php?new=1', ['csrf' => $token, 'action' => 'create', 'slug' => "$slug-c", 'from' => $slug, 'title' => ['pt' => '', 'en' => '']]);
        $copy = json_decode((string) @file_get_contents("$dir-c/course.json"), true);
        check(($copy['status'] ?? '') === 'draft' && isset($copy['modules'][0]['quiz']) && str_contains((string) ($copy['title']['pt'] ?? ''), '('), 'a course is duplicated as a draft (quiz included)');
        $student->request('pages/overview.php?course=programacao-web');
    }
    // Clean up: the throwaway course, its history and its rows (progress, enrollment, certificate).
    $dbCfg = dirname(__DIR__) . '/config/database.php';
    if (is_file($dbCfg)) {
        $c   = require $dbCfg;
        $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset={$c['charset']}", $c['user'], $c['pass']);
        $pdo->prepare('DELETE FROM users WHERE email = ?')->execute(["$slug@example.invalid"]);
        $like = '%' . $slug . '%';
        $pdo->prepare('DELETE FROM notifications WHERE link LIKE ? OR params LIKE ?')->execute([$like, $like]);
        foreach (['certificates', 'quiz_attempts', 'lesson_notes', 'lesson_progress', 'activity_daily', 'enrollments'] as $table) {
            $pdo->prepare("DELETE FROM $table WHERE course_slug = ?")->execute([$slug]);
        }
        // Plugin tables, when the plugin was ever turned on.
        foreach (['discussion_posts', 'cohorts_groups', 'ctf_challenges', 'exercises_items'] as $table) {
            try {
                $pdo->prepare("DELETE FROM $table WHERE course_slug = ?")->execute([$slug]);
            } catch (PDOException) {
            }
        }
    }
    foreach ([$dir, "$dir-c", dirname(__DIR__) . "/storage/course-history/$slug"] as $d) {
        foreach (glob("$d/{,*/}*", GLOB_BRACE) ?: [] as $f) is_file($f) && unlink($f);
        foreach (array_reverse(glob("$d/*", GLOB_ONLYDIR) ?: []) as $f) rmdir($f);
        is_dir($d) && rmdir($d);
    }
    check(!is_dir($dir) && !is_dir("$dir-c"), 'throwaway courses removed');
}

/* ---------- Logout ---------- */
$student->request('auth/logout.php');
check($student->request('pages/overview.php') === 200, 'logout by GET does not sign out');
$token = $student->csrf('pages/overview.php');
$student->request('auth/logout.php', ['csrf' => $token]);
check($student->request('pages/overview.php') === 303, 'logout by POST signs out');

/* ---------- Internal files (Apache only: the PHP built-in server ignores .htaccess) ---------- */
if ($apache) {
    foreach (['config/app.php', 'includes/auth.php', 'lang/pt.json', 'courses/programacao-web/course.json', 'themes/savana/theme.json', 'storage/.gitignore', 'tools/check.php',
              'plugins/glossary/plugin.json', 'database/migrations/001_initial.sql'] as $path) {
        check($guest->request($path) === 403, "$path is not served");
    }
} else {
    echo "  · not Apache: .htaccess checks skipped\n";
}

echo $failed ? "\n$failed check(s) failed.\n" : "\nAll smoke checks passed.\n";
exit($failed ? 1 : 0);
