<?php
/**
 * Web installer: checks the server, asks for the database, the school and the first administrator,
 * writes .env and creates the tables. Delete this folder afterwards: the site stays blocked while it exists.
 */
const SP_INSTALLER = true;
require __DIR__ . '/../includes/layout.php';
require_once APP_ROOT . '/includes/setup.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$dev   = env('SP_ENV') === 'development';
$done  = !empty($_SESSION['installed_here']);          // this browser did the installation
$state = setup_state();
$post  = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['action'] ?? '') : '';
$error = null;
$bad   = [];

/* ---------- Delete this folder ---------- */
if ($post === 'delete' && $done && !$dev && csrf_valid($_POST['csrf'] ?? null)) {
    foreach (glob(__DIR__ . '/{,.}*', GLOB_BRACE) ?: [] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
    @rmdir(__DIR__);
    clearstatcache();
    if (!is_dir(__DIR__)) {
        unset($_SESSION['installed_here']);
        flash('success', t('setup.deleted'));
        redirect(url('auth/login.php'));
    }
    $error = t('setup.delete_failed');
}

if ($state === 'locked') {
    http_response_code(503);
    render_setup_page('setup.locked_title', 'setup.locked_text', '.env');
}

if ($state === 'installed') {
    if (!$done) {
        render_setup_page($dev ? 'setup.dev_title' : 'setup.blocked_title', $dev ? 'setup.dev_text' : 'setup.blocked_text', 'install/');
    }
    finish_page($error, $dev);
}

/* ---------- Server requirements ---------- */
$root   = APP_ROOT;
$checks = [
    ['setup.req_php',     PHP_VERSION_ID >= 80200, PHP_VERSION],
    ['setup.req_pdo',     extension_loaded('pdo_mysql'), 'pdo_mysql'],
    ['setup.req_sodium',  extension_loaded('sodium'), 'sodium'],
    ['setup.req_mb',      extension_loaded('mbstring'), 'mbstring'],
    ['setup.req_env',     is_file("$root/.env") ? is_writable("$root/.env") : is_writable($root), '.env'],
    ['setup.req_storage', is_writable("$root/storage"), 'storage/'],
    ['setup.req_uploads', is_writable("$root/uploads"), 'uploads/'],
    ['setup.req_courses', is_writable("$root/courses"), 'courses/'],
];
$ready = !array_filter($checks, fn($c) => !$c[1]);

/* ---------- Values: what was sent, or what is already configured ---------- */
$db      = config('database');
$localDb = is_file("$root/config/database.local.php");
$dbKeys  = ['db_host' => 'SP_DB_HOST', 'db_port' => 'SP_DB_PORT', 'db_name' => 'SP_DB_NAME', 'db_user' => 'SP_DB_USER', 'db_pass' => 'SP_DB_PASS'];
// Values the server sets by itself win over .env, so they cannot be changed here.
$fixed   = array_filter($dbKeys, fn($key) => $localDb || !in_array(getenv($key), [false, ''], true));
$https   = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$value   = [
    'db_host' => $db['host'], 'db_port' => (string) $db['port'], 'db_name' => $db['name'], 'db_user' => $db['user'], 'db_pass' => $db['pass'],
    'school' => env('SP_INSTITUTION', ''),
    'url'    => env('SP_PUBLIC_URL', ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(base_url(), '/')),
    'name'   => '', 'email' => '', 'password' => '',
];

if ($post === 'install' && $ready) {
    foreach ($value as $key => $old) {
        if (!isset($fixed[$key]) && is_string($_POST[$key] ?? null)) {
            $value[$key] = in_array($key, ['db_pass', 'password'], true) ? $_POST[$key] : trim($_POST[$key]);
        }
    }
    $value['email'] = strtolower($value['email']);
    $value['url']   = rtrim($value['url'], '/');
    $bad = array_filter([
        'db_host'  => preg_match('/^[A-Za-z0-9.:_-]+$/', $value['db_host']) ? null : 'setup.err_field',
        'db_port'  => ctype_digit($value['db_port']) && (int) $value['db_port'] >= 1 && (int) $value['db_port'] <= 65535 ? null : 'setup.err_field',
        'db_name'  => preg_match('/^[A-Za-z0-9_-]{1,64}$/', $value['db_name']) ? null : 'setup.err_db_name',
        'db_user'  => $value['db_user'] !== '' ? null : 'setup.err_field',
        'school'   => $value['school'] !== '' && mb_strlen($value['school']) <= 120 ? null : 'setup.err_field',
        'url'      => filter_var($value['url'], FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $value['url']) ? null : 'setup.err_url',
        'name'     => $value['name'] !== '' && mb_strlen($value['name']) <= 120 ? null : 'setup.err_field',
        'email'    => filter_var($value['email'], FILTER_VALIDATE_EMAIL) ? null : 'setup.err_email',
        'password' => ($why = password_problem($value['password'], $value['email'])) ? 'auth.err_password_' . $why : null,
    ]);
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $error = t('auth.err_csrf');
    } elseif (!$bad) {
        $error = install_now($value, $fixed, $dbKeys);
        if ($error === null) {
            session_regenerate_id(true);
            $_SESSION['installed_here'] = true;
            redirect(url('install/'));
        }
    }
    if ($error || $bad) {
        http_response_code(422);
    }
}

/** Runs the installation. Returns null, or the message to show. .env is marked as installed only at the end. */
function install_now(array $v, array $fixed, array $dbKeys): ?string
{
    @set_time_limit(120);
    try {
        $pdo = setup_connect(['host' => $v['db_host'], 'port' => (int) $v['db_port'], 'name' => $v['db_name'], 'user' => $v['db_user'], 'pass' => $v['db_pass']]);
    } catch (PDOException $e) {
        error_log('[install] ' . $e->getMessage());
        return match ((int) $e->getCode()) {
            1045, 1698 => t('setup.err_db_login'),
            1044, MYSQL_UNKNOWN_DATABASE => t('setup.err_db_create'),
            default => t('setup.err_db_connect'),
        };
    }
    try {
        setup_migrate($pdo);
        if (!setup_has_admin($pdo)) {                  // a database brought from another server keeps its administrators
            setup_admin($pdo, $v['name'], $v['email'], $v['password']);
        }
    } catch (PDOException $e) {
        error_log('[install] ' . $e->getMessage());
        return t('setup.err_tables', ['error' => $e->getMessage()]);
    }
    $env = ['SP_INSTITUTION' => $v['school'], 'SP_PUBLIC_URL' => $v['url']];
    foreach (array_diff_key($dbKeys, $fixed) as $field => $key) {
        $env[$key] = $v[$field];
    }
    return env_write($env + ['SP_INSTALLED' => date('Y-m-d')]) ? null : t('setup.err_env');
}

/** Last page: delete the folder. */
function finish_page(?string $error, bool $dev): never
{
    $canDelete = !$dev && is_writable(__DIR__) && is_writable(dirname(__DIR__));
    render_auth_page(['title' => 'setup.done_title', 'setup' => true], function () use ($error, $dev, $canDelete) { ?>
      <p class="auth__lead"><?= e(t('setup.done_text')) ?></p>
      <?php if ($error): ?>
        <div class="flash flash--danger" role="alert"><i class="bi bi-x-octagon" aria-hidden="true"></i><span><?= e($error) ?></span></div>
      <?php endif; ?>
      <div class="flash flash--danger" id="env-open" role="alert" hidden><i class="bi bi-shield-exclamation" aria-hidden="true"></i><span><?= e(t('setup.env_open')) ?></span></div>
      <div class="flash flash--warning"><i class="bi bi-folder-x" aria-hidden="true"></i><span><?= e(t($dev ? 'setup.dev_text' : 'setup.delete_text')) ?></span></div>
      <?php if ($canDelete): ?>
        <form method="post" class="auth__form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <button class="btn btn-grad auth__submit" type="submit"><i class="bi bi-trash3" aria-hidden="true"></i> <?= e(t('setup.delete_btn')) ?></button>
        </form>
      <?php else: ?>
        <a class="btn btn-grad auth__submit" href="<?= e(url('auth/login.php')) ?>"><?= e(t('setup.go_login')) ?></a>
      <?php endif; ?>
      <script>
        // The passwords are in .env: warn when this server hands it out (e.g. nginx, which does not read .htaccess).
        fetch(<?= json_encode(url('.env')) ?>, { method: 'HEAD', cache: 'no-store' })
          .then(function (r) { if (r.ok) document.getElementById('env-open').hidden = false; }).catch(function () {});
      </script>
    <?php });
    exit;
}

render_auth_page(['title' => 'setup.title', 'setup' => true], function () use ($checks, $ready, $value, $fixed, $bad, $error) {
    $field = function (string $name, string $type = 'text', array $attrs = []) use ($value, $fixed, $bad): void {
        if (isset($fixed[$name])) {
            $attrs = ['disabled' => true, 'data-hint' => t('setup.fixed')];
        }
        echo form_field($name, t('setup.f_' . $name), $type, $value[$name], $bad[$name] ?? null, $attrs);
    }; ?>
  <p class="auth__lead"><?= e(t('setup.lead')) ?></p>
  <?php if ($error): ?>
    <div class="flash flash--danger" role="alert"><i class="bi bi-x-octagon" aria-hidden="true"></i><span><?= e($error) ?></span></div>
  <?php endif; ?>

  <details class="setup-checks"<?= $ready ? '' : ' open' ?>>
    <summary><i class="bi <?= $ready ? 'bi-check-circle' : 'bi-x-octagon' ?>" aria-hidden="true"></i> <?= e(t($ready ? 'setup.req_ok' : 'setup.req_bad')) ?></summary>
    <ul>
      <?php foreach ($checks as [$label, $ok, $detail]): ?>
        <li class="<?= $ok ? 'is-ok' : 'is-bad' ?>"><i class="bi <?= $ok ? 'bi-check2' : 'bi-x-lg' ?>" role="img" aria-label="<?= e(t($ok ? 'setup.ok' : 'setup.missing')) ?>"></i>
          <span><?= e(t($label)) ?> <code><?= e($detail) ?></code></span></li>
      <?php endforeach; ?>
    </ul>
  </details>

  <?php if (!$ready): ?>
    <a class="btn btn-grad auth__submit" href="<?= e(url('install/')) ?>"><?= e(t('setup.retry')) ?></a>
  <?php else: ?>
  <form method="post" class="auth__form" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="install">
    <h2 class="setup-step"><?= e(t('setup.step_db')) ?></h2>
    <?php $field('db_name', 'text', ['required' => true, 'autocapitalize' => 'none', 'data-hint' => t('setup.hint_db')]);
    $field('db_user', 'text', ['required' => true, 'autocapitalize' => 'none', 'autocomplete' => 'off']);
    $field('db_pass', 'password', ['autocomplete' => 'off']); ?>
    <div class="setup-pair"><?php
    $field('db_host', 'text', ['required' => true, 'autocapitalize' => 'none']);
    $field('db_port', 'text', ['required' => true, 'inputmode' => 'numeric']); ?></div>
    <h2 class="setup-step"><?= e(t('setup.step_school')) ?></h2>
    <?php $field('school', 'text', ['required' => true, 'maxlength' => 120]);
    $field('url', 'url', ['required' => true, 'data-hint' => t('setup.hint_url')]); ?>
    <h2 class="setup-step"><?= e(t('setup.step_admin')) ?></h2>
    <?php $field('name', 'text', ['required' => true, 'autocomplete' => 'name', 'maxlength' => 120]);
    $field('email', 'email', ['required' => true, 'autocomplete' => 'username']);
    $field('password', 'password', ['required' => true, 'autocomplete' => 'new-password', 'data-hint' => t('setup.hint_password')]); ?>
    <button class="btn btn-grad auth__submit" type="submit"><?= e(t('setup.install_btn')) ?></button>
  </form>
  <?php endif; ?>
<?php });
