<?php
/**
 * Sends plain-text e-mail (UTF-8). config/app.php 'mail' chooses the driver:
 *   'log'  → appends to storage/mail.log (development; nothing leaves the machine)
 *   'mail' → PHP mail() (needs a mail server on the machine)
 *   'smtp' → a built-in SMTP client (STARTTLS or SSL, AUTH LOGIN/PLAIN), no library needed
 *
 * The SMTP password never goes in config/app.php: put it in config/mail.local.php (ignored by git),
 * or in the environment variable SP_SMTP_PASS. See docs/MAIL.md.
 *
 * send_mail() sends now and returns true/false. mail_later() queues a message and sends it after the
 * page has been delivered, so a slow mail server never slows a click (notifications use it).
 */

/** Mail settings: config/app.php 'mail', overridden by config/mail.local.php and SP_SMTP_* variables. */
function mail_config(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $cfg = config('app')['mail'] + ['driver' => 'log', 'from' => 'no-reply@localhost', 'from_name' => config('app')['name'], 'smtp' => []];
    $local = APP_ROOT . '/config/mail.local.php';
    if (is_file($local)) {
        $over = require $local;
        if (is_array($over)) {
            $cfg = array_replace_recursive($cfg, $over);
        }
    }
    $cfg['smtp'] += ['host' => '', 'port' => 587, 'encryption' => 'tls', 'user' => '', 'pass' => '', 'timeout' => 15];
    foreach (['host' => 'SP_SMTP_HOST', 'port' => 'SP_SMTP_PORT', 'user' => 'SP_SMTP_USER', 'pass' => 'SP_SMTP_PASS', 'encryption' => 'SP_SMTP_ENCRYPTION'] as $k => $env) {
        if (($v = getenv($env)) !== false && $v !== '') {
            $cfg['smtp'][$k] = $v;
        }
    }
    return $cfg;
}

/** Last error of the SMTP driver (shown on Admin → E-mail when a test fails). */
function mail_last_error(?string $set = null): ?string
{
    static $error = null;
    if (func_num_args()) {
        $error = $set;
    }
    return $error;
}

function send_mail(string $to, string $subject, string $body): bool
{
    $cfg   = mail_config();
    $clean = fn(string $v) => trim(str_replace(["\r", "\n"], '', $v));     // no header injection
    $to    = $clean($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        mail_last_error('invalid recipient');
        return false;
    }
    $subject = $clean($subject);
    mail_last_error(null);

    if ($cfg['driver'] === 'log') {
        $entry = sprintf("==== %s\nTo: %s\nSubject: %s\n\n%s\n\n", date('c'), $to, $subject, $body);
        return file_put_contents(APP_ROOT . '/storage/mail.log', $entry, FILE_APPEND | LOCK_EX) !== false;
    }

    $from     = $clean($cfg['from']);
    $fromName = $clean((string) $cfg['from_name']);
    $headers  = [
        'From: ' . ($fromName !== '' ? mail_encode_header($fromName) . " <$from>" : $from),
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        'Auto-Submitted: auto-generated',
    ];
    $encodedBody = chunk_split(base64_encode(str_replace(["\r\n", "\r"], "\n", $body)));

    if ($cfg['driver'] === 'smtp') {
        $message = implode("\r\n", array_merge($headers, [
            'To: ' . $to,
            'Subject: ' . mail_encode_header($subject),
            'Date: ' . date(DATE_RFC2822),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (explode('@', $from)[1] ?? 'localhost') . '>',
        ])) . "\r\n\r\n" . $encodedBody;
        return smtp_send($cfg['smtp'], $from, $to, $message);
    }
    return mail($to, mail_encode_header($subject), $encodedBody, implode("\r\n", $headers));
}

/** RFC 2047 header word (only when needed). */
function mail_encode_header(string $text): string
{
    return preg_match('/[^\x20-\x7E]/', $text) ? '=?UTF-8?B?' . base64_encode($text) . '?=' : $text;
}

/* =========================================================
   SMTP client (RFC 5321): enough for Gmail, Outlook, Zoho, cPanel hosts, Mailpit...
   ========================================================= */

function smtp_send(array $s, string $from, string $to, string $message): bool
{
    $host    = (string) $s['host'];
    $port    = (int) $s['port'];
    $enc     = strtolower((string) $s['encryption']);                    // tls (STARTTLS), ssl, none
    $timeout = (int) $s['timeout'];
    if ($host === '') {
        mail_last_error('SMTP host not set');
        return false;
    }
    $ctx  = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
    $conn = @stream_socket_client(($enc === 'ssl' ? 'ssl://' : 'tcp://') . "$host:$port", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
    if (!$conn) {
        mail_last_error("connect $host:$port: $errstr");
        return false;
    }
    stream_set_timeout($conn, $timeout);

    $read = function () use ($conn): array {                             // [code, full text]
        $text = '';
        while (($line = fgets($conn, 1024)) !== false) {
            $text .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return [(int) substr($text, 0, 3), trim($text)];
    };
    $cmd = function (string $line, array $ok) use ($conn, $read): ?string {
        fwrite($conn, $line . "\r\n");
        [$code, $text] = $read();
        if (!in_array($code, $ok, true)) {
            $shown = str_starts_with($line, 'AUTH') || preg_match('/^[A-Za-z0-9+\/=]+$/', $line) ? '(auth)' : $line;
            mail_last_error("$shown → $text");
            return null;
        }
        return $text;
    };

    $helo = preg_replace('/[^A-Za-z0-9.-]/', '', $_SERVER['SERVER_NAME'] ?? '') ?: 'localhost';
    try {
        [$code, $text] = $read();
        if ($code !== 220) {
            mail_last_error("greeting → $text");
            return false;
        }
        $ehlo = $cmd("EHLO $helo", [250]);
        if ($ehlo === null) return false;
        if ($enc === 'tls') {
            if ($cmd('STARTTLS', [220]) === null) return false;
            if (!stream_socket_enable_crypto($conn, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                mail_last_error('STARTTLS handshake failed');
                return false;
            }
            $ehlo = $cmd("EHLO $helo", [250]);
            if ($ehlo === null) return false;
        }
        if ((string) $s['user'] !== '') {
            if (preg_match('/AUTH[ =][^\n]*PLAIN/i', $ehlo)) {
                if ($cmd('AUTH PLAIN ' . base64_encode("\0{$s['user']}\0{$s['pass']}"), [235]) === null) return false;
            } else {
                if ($cmd('AUTH LOGIN', [334]) === null) return false;
                if ($cmd(base64_encode((string) $s['user']), [334]) === null) return false;
                if ($cmd(base64_encode((string) $s['pass']), [235]) === null) return false;
            }
        }
        if ($cmd("MAIL FROM:<$from>", [250]) === null) return false;
        if ($cmd("RCPT TO:<$to>", [250, 251]) === null) return false;
        if ($cmd('DATA', [354]) === null) return false;
        $data = preg_replace('/^\./m', '..', $message);                   // dot-stuffing
        if ($cmd($data . "\r\n.", [250]) === null) return false;
        $cmd('QUIT', [221]);
        return true;
    } finally {
        fclose($conn);
    }
}

/* =========================================================
   Sending after the response
   ========================================================= */

/** Queues a message; it is sent when the page has finished (errors go to the PHP error log). */
function mail_later(string $to, string $subject, string $body): void
{
    static $registered = false;
    $GLOBALS['__mail_queue'][] = [$to, $subject, $body];
    if (!$registered) {
        $registered = true;
        register_shutdown_function(function () {
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            foreach ($GLOBALS['__mail_queue'] ?? [] as [$to, $subject, $body]) {
                if (!send_mail($to, $subject, $body)) {
                    error_log('[mail] not sent to ' . $to . ': ' . (mail_last_error() ?? 'unknown error'));
                }
            }
            $GLOBALS['__mail_queue'] = [];
        });
    }
}
