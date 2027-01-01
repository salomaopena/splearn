<?php
/**
 * Notifications: a bell in the top bar (pages/notifications.php) and, unless the user turned it off, an e-mail.
 * They follow the core events (includes/hooks.php), so plugins can add their own with notify().
 *
 *   notify($userId, 'cert_issued', ['course' => 'programacao-web', 'code' => '...'], 'certificate.php?c=...');
 *
 * The text is "notif.<type>" in lang/*.json (a plugin uses its own key as the type, e.g. "discussion.notif_reply"), written in the reader's language when it is shown
 * (and in the recipient's language, users.lang, in the e-mail). A 'course' parameter holding a slug
 * becomes the course title. Links are paths inside the site.
 */
require_once __DIR__ . '/mailer.php';

/** Types sent by the core, and whether they also go by e-mail. */
const NOTIFY_TYPES = [
    'enroll_request'  => true,     // to teachers and admins: a student asked to join
    'enroll_added'    => true,     // to the student: enrolled (or request approved) by a teacher
    'enroll_removed'  => true,     // to the student: removed from a course by a teacher
    'cert_issued'     => true,     // to the student: certificate issued
    'cert_revoked'    => true,
    'cert_restored'   => true,
    'reminder'        => true,     // to the student: a teacher sent a reminder (Reports → At risk)
];

/** A translation in any language (the current one uses t()). */
function t_lang(string $lang, string $key, array $replace = []): string
{
    static $files = [];
    if ($lang === current_lang() || !isset(config('app')['languages'][$lang])) {
        return t($key, $replace);
    }
    if (!isset($files[$lang])) {
        $files[$lang] = lang_read(APP_ROOT . "/lang/$lang.json");
        foreach (plugins_active() as $m) {               // e-mails and messages from plugins, in the recipient's language
            $files[$lang] += plugin_lang_keys($m, $lang);
        }
    }
    $text = $files[$lang][$key] ?? t($key);
    foreach ($replace as $name => $value) {
        $text = str_replace(':' . $name, (string) $value, $text);
    }
    return $text;
}

/** A content value ({"pt": ..., "en": ...}) in a given language. */
function tr_lang(string|array $value, string $lang): string
{
    return is_string($value) ? $value : ($value[$lang] ?? $value[config('app')['fallback_lang']] ?? (string) reset($value));
}

/** Absolute address of a path inside the site (config 'public_url' first, for e-mails sent from the command line). */
function absolute_url(string $path): string
{
    if ($public = config('app')['public_url'] ?? null) {
        return rtrim($public, '/') . '/' . ltrim($path, '/');
    }
    $https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off';
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url($path);
}

/** Text of a notification in a language. */
function notification_text(string $type, array $params, ?string $lang = null): string
{
    $lang ??= current_lang();
    if (isset($params['course']) && is_string($params['course']) && ($c = course_find($params['course']))) {
        $params['course'] = tr_lang($c['title'], $lang);
    }
    // Core types use "notif.<type>"; a plugin type is its own translation key, e.g. "discussion.notif_reply".
    $key = str_contains($type, '.') ? $type : "notif.$type";
    return t_lang($lang, $key, array_map('strval', array_filter($params, 'is_scalar')));
}

/** Saves a notification and e-mails it (after the page is sent). */
function notify(int $userId, string $type, array $params = [], ?string $link = null, bool $email = true): void
{
    try {
        $db = db();
        if (!$db) {
            return;
        }
        $db->prepare('INSERT INTO notifications (user_id, type, params, link) VALUES (?, ?, ?, ?)')
           ->execute([$userId, $type, json_encode($params, JSON_UNESCAPED_UNICODE), $link]);
        $stmt = $db->prepare("SELECT name, email, lang, notify_email FROM users WHERE id = ? AND status = 'active'");
        $stmt->execute([$userId]);
        $u = $stmt->fetch();
        if (!$u) {
            return;
        }
        $lang = isset(config('app')['languages'][$u['lang'] ?? '']) ? $u['lang'] : config('app')['default_lang'];
        $app  = config('app')['name'];
        $text = notification_text($type, $params, $lang);
        // Other channels (Telegram, WhatsApp…) listen here; the text is already in the recipient's language.
        hook_emit('notification.created', ['user_id' => $userId, 'type' => $type, 'text' => $text, 'lang' => $lang,
                                           'link' => absolute_url($link ?? 'pages/notifications.php')]);
        if (!$email || !(NOTIFY_TYPES[$type] ?? true) || !(int) $u['notify_email']) {
            return;
        }
        mail_later($u['email'], t_lang($lang, 'mail.notif_subject', ['app' => $app, 'text' => mb_strimwidth($text, 0, 90, '…')]),
            t_lang($lang, 'mail.notif_body', [
                'name'    => $u['name'],
                'text'    => $text,
                'link'    => $link ? absolute_url($link) : absolute_url('pages/notifications.php'),
                'app'     => $app,
                'profile' => absolute_url('pages/profile.php'),
            ]));
    } catch (PDOException $e) {                       // table missing: run php database/install.php
        error_log('[notify] ' . $e->getMessage());
    }
}

/** Unread notifications of the signed-in user (for the bell). */
function notifications_unread_count(): int
{
    static $n = null;
    if ($n !== null) {
        return $n;
    }
    try {
        $stmt = db()?->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL');
        $stmt?->execute([current_user()['id'] ?? 0]);
        return $n = (int) ($stmt?->fetchColumn() ?: 0);
    } catch (PDOException) {
        return $n = 0;
    }
}

/** Latest notifications of the signed-in user. */
function notifications_list(int $limit = 50, int $before = 0): array
{
    try {
        $stmt = db()->prepare('SELECT * FROM notifications WHERE user_id = ?' . ($before ? ' AND id < ?' : '') . ' ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)));
        $stmt->execute($before ? [current_user()['id'], $before] : [current_user()['id']]);
        return array_map(fn($r) => $r + ['text' => notification_text($r['type'], json_decode($r['params'], true) ?: [])], $stmt->fetchAll());
    } catch (PDOException) {
        return [];
    }
}

function notifications_mark_read(?int $id = null): void
{
    $sql = 'UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL' . ($id ? ' AND id = ?' : '');
    db()->prepare($sql)->execute($id ? [current_user()['id'], $id] : [current_user()['id']]);
}

/** Name of a user (for notification texts). */
function notify_user_name(int $id): string
{
    $stmt = db()->prepare('SELECT name FROM users WHERE id = ?');
    $stmt->execute([$id]);
    return (string) ($stmt->fetchColumn() ?: '?');
}

/* =========================================================
   Core events → notifications
   ========================================================= */

hook_on('enrollment.requested', function (array $e) {
    $student = notify_user_name((int) $e['user_id']);
    $staff   = db()->query("SELECT id FROM users WHERE role IN ('teacher', 'admin') AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($staff as $id) {
        notify((int) $id, 'enroll_request', ['student' => $student, 'course' => $e['course']], 'pages/participants.php?course=' . rawurlencode($e['course']));
    }
});

hook_on('enrollment.created', function (array $e) {
    if ((int) ($e['by'] ?? $e['user_id']) !== (int) $e['user_id']) {
        notify((int) $e['user_id'], 'enroll_added', ['course' => $e['course']], 'pages/overview.php?course=' . rawurlencode($e['course']));
    }
});

hook_on('enrollment.removed', function (array $e) {
    if ((int) ($e['by'] ?? $e['user_id']) !== (int) $e['user_id']) {
        notify((int) $e['user_id'], 'enroll_removed', ['course' => $e['course']], 'pages/courses.php');
    }
});

hook_on('certificate.issued', function (array $e) {
    notify((int) $e['user_id'], 'cert_issued', ['course' => $e['course'], 'code' => certificate_code_format($e['code'])],
        'certificate.php?c=' . certificate_code_format($e['code']));
});

hook_on('certificate.revoked', fn(array $e) => notify((int) $e['user_id'], 'cert_revoked', ['course' => $e['course']], 'pages/certificates.php'));
hook_on('certificate.restored', fn(array $e) => notify((int) $e['user_id'], 'cert_restored', ['course' => $e['course']], 'pages/certificates.php'));
