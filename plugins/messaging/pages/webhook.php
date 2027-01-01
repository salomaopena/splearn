<?php
/**
 * Telegram webhook: plugin.php?id=messaging&page=webhook
 * Telegram calls it with each message sent to the bot. No session: the secret header proves it is Telegram
 * (set by Admin → Phone alerts → "Use webhook", see tg_webhook_secret()).
 * @var array $plugin
 */
header('Content-Type: application/json');
header('X-Robots-Tag: noindex');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('{"ok":false}');
}
if (!messaging_ready('telegram') || !hash_equals(tg_webhook_secret(), (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''))) {
    http_response_code(403);
    exit('{"ok":false}');
}
$raw    = (string) file_get_contents('php://input', false, null, 0, 65536);
$update = json_decode($raw, true);
if (is_array($update)) {
    try {
        tg_handle_update($update);
    } catch (Throwable $e) {
        messaging_error('webhook: ' . $e->getMessage());     // answer 200 anyway, or Telegram retries for hours
    }
}
echo '{"ok":true}';
