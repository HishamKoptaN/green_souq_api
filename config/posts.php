<?php

return [
    'driver' => env('POSTS_DRIVER', 'laravel'),

    'supabase' => [
        'url' => rtrim((string) env('SUPABASE_URL', ''), '/'),
        'secret_key' => env('SUPABASE_SECRET_KEY'),
        'timeout' => (int) env('SUPABASE_TIMEOUT', 10),
    ],
];
