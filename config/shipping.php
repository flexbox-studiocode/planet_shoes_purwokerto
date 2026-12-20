<?php

return [
    /*
     * Shipping provider selection. Package 2 provider, couriers and origin are not
     * confirmed by the client, so the safe default returns no rates (checkout refuses
     * to invent shipping costs). Set SHIPPING_PROVIDER=mock only for local/testing.
     */
    'provider' => env('SHIPPING_PROVIDER', 'none'),

    'biteship' => [
        'api_key' => env('BITESHIP_API_KEY', ''),
        'base_url' => env('BITESHIP_BASE_URL', 'https://api.biteship.com'),
        'couriers' => array_values(array_filter(array_map('trim', explode(',', env('BITESHIP_COURIERS', 'jne,jnt,jntcargo,gosend,grab'))))),
    ],

    'default_item_weight_grams' => (int) env('SHIPPING_ITEM_WEIGHT_GRAMS', 1000),

    'origin' => [
        'province' => env('SHIPPING_ORIGIN_PROVINCE', ''),
        'city' => env('SHIPPING_ORIGIN_CITY', ''),
        'district' => env('SHIPPING_ORIGIN_DISTRICT', ''),
        'latitude' => env('SHIPPING_ORIGIN_LAT') !== '' ? (float) env('SHIPPING_ORIGIN_LAT') : null,
        'longitude' => env('SHIPPING_ORIGIN_LNG') !== '' ? (float) env('SHIPPING_ORIGIN_LNG') : null,
    ],
];
