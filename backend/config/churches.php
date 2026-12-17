<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Static Parish / Church Definitions
    |--------------------------------------------------------------------------
    |
    | Mirrors the static parish map from Church_michael (sacrament_parish.php /
    | camp_registration) so the application does not require a `churches`
    | database table. Existing foreign key IDs (1-4) are preserved.
    |
    */
    'default_id' => (int) env('DEFAULT_CHURCH_ID', 2),

    'parishes' => [
        1 => [
            'id' => 1,
            'uuid' => '12d6c41f-25de-4a81-836c-adf65c8b5203',
            'name' => 'Enniskerry Parish',
            'short_name' => 'Enniskerry',
            'slug' => 'enniskerry-parish',
            'aliases' => ['enniskerry', 'enniskerry-parish'],
            'link_token' => 'IqcuerBRHTxgwqTB4so4X7YYwTUmrH1H',
            'status' => 'active',
            'db_name' => env('CHURCH_1_DB_NAME', env('DB_MAIN', 'db_church_v1')),
            'db_external_name' => env('CHURCH_1_EXTERNAL_DB_NAME', env('DB_EXTERNAL', 'db_church_external_v1')),
            'contact_email' => null,
            'contact_phone' => null,
            'address' => null,
        ],
        2 => [
            'id' => 2,
            'uuid' => '2ab0a64e-309a-40da-8282-70e21a75ec43',
            'name' => "St. Peter's Parish",
            'short_name' => "St. Peter's",
            'slug' => 'st-peters-parish',
            'aliases' => ['stpeters', 'st-peters', 'st-peters-parish'],
            'link_token' => '9ERAhszkhkKwLK4AIzYW3SPLyE7HgWfT',
            'status' => 'active',
            'db_name' => env('CHURCH_2_DB_NAME', env('DB_MAIN', 'db_church_v1')),
            'db_external_name' => env('CHURCH_2_EXTERNAL_DB_NAME', env('DB_EXTERNAL', 'db_church_external_v1')),
            'contact_email' => null,
            'contact_phone' => null,
            'address' => null,
        ],
        3 => [
            'id' => 3,
            'uuid' => '02b65870-7726-4eda-a3fd-99f71ea48e46',
            'name' => "St. Fergal's Parish",
            'short_name' => "St. Fergal's",
            'slug' => 'st-fergals-parish',
            'aliases' => ['stferg', 'st-fergals', 'st-fergals-parish'],
            'link_token' => 'ooxt8NT8J4uqv5MMN9a8o8P5eMLxhIYX',
            'status' => 'active',
            'db_name' => env('CHURCH_3_DB_NAME', env('DB_MAIN', 'db_church_v1')),
            'db_external_name' => env('CHURCH_3_EXTERNAL_DB_NAME', env('DB_EXTERNAL', 'db_church_external_v1')),
            'contact_email' => null,
            'contact_phone' => null,
            'address' => null,
        ],
        4 => [
            'id' => 4,
            'uuid' => '606f6068-04f4-4a82-9c57-7a46018a69fd',
            'name' => 'Holy Redeemer Parish',
            'short_name' => 'Holy Redeemer',
            'slug' => 'holy-redeemer-parish',
            'aliases' => ['holyred', 'holy-redeemer', 'holy-redeemer-parish'],
            'link_token' => 'XSkNs592FJ99JbLmNSpCmhANvtrQRFkT',
            'status' => 'active',
            'db_name' => env('CHURCH_4_DB_NAME', env('DB_MAIN', 'db_church_v1')),
            'db_external_name' => env('CHURCH_4_EXTERNAL_DB_NAME', env('DB_EXTERNAL', 'db_church_external_v1')),
            'contact_email' => null,
            'contact_phone' => null,
            'address' => null,
        ],
    ],
];
