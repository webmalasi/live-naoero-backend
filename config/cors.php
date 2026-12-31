<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    // Only our websites may call the API from a browser: the live site (.info)
    // and the AWS test site (.co.in). The app and server-to-server calls send
    // no Origin and are not affected. CORS_ALLOWED_ORIGINS (comma-separated)
    // replaces the list.
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS',
        'https://napacificbridge.info,https://www.napacificbridge.info,https://napacificbridge.co.in,https://www.napacificbridge.co.in'))))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['X-Request-Id', 'Retry-After', 'ETag', 'X-Content-Version'],

    'max_age' => 0,

    'supports_credentials' => false,

];
