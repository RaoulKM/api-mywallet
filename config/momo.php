<?php

return [
    // sandbox | mtncameroon (production MTN Cameroun)
    'environment' => env('MOMO_TARGET_ENVIRONMENT', 'sandbox'),
    'base_url' => env('MOMO_BASE_URL', 'https://sandbox.momodeveloper.mtn.com'),
    // EUR obligatoire dans le sandbox, XAF en production
    'currency' => env('MOMO_CURRENCY', 'EUR'),
    // URL publique de l'API (pour X-Callback-Url). Laisser vide pour n'utiliser que le polling.
    'callback_base_url' => env('MOMO_CALLBACK_BASE_URL'),
    'timeout' => (int) env('MOMO_HTTP_TIMEOUT', 20),

    'collection' => [
        'subscription_key' => env('MOMO_COLLECTION_SUBSCRIPTION_KEY'),
        'api_user' => env('MOMO_COLLECTION_API_USER'),
        'api_key' => env('MOMO_COLLECTION_API_KEY'),
    ],
    'disbursement' => [
        'subscription_key' => env('MOMO_DISBURSEMENT_SUBSCRIPTION_KEY'),
        'api_user' => env('MOMO_DISBURSEMENT_API_USER'),
        'api_key' => env('MOMO_DISBURSEMENT_API_KEY'),
    ],

    // Polling : délai entre deux interrogations du statut (secondes)
    'poll_interval' => (int) env('MOMO_POLL_INTERVAL', 15),
];
