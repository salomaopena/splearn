<?php

return [
    'driver' => env('SESSION_DRIVER') ?: 'file',         // files: the installer needs a session before there is a database
    'lifetime' => 120,
    'expire_on_close' => false,
    'encrypt' => false,
    'files' => storage_path('framework/sessions'),
    'lottery' => [2, 100],
    'cookie' => 'splearn_session',
    'path' => '/',
    'domain' => null,
    'secure' => null,                                    // null: only over https when the page is https
    'http_only' => true,
    'same_site' => 'lax',
    'partitioned' => false,
    'serialization' => 'json',
];
