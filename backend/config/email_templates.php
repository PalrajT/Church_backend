<?php

return [

    /*
    |--------------------------------------------------------------------------
    | External Form Settings
    |--------------------------------------------------------------------------
    |
    | Settings for the external form system (parent-facing forms).
    |
    */

    'external_form' => [
        'frontend_url' => env('EXTERNAL_FORM_URL', env('FRONTEND_URL', 'http://localhost:3000')),
        'expiry_days' => (int) env('EXTERNAL_FORM_EXPIRY_DAYS', 60),
    ],
];
