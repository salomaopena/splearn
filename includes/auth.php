<?php
/**
 * Session, sign-in, roles/permissions, CSRF, password reset and flash messages.
 */
require_once __DIR__ . '/password.php';
require_once __DIR__ . '/plugins.php';

const LOGIN_MAX_PER_EMAIL = 5;    // failed attempts per e-mail ...
const LOGIN_MAX_PER_IP    = 20;   // ... and per IP address ...
const LOGIN_WINDOW_MIN    = 15;   // ... in this many minutes
const REGISTER_MAX_PER_IP = 60;   // new accounts per hour from one address (a whole class may share it)

security_headers();

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');      // an id the server did not create is refused
    ini_set('session.use_only_cookies', '1');
    session_name('sp_session');
    session_set_cookie_params([
        'path'     => base_url(),
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

// The installer folder is still here: install first, then delete it (includes/setup.php).
if (PHP_SAPI !== 'cli' && !defined('SP_INSTALLER') && is_dir(APP_ROOT . '/install')) {
    require_once __DIR__ . '/setup.php';
    setup_guard();
}

/* =========================================================
   Current user
   ========================================================= */

/** The signed-in user (id, name, email, role), or null. Disabled accounts are signed out. */
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;
    if (empty($_SESSION['user_id']) || !db()) {
        return null;
    }
    $stmt = db()->prepare('SELECT id, name, email, role, status, password_hash FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $row = $stmt->fetch();
    if (!$row || $row['status'] !== 'active') {
        unset($_SESSION['user_id']);
        return null;
    }
    // A new password signs out every other device (sessions from before this check get their stamp now).
    $stamp = password_stamp($row['password_hash']);
    if (!hash_equals($_SESSION['password_stamp'] ??= $stamp, $stamp)) {
        unset($_SESSION['user_id'], $_SESSION['password_stamp']);
        return null;
    }
    unset($row['password_hash']);
    $row['id'] = (int) $row['id'];
    return $user = $row;
}

/** Changes whenever the password does. Kept in the session; the hash itself is not. */
function password_stamp(?string $hash): string
{
    return hash_hmac('sha256', (string) $hash, secret_key('session'));
}

/** Call after the signed-in user changes their own password: this device stays in, the others leave. */
function password_changed(string $hash): void
{
    session_regenerate_id(true);
    $_SESSION['password_stamp'] = password_stamp($hash);
}

/** Headers of every page: no framing by other sites, no guessing of file types, no full address sent to other sites. */
function security_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header_remove('X-Powered-By');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' && env('SP_ENV') !== 'development') {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function user_initials(string $name): string
{
    $words = preg_split('/\s+/', trim(preg_replace('/\(.*?\)/', '', $name)));
    $first = mb_substr($words[0] ?? '', 0, 1);
    $last  = count($words) > 1 ? mb_substr(end($words), 0, 1) : '';
    return mb_strtoupper($first . $last) ?: '?';
}

/** Does the signed-in user have this permission? (config/roles.php + permissions of active plugins) */
function can(string $permission): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    $perms = array_merge(config('roles')[$user['role']] ?? [], plugin_permissions()[$user['role']] ?? []);
    return in_array('*', $perms, true) || in_array($permission, $perms, true);
}

/* =========================================================
   Guards (call before any output)
   ========================================================= */

function redirect(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

/** Only a local path is accepted as the place to return to after signing in. */
function safe_next(?string $next): string
{
    $base = base_url();
    if (is_string($next) && str_starts_with($next, $base) && !str_starts_with($next, '//')
        && !preg_match('#[\r\n\\\\]|/\.\.?(/|$|\?)|%2e|%2f|%5c#i', $next)) {
        return $next;
    }
    return url('pages/overview.php');
}

function require_login(): array
{
    if (!db()) {
        render_setup_error();
    }
    $user = current_user();
    if (!$user) {
        flash('info', t('auth.login_required'));
        redirect(url('auth/login.php') . '?next=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));
    }
    return $user;
}

/** Shown when the database is not reachable or not installed. */
function render_setup_error(): never
{
    render_setup_page('setup.db_title', 'setup.db_missing', "php database/install.php\nphp database/create-admin.php");
}

/** A page for when the platform cannot be used yet. It needs neither the database nor the theme. */
function render_setup_page(string $title, string $text, string $code): never
{
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="' . e(current_lang()) . '"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>' . e(t($title)) . '</title><body style="font:16px/1.5 system-ui;background:#0B1120;color:#E2E8F0;display:grid;place-items:center;min-height:100vh;margin:0;padding:1rem;box-sizing:border-box">'
       . '<main style="max-width:520px"><p style="color:#22D3EE;font-weight:700;margin:0">' . e(config('app')['name']) . '</p><h1 style="font-size:1.5rem;margin:.25rem 0 .75rem">' . e(t($title)) . '</h1>'
       . '<p>' . e(t($text)) . '</p>'
       . '<pre style="background:#131C31;padding:1rem;border-radius:8px;overflow:auto">' . e($code) . '</pre></main></body></html>';
    exit;
}

/* =========================================================
   CSRF
   ========================================================= */

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_valid(?string $token): bool
{
    return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/* =========================================================
   Flash messages (shown once, on the next page)
   ========================================================= */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

/* =========================================================
   Sign in / out
   ========================================================= */

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);   // behind a proxy, configure it to set REMOTE_ADDR
}

/** Minutes the user must wait before trying again, or 0. */
function login_throttle(string $email): int
{
    $stmt = db()->prepare(
        'SELECT
            (SELECT COUNT(*) FROM login_attempts WHERE email = ? AND success = 0 AND attempted_at > NOW() - INTERVAL ? MINUTE) AS by_email,
            (SELECT COUNT(*) FROM login_attempts WHERE ip = ?    AND success = 0 AND attempted_at > NOW() - INTERVAL ? MINUTE) AS by_ip'
    );
    $stmt->execute([$email, LOGIN_WINDOW_MIN, client_ip(), LOGIN_WINDOW_MIN]);
    $n = $stmt->fetch();
    return ($n['by_email'] >= LOGIN_MAX_PER_EMAIL || $n['by_ip'] >= LOGIN_MAX_PER_IP) ? LOGIN_WINDOW_MIN : 0;
}

/**
 * Checks e-mail and password. Returns the user on success, or an error code:
 * 'throttled' | 'credentials' | 'disabled'.
 */
function attempt_login(string $email, string $password): array|string
{
    $email = strtolower(trim($email));
    if (login_throttle($email)) {
        return 'throttled';
    }

    $stmt = db()->prepare('SELECT id, name, email, role, status, password_hash FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    // Same work whether or not the account exists, so response time does not reveal it.
    $hash = $user['password_hash'] ?? '$2y$12$9HWpokQR4iA0.EIELBwqdewNS3P6cVaXPzGYbkYHBUj5zk6av2i0e';   // hash of a random string
    $ok   = password_verify($password, $hash) && $user && $user['password_hash'];

    db()->prepare('INSERT INTO login_attempts (email, ip, success) VALUES (?, ?, ?)')
        ->execute([$email, client_ip(), (int) $ok]);
    if (random_int(1, 50) === 1) {
        db()->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
    }

    if (!$ok) {
        return 'credentials';
    }
    if ($user['status'] !== 'active') {
        return 'disabled';
    }
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    login_user((int) $user['id']);
    unset($user['password_hash']);
    return $user;
}

function login_user(int $userId): void
{
    session_regenerate_id(true);                  // new session id: prevents session fixation
    $_SESSION['user_id'] = $userId;
    unset($_SESSION['csrf'], $_SESSION['password_stamp']);   // the stamp is set again by current_user()
    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$userId]);
    try {                                         // language of the e-mails sent to this user (includes/notifications.php)
        db()->prepare('UPDATE users SET lang = ? WHERE id = ?')->execute([current_lang(), $userId]);
    } catch (PDOException) {
    }
    hook_emit('user.login', ['user_id' => $userId]);
}

function logout_user(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

/* =========================================================
   Registration
   ========================================================= */

/** Has this address created too many accounts in the last hour? Otherwise counts one more. */
function register_throttled(): bool
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM login_attempts WHERE email = '(register)' AND ip = ? AND attempted_at > NOW() - INTERVAL 1 HOUR");
    $stmt->execute([client_ip()]);
    if ($stmt->fetchColumn() >= REGISTER_MAX_PER_IP) {
        return true;
    }
    db()->prepare("INSERT INTO login_attempts (email, ip, success) VALUES ('(register)', ?, 1)")->execute([client_ip()]);
    return false;
}

/** Validates the sign-up form. Returns [field => translation key] for each problem. */
function registration_errors(string $name, string $email, string $password, string $confirm): array
{
    $errors = [];
    if (mb_strlen(trim($name)) < 2 || mb_strlen($name) > 120) {
        $errors['name'] = 'auth.err_name';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $errors['email'] = 'auth.err_email';
    } else {
        $stmt = db()->prepare('SELECT 1 FROM users WHERE email = ?');
        $stmt->execute([strtolower($email)]);
        if ($stmt->fetchColumn()) {
            $errors['email'] = 'auth.err_email_taken';
        }
    }
    if ($problem = password_problem($password, $email)) {
        $errors['password'] = 'auth.err_password_' . $problem;
    } elseif (!hash_equals($password, $confirm)) {
        $errors['password_confirm'] = 'auth.err_password_match';
    }
    return $errors;
}

function create_user(string $name, string $email, string $password, string $role = 'student'): int
{
    db()->prepare('INSERT INTO users (name, email, role, password_hash) VALUES (?, ?, ?, ?)')
        ->execute([trim($name), strtolower(trim($email)), $role, password_hash($password, PASSWORD_DEFAULT)]);
    $id = (int) db()->lastInsertId();
    hook_emit('user.registered', ['user_id' => $id, 'role' => $role]);
    return $id;
}

/* =========================================================
   Password reset
   ========================================================= */

/** Creates a reset link and sends it. Does nothing (silently) for unknown or disabled e-mails. */
function send_password_reset(string $email): void
{
    $stmt = db()->prepare("SELECT id, name, email FROM users WHERE email = ? AND status = 'active'");
    $stmt->execute([strtolower(trim($email))]);
    $user = $stmt->fetch();
    if (!$user) {
        return;
    }
    $token   = bin2hex(random_bytes(32));
    $minutes = (int) config('app')['reset_minutes'];
    db()->prepare('DELETE FROM password_resets WHERE user_id = ? AND used_at IS NULL')->execute([$user['id']]);
    db()->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL ? MINUTE)')
        ->execute([$user['id'], hash('sha256', $token), $minutes]);

    $link = absolute_url('auth/reset.php') . '?token=' . $token;   // SP_PUBLIC_URL: the Host header can be forged

    send_mail($user['email'], t('mail.reset_subject', ['app' => config('app')['name']]), t('mail.reset_body', [
        'name' => $user['name'], 'link' => $link, 'minutes' => $minutes,
    ]));
}

/**
 * Welcome e-mail for an account created by someone else (CSV import): a link to choose a password,
 * valid for 'welcome_days' (config/app.php, default 7). Uses the password reset table.
 */
function send_welcome(int $userId, string $by): void
{
    $stmt = db()->prepare("SELECT id, name, email, lang FROM users WHERE id = ? AND status = 'active'");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user) {
        return;
    }
    $days  = (int) (config('app')['welcome_days'] ?? 7);
    $token = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL ? DAY)')
        ->execute([$user['id'], hash('sha256', $token), $days]);
    $lang = isset(config('app')['languages'][$user['lang'] ?? '']) ? $user['lang'] : config('app')['default_lang'];
    $app  = config('app')['name'];
    mail_later($user['email'], t_lang($lang, 'mail.welcome_subject', ['app' => $app]), t_lang($lang, 'mail.welcome_body', [
        'name' => $user['name'], 'by' => $by, 'app' => $app, 'email' => $user['email'], 'days' => $days,
        'link' => absolute_url('auth/reset.php') . '?token=' . $token,
    ]));
}

/** The user id for a valid, unused, unexpired token, or null. */
function reset_token_user(string $token): ?int
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $stmt = db()->prepare('SELECT user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()');
    $stmt->execute([hash('sha256', $token)]);
    $id = $stmt->fetchColumn();
    return $id ? (int) $id : null;
}

function reset_password(string $token, string $password): bool
{
    $userId = reset_token_user($token);
    if (!$userId) {
        return false;
    }
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
    $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$userId]);
    $pdo->commit();
    return true;
}
