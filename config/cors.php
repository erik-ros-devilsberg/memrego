<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | The dashboard SPA lives on a sibling subdomain of the API and authenticates
    | via Sanctum SPA cookies, so credentialed cross-origin requests must be
    | allowed. `supports_credentials` must be true and the allowed origins must
    | be explicit (a wildcard is not permitted alongside credentials).
    |
    | Allowed origins are read from CORS_ALLOWED_ORIGINS (comma-separated) so
    | each environment can name its own dashboard URL.
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_filter(
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))
    ),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
