<?php

// CORS for the MyWallet apps running in a browser (Flutter web, Next.js dev).
// Content-Disposition is exposed so the apps can read the receipt/statement file name.
return [
    'paths' => ['api/*', 'storage/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => ['*'],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['Content-Disposition'],
    'max_age' => 0,
    'supports_credentials' => false,
];
