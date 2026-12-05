<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Scaffold untuk HADIRIN: backend Laravel (API token Sanctum) dan frontend
    | Next.js (origin berbeda). Otentikasi memakai Bearer token pada header
    | Authorization, bukan cookie, sehingga supports_credentials = false.
    |
    | Laravel 11+ mendaftarkan middleware HandleCors secara global; file ini
    | menjadi satu-satunya tempat konfigurasi CORS.
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => [
        'http://localhost:3000',
        'http://127.0.0.1:3000',
        'http://localhost:3001',
        'http://127.0.0.1:3001',
    ],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
