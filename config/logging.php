<?php

use Monolog\Handler\NullHandler;

return [
    'default' => env('LOG_CHANNEL') ?: 'daily',
    'deprecations' => ['channel' => 'null', 'trace' => false],

    'channels' => [
        'daily' => ['driver' => 'daily', 'path' => storage_path('logs/splearn.log'), 'level' => 'warning', 'days' => 30],
        'mail' => ['driver' => 'single', 'path' => storage_path('logs/mail.log'), 'level' => 'debug'],
        'null' => ['driver' => 'monolog', 'handler' => NullHandler::class],
        'emergency' => ['path' => storage_path('logs/splearn.log')],
    ],
];
