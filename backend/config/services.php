<?php

return [
    'payment' => [
        'default_gateway' => env('DEFAULT_PAYMENT_GATEWAY', 'stripe'),
    ],

    'stripe' => [
        'secret_key' => env('STRIPE_SECRET_KEY'),
        'publishable_key' => env('STRIPE_PUBLISHABLE_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'aib' => [
        'store_id' => env('AIB_STORE_ID', ''),
        'store_secret' => env('AIB_STORE_SECRET', ''),
        'mode' => env('AIB_MODE', 'test'),
        'currency_code' => env('AIB_CURRENCY_CODE', '978'),
        'timezone' => env('AIB_TIMEZONE', 'Europe/Dublin'),
        'language' => env('AIB_LANGUAGE', 'en_IE'),
    ],
];
