<?php

use App\Models\User;

return [
    'defaults' => ['guard' => 'web', 'passwords' => 'users'],

    'guards' => [
        'web' => ['driver' => 'session', 'provider' => 'users'],
    ],

    'providers' => [
        'users' => ['driver' => 'eloquent', 'model' => User::class],
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => 'password_reset_tokens',
            'expire' => 60,                              // minutes a reset link works
            'throttle' => 60,                            // seconds between two links for the same account
        ],
        'invitations' => [                               // accounts created by somebody else (App\Support\Invitations)
            'provider' => 'users',
            'table' => 'invitation_tokens',
            'expire' => 7 * 24 * 60,
            'throttle' => 0,
        ],
    ],

    'password_timeout' => 10800,
];
