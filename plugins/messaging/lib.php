<?php
/**
 * Phone alerts: Telegram bot and WhatsApp Cloud API.
 *
 * Settings: config/messaging.local.php (not in git), or the SP_TELEGRAM_TOKEN / SP_WHATSAPP_TOKEN /
 * SP_WHATSAPP_PHONE_ID environment variables. Tokens are never shown in the interface.
 *
 *   return [
 *       'telegram' => ['token' => '123456:ABC…'],
 *       'whatsapp' => ['token' => 'EAAG…', 'phone_id' => '1234567890', 'template' => 'sp_notification'],
 *   ];
 *
 * 'api' changes the address of each service (a test server, a proxy). See plugins/messaging/README.md.
 */

const MESSAGING_CHANNELS = ['telegram', 'whatsapp'];

function messaging_config(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $cfg = [
        'telegram' => ['token' => '', 'api' => 'https://api.telegram.org', 'bot' => ''],
        'whatsapp' => ['token' => '', 'phone_id' => '', 'api' => 'https://graph.facebook.com/v21.0',
                       'template' => 'sp_notification', 'languages' => ['pt' => 'pt_PT', 'en' => 'en']],
        'timeout'  => 8,
    ];
    $local = APP_ROOT . '/config/messaging.local.php';
    if (is_file($local) && is_array($over = require $local)) {
        $cfg = array_replace_recursive($cfg, $over);
    }
    foreach ([['telegram', 'token', 'SP_TELEGRAM_TOKEN'], ['whatsapp', 'token', 'SP_WHATSAPP_TOKEN'], ['whatsapp', 'phone_id', 'SP_WHATSAPP_PHONE_ID']] as [$c, $k, $env]) {
        if (($v = getenv($env)) !== false && $v !== '') {
            $cfg[$c][$k] = $v;
        }
    }
    return $cfg;
}

/** Channels with their settings filled in. */
function messaging_ready(string $channel): bool
{
    $c = messaging_config()[$channel] ?? [];
    return match ($channel) {
        'telegram' => (string) $c['token'] !== '',
        'whatsapp' => (string) $c['token'] !== '' && (string) $c['phone_id'] !== '',
        default    => false,
    };
}

/** Last error, for the admin page (no tokens in it). */
function messaging_error(?string $message = null): ?string
{
    if ($message === null) {
        return setting_get('messaging.last_error');
    }
    foreach (MESSAGING_CHANNELS as $c) {
        if (($t = (string) (messaging_config()[$c]['token'] ?? '')) !== '') {
            $message = str_replace($t, '***', $message);
        }
    }
    $message = date('Y-m-d H:i') . ' · ' . mb_strimwidth($message, 0, 300, '…');
    error_log('[messaging] ' . $message);
    try {
        setting_set('messaging.last_error', $message);
    } catch (Throwable) {
    }
    return $message;
}

/**
 * JSON request. Returns [HTTP status (0 = no answer), decoded body].
 * @param array<string,string> $headers
 */
function messaging_http(string $method, string $url, ?array $json = null, array $headers = []): array
{
    $timeout = (int) messaging_config()['timeout'];
    $headers[] = 'Accept: application/json';
    if ($json !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    if ($json !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    $body   = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($body === false) {
        messaging_error('HTTP: ' . curl_error($ch));
        return [0, []];
    }
    $data = json_decode((string) $body, true);
    return [$status, is_array($data) ? $data : []];
}

/* ---------- Telegram ---------- */

/** Bot API method. Returns the "result" or null (and records the error). */
function tg_call(string $method, array $params = []): mixed
{
    $c = messaging_config()['telegram'];
    [$status, $data] = messaging_http('POST', rtrim($c['api'], '/') . '/bot' . $c['token'] . '/' . $method, $params);
    if ($status === 200 && ($data['ok'] ?? false)) {
        return $data['result'] ?? true;
    }
    if ($status !== 0) {
        messaging_error("Telegram $method: $status " . ($data['description'] ?? ''));
    }
    $GLOBALS['__tg_status'] = $status;
    return null;
}

/** Bot user name (without @), from the settings or asked once to Telegram. */
function tg_bot_name(): string
{
    $name = (string) messaging_config()['telegram']['bot'];
    if ($name === '' && messaging_ready('telegram')) {
        $name = (string) setting_get('messaging.tg_bot', '');
        if ($name === '' && ($me = tg_call('getMe'))) {
            $name = (string) ($me['username'] ?? '');
            $name !== '' && setting_set('messaging.tg_bot', $name);
        }
    }
    return ltrim($name, '@');
}

/** Secret that Telegram sends back in each webhook call (X-Telegram-Bot-Api-Secret-Token). */
function tg_webhook_secret(): string
{
    return substr(hash_hmac('sha256', 'telegram-webhook', secret_key('messaging')), 0, 48);
}

function tg_webhook_url(): string
{
    return absolute_url('plugin.php?id=messaging&page=webhook');
}

function tg_send(string $chatId, string $text): bool
{
    $ok = tg_call('sendMessage', ['chat_id' => $chatId, 'text' => mb_substr($text, 0, 4000), 'link_preview_options' => ['is_disabled' => true]]) !== null;
    // 403: the person blocked the bot; 400 "chat not found": the chat is gone. Stop writing to it.
    if (!$ok && in_array($GLOBALS['__tg_status'] ?? 0, [400, 403], true)) {
        db()->prepare("DELETE FROM messaging_links WHERE channel = 'telegram' AND address = ?")->execute([$chatId]);
    }
    return $ok;
}

/** Handles one Telegram update: "/start CODE" links the chat, "/stop" unlinks it. */
function tg_handle_update(array $update): void
{
    $msg  = $update['message'] ?? null;
    $chat = $msg['chat'] ?? null;
    if (!is_array($msg) || !is_array($chat) || ($chat['type'] ?? '') !== 'private' || !isset($chat['id'])) {
        return;                                   // groups and channels are ignored
    }
    $chatId = (string) (int) $chat['id'];
    $text   = trim((string) ($msg['text'] ?? ''));
    $lang   = str_starts_with((string) ($msg['from']['language_code'] ?? ''), 'pt') ? 'pt' : 'en';
    $app    = config('app')['name'];

    if (preg_match('#^/start(?:@\w+)?\s+([A-Za-z0-9_-]{16,64})$#', $text, $m)) {
        $uid = messaging_code_use($m[1], 'telegram');
        if ($uid) {
            db()->prepare("DELETE FROM messaging_links WHERE channel = 'telegram' AND address = ? AND user_id <> ?")->execute([$chatId, $uid]);
            messaging_link($uid, 'telegram', $chatId);
            $lang = messaging_user_lang($uid);
            tg_send($chatId, t_lang($lang, 'messaging.tg_linked', ['app' => $app]));
        } else {
            tg_send($chatId, t_lang($lang, 'messaging.tg_bad_code', ['app' => $app]));
        }
        return;
    }
    if (preg_match('#^/stop(?:@\w+)?$#', $text)) {
        db()->prepare("DELETE FROM messaging_links WHERE channel = 'telegram' AND address = ?")->execute([$chatId]);
        tg_send($chatId, t_lang($lang, 'messaging.tg_unlinked', ['app' => $app]));
        return;
    }
    tg_send($chatId, t_lang($lang, 'messaging.tg_help', ['app' => $app]));
}

/**
 * Reads waiting messages (when the site has no webhook, e.g. on a computer without a public address).
 * Returns the number of updates handled, or null if Telegram did not answer.
 */
function tg_poll(): ?int
{
    $offset = (int) setting_get('messaging.tg_offset', '0');
    $updates = tg_call('getUpdates', ['offset' => $offset, 'timeout' => 0, 'allowed_updates' => ['message']]);
    if (!is_array($updates)) {
        return null;
    }
    foreach ($updates as $u) {
        $offset = max($offset, (int) ($u['update_id'] ?? 0) + 1);
        is_array($u) && tg_handle_update($u);
    }
    setting_set('messaging.tg_offset', (string) $offset);
    return count($updates);
}

/* ---------- WhatsApp ---------- */

/** Business-initiated messages must use an approved template; its body has one parameter, {{1}}. */
function wa_send(string $phone, string $text, string $lang): bool
{
    $c = messaging_config()['whatsapp'];
    $text = trim(preg_replace('/\s+/u', ' ', $text));     // no new lines or tabs inside a template parameter
    [$status, $data] = messaging_http('POST', rtrim($c['api'], '/') . '/' . rawurlencode((string) $c['phone_id']) . '/messages', [
        'messaging_product' => 'whatsapp',
        'to'                => $phone,
        'type'              => 'template',
        'template'          => [
            'name'       => $c['template'],
            'language'   => ['code' => $c['languages'][$lang] ?? $lang],
            'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => mb_substr($text, 0, 1000)]]]],
        ],
    ], ['Authorization: Bearer ' . $c['token']]);
    if ($status >= 200 && $status < 300) {
        return true;
    }
    if ($status !== 0) {
        messaging_error("WhatsApp: $status " . ($data['error']['message'] ?? ''));
    }
    return false;
}

/** "+244 923 000 000" → "244923000000" (E.164 without +), or null. */
function wa_phone(string $raw): ?string
{
    $digits = preg_replace('/\D+/', '', preg_replace('/^00/', '', trim($raw)));
    return preg_match('/^[1-9]\d{7,14}$/', (string) $digits) ? $digits : null;
}

/** "244923000000" → "+244 •••• 000". */
function wa_mask(string $phone): string
{
    return '+' . substr($phone, 0, 3) . ' •••• ' . substr($phone, -3);
}

/* ---------- Links and codes ---------- */

/** @return array<string,string> channel → address */
function messaging_links(int $userId): array
{
    $stmt = db()->prepare('SELECT channel, address FROM messaging_links WHERE user_id = ?');
    $stmt->execute([$userId]);
    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

function messaging_link(int $userId, string $channel, string $address): void
{
    db()->prepare('INSERT INTO messaging_links (user_id, channel, address) VALUES (?, ?, ?)
                   ON DUPLICATE KEY UPDATE address = VALUES(address), created_at = CURRENT_TIMESTAMP')
        ->execute([$userId, $channel, $address]);
    db()->prepare('DELETE FROM messaging_codes WHERE user_id = ? AND channel = ?')->execute([$userId, $channel]);
}

function messaging_unlink(int $userId, string $channel): void
{
    db()->prepare('DELETE FROM messaging_links WHERE user_id = ? AND channel = ?')->execute([$userId, $channel]);
}

/** New code for a user (replaces the previous one). Telegram: long and random; WhatsApp: 6 digits typed by hand. */
function messaging_code_new(int $userId, string $channel, ?string $address = null): string
{
    $code = $channel === 'whatsapp'
        ? str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT)
        : rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
    db()->prepare('DELETE FROM messaging_codes WHERE (user_id = ? AND channel = ?) OR expires_at < NOW()')->execute([$userId, $channel]);
    // Database clock everywhere (NOW()), since PHP may use another time zone.
    db()->prepare('INSERT INTO messaging_codes (code_hash, user_id, channel, address, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL ' . ($channel === 'whatsapp' ? 600 : 1800) . ' SECOND)')
        ->execute([messaging_code_hash($code, $channel === 'whatsapp' ? $userId : 0), $userId, $channel, $address]);
    return $code;
}

/** A 6-digit code is only unique per user, so its hash includes the user id. */
function messaging_code_hash(string $code, int $userId = 0): string
{
    return hash_hmac('sha256', $userId . ':' . $code, secret_key('messaging'));
}

/** Telegram: the code alone finds the user (single use). Returns the user id or null. */
function messaging_code_use(string $code, string $channel): ?int
{
    $stmt = db()->prepare('SELECT user_id FROM messaging_codes WHERE code_hash = ? AND channel = ? AND expires_at >= NOW()');
    $stmt->execute([messaging_code_hash($code), $channel]);
    $uid = $stmt->fetchColumn();
    db()->prepare('DELETE FROM messaging_codes WHERE code_hash = ?')->execute([messaging_code_hash($code)]);
    return $uid ? (int) $uid : null;
}

/**
 * WhatsApp: the user types the code they got. 5 tries per code.
 * Returns the phone number on success, or an error key.
 */
function messaging_wa_verify(int $userId, string $code): array
{
    $stmt = db()->prepare("SELECT code_hash, address, attempts FROM messaging_codes WHERE user_id = ? AND channel = 'whatsapp' AND expires_at >= NOW()");
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$row || (int) $row['attempts'] >= 5) {
        return [null, 'messaging.err_code_expired'];
    }
    if (!hash_equals($row['code_hash'], messaging_code_hash(preg_replace('/\D/', '', $code), $userId))) {
        db()->prepare('UPDATE messaging_codes SET attempts = attempts + 1 WHERE code_hash = ?')->execute([$row['code_hash']]);
        return [null, 'messaging.err_code'];
    }
    messaging_link($userId, 'whatsapp', (string) $row['address']);
    return [(string) $row['address'], null];
}

function messaging_user_lang(int $userId): string
{
    $stmt = db()->prepare('SELECT lang FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $lang = (string) $stmt->fetchColumn();
    return isset(config('app')['languages'][$lang]) ? $lang : config('app')['default_lang'];
}

/* ---------- Sending ---------- */

/** Text of an alert: "SP.learn · <text>\n<link>". */
function messaging_text(string $text, ?string $link): string
{
    return config('app')['name'] . ' · ' . $text . ($link ? "\n" . $link : '');
}

/** Sends to every channel the user linked. Returns how many messages went out. */
function messaging_send(int $userId, string $text, string $lang, ?string $link = null): int
{
    $sent = 0;
    foreach (messaging_links($userId) as $channel => $address) {
        if (!messaging_ready($channel)) {
            continue;
        }
        $ok = $channel === 'telegram' ? tg_send($address, messaging_text($text, $link)) : wa_send($address, messaging_text($text, $link), $lang);
        $sent += (int) $ok;
    }
    return $sent;
}

/** Queues an alert; it leaves after the page is sent, like e-mails (includes/mailer.php). */
function messaging_later(int $userId, string $text, string $lang, ?string $link): void
{
    static $registered = false;
    $GLOBALS['__messaging_queue'][] = [$userId, $text, $lang, $link];
    if ($registered) {
        return;
    }
    $registered = true;
    register_shutdown_function(function () {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        foreach ($GLOBALS['__messaging_queue'] ?? [] as [$uid, $text, $lang, $link]) {
            try {
                messaging_send($uid, $text, $lang, $link);
            } catch (Throwable $e) {
                messaging_error($e->getMessage());
            }
        }
        $GLOBALS['__messaging_queue'] = [];
    });
}
