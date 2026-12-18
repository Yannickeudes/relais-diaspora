<?php

return [
    'psp' => [
        'url' => env('PSP_BASE_URL', 'http://simulator:8080'),
        'webhook_secret' => env('PSP_WEBHOOK_SECRET', 'change-me-webhook-secret'),
    ],
    'livekit' => [
        'url' => env('LIVEKIT_URL', 'http://livekit:7880'),
        'api_key' => env('LIVEKIT_API_KEY', 'devkey'),
        'api_secret' => env('LIVEKIT_API_SECRET', ''),
        'token_ttl' => (int) env('LIVEKIT_TTL', 600),
    ],
];
