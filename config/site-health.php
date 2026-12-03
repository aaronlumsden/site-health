<?php

return [
    /*
     * Bearer token the monitor sends. With no token set, /health returns 404.
     */
    'token' => env('HEALTH_TOKEN'),

    'path' => env('HEALTH_PATH', '/health'),

    /*
     * Results are cached this long so the endpoint can't be used to load the app.
     */
    'cache_seconds' => 20,

    /*
     * Check names to leave out, e.g. ['Queue', 'Reverb'], or HEALTH_EXCEPT=Queue,Schedule in .env.
     */
    'except' => array_values(array_filter(array_map('trim', explode(',', (string) env('HEALTH_EXCEPT', ''))))),

    'disk' => [
        'warn_above_percent' => 80,
        'fail_above_percent' => 90,
    ],

    /*
     * Minutes without a processed heartbeat job before the queue check fails.
     */
    'queue_max_minutes' => 5,
];
