<?php
/**
 * Phone alerts. Only listeners here: no output.
 * Every notification (core or plugin) also goes to the Telegram / WhatsApp the user linked, after the page is sent.
 * @var array $plugin this plugin's manifest
 */
require_once __DIR__ . '/lib.php';

hook_on('notification.created', function (array $ctx): void {
    if (!messaging_ready('telegram') && !messaging_ready('whatsapp')) {
        return;
    }
    messaging_later((int) $ctx['user_id'], (string) $ctx['text'], (string) $ctx['lang'], $ctx['link'] ?? null);
});
