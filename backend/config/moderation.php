<?php

return [
    // Seuils de décision du détecteur de contacts.
    'block_score' => env('CONTACT_BLOCK_SCORE', 0.75),
    'warn_score' => env('CONTACT_WARN_SCORE', 0.45),

    'alert_threshold' => (int) env('CONTACT_ALERT_THRESHOLD', 3),
    'alert_window_days' => (int) env('CONTACT_ALERT_WINDOW_DAYS', 7),
];
