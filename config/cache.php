<?php

return [
    'default' => env('CACHE_STORE') ?: 'database',      // sign-in limits are counted here

    'stores' => [
        'array' => ['driver' => 'array', 'serialize' => false],
        'database' => ['driver' => 'database', 'connection' => null, 'table' => 'cache', 'lock_connection' => null, 'lock_table' => null],
        'file' => ['driver' => 'file', 'path' => storage_path('framework/cache/data'), 'lock_path' => storage_path('framework/cache/data')],
    ],

    'prefix' => 'splearn-',
    'serializable_classes' => false,
];
