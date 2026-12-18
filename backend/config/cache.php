<?php

return [
    'default' => env('CACHE_STORE', 'redis'),

    'stores' => [
        'redis' => [
            'driver' => 'redis',
            'connection' => env('REDIS_CACHE_CONNECTION', 'cache'),
            'lock_connection' => env('REDIS_CACHE_LOCK_CONNECTION', 'default'),
        ],
        'array' => ['driver' => 'array'],
        'file' => ['driver' => 'file'],
        'database' => ['driver' => 'database'],
    ],

    'prefix' => env('CACHE_PREFIX', 'relais_cache_'),
];
