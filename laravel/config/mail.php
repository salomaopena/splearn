<?php

/* docs/MAIL.md. log: storage/logs/mail.log | mail: the server's own sendmail | smtp */

$from = env('SP_MAIL_FROM') ?: 'no-reply@splearn.local';
$encryption = env('SP_SMTP_ENCRYPTION') ?: 'tls';

return [
    'default' => env('MAIL_MAILER') ?: (['mail' => 'sendmail', 'smtp' => 'smtp'][env('SP_MAIL_DRIVER')] ?? 'log'),

    'mailers' => [
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => env('SP_SMTP_HOST') ?: '127.0.0.1',
            'port' => (int) (env('SP_SMTP_PORT') ?: 587),
            'username' => env('SP_SMTP_USER') ?: null,
            'password' => env('SP_SMTP_PASS') ?: null,
            'require_tls' => $encryption === 'tls',      // never send the password in clear text
            'timeout' => 15,
        ],
        'sendmail' => ['transport' => 'sendmail', 'path' => ini_get('sendmail_path') ?: '/usr/sbin/sendmail -t -i'],
        'log' => ['transport' => 'log', 'channel' => 'mail'],
        'array' => ['transport' => 'array'],
    ],

    'from' => ['address' => $from, 'name' => env('SP_MAIL_FROM_NAME') ?: 'SP.learn'],
];
