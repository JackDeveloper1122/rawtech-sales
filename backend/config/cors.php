<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    // Dashboard origins, comma-separated, e.g. "https://rt-sales.websitedemolink.xyz,http://localhost:5173"
    'allowed_origins' => array_filter(array_map('trim', explode(',', env('CORS_ORIGINS', env('FRONTEND_URL', 'http://localhost:5173'))))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['Content-Disposition'],
    'max_age' => 3600,
    'supports_credentials' => false, // Bearer tokens, no cookies
];
