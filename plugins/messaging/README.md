# Phone alerts (`messaging`)

Sends every platform notification (the bell) to the Telegram or WhatsApp that each person links. It listens to the core event `notification.created`, so plugin notifications go out too. Messages leave after the page is sent, like e-mails.

## Turning it on

1. Admin → Plugins → enable **Phone alerts**. This creates `messaging_links` and `messaging_codes`.
2. Create `config/messaging.local.php`. It is ignored by git. Fill in only the channels you use:

   ```php
   <?php
   return [
       'telegram' => ['token' => '123456789:AA…'],
       'whatsapp' => ['token' => 'EAAG…', 'phone_id' => '1234567890', 'template' => 'sp_notification'],
   ];
   ```

   You can use the environment variables `SP_TELEGRAM_TOKEN`, `SP_WHATSAPP_TOKEN` and `SP_WHATSAPP_PHONE_ID` instead. Tokens are never shown in the interface, and they are removed from logged errors.
3. Open Admin → Phone alerts (admin) to check the status.

### Telegram

- Create a bot with @BotFather and copy its token.
- Each person presses **Open Telegram**, then **Start** in the chat with the bot. The bot gets `/start <code>`. The code is single use, lasts 30 minutes, and only its HMAC is stored.
- **Without a webhook** (a computer with no public address), the site reads waiting messages when the person presses **I pressed Start**. The admin can also press **Read messages now**. Both call `getUpdates`.
- **With a webhook** (a public `https` site with `public_url` set in `config/app.php`), press **Use webhook**. Telegram then calls `plugin.php?id=messaging&page=webhook` with the header `X-Telegram-Bot-Api-Secret-Token`, which the site checks.
- Sending `/stop` to the bot unlinks the chat. If someone blocks the bot (403) or the chat no longer exists, the link is removed.

### WhatsApp (Cloud API)

- You need a WhatsApp Business account, a phone number ID and a permanent token.
- Messages the platform starts must use an approved template. Create one named `sp_notification` in the **Utility** category, with the body `{{1}}`, in Portuguese (`pt_PT`) and English (`en`). To use other names or languages, set `'template'` and `'languages' => ['pt' => 'pt_PT', 'en' => 'en']`.
- The person types their number. A 6-digit code is sent through the same template and is valid for 10 minutes. It allows 5 tries, and only one code can be requested per minute.

## Other settings

| Key | Default | Use |
|---|---|---|
| `telegram.api` | `https://api.telegram.org` | Proxy or test server |
| `telegram.bot` | asked with `getMe` | Bot user name, without `@` |
| `whatsapp.api` | `https://graph.facebook.com/v21.0` | Graph API version, or a test server |
| `timeout` | `8` | Seconds per request |

## Testing without real accounts

Point `api` at a local server that answers like the real services:

- `/bot<token>/getMe`, `sendMessage`, `getUpdates`, `setWebhook`, `deleteWebhook` → `{"ok":true,"result":…}`
- `/<phone_id>/messages` → `200`

For example:

```php
'telegram' => ['token' => 'TEST:abc', 'api' => 'http://127.0.0.1:8977'],
'whatsapp' => ['token' => 'TEST', 'phone_id' => '999', 'api' => 'http://127.0.0.1:8977'],
```

`php tools/smoke.php <url> --plugins=messaging` checks the pages and the webhook guard. It does not need tokens.

## Data

- `messaging_links`: one row per user and channel. It holds the Telegram chat id or the WhatsApp number.
- `messaging_codes`: pending codes, stored as hashes.

Both tables are deleted along with the user (foreign key). Disabling the plugin keeps them.
