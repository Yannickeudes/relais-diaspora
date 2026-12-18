<?php

return [
    /*
    | Clés VAPID (RFC 8292) pour le Web Push (F15).
    | Générer une paire avec :
    |   php -r "require 'vendor/autoload.php'; echo Minishlink\WebPush\VAPID::createVapidKeys();"
    | ou via npx web-push generate-vapid-keys.
    */
    'vapid' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        // Contact du responsable (mailto: ou https://) exigé par les push services.
        'subject' => env('VAPID_SUBJECT', 'mailto:contact@relais-diaspora.local'),
    ],

    // TTL des notifications (secondes) — les push services abandonnent au-delà.
    'ttl' => (int) env('PUSH_TTL', 86400),
];
