<?php

return [
    /*
     * Shipping provider selection. The safe default ('none') returns no rates
     * so checkout refuses to invent shipping costs. Set SHIPPING_PROVIDER=mock
     * only for local/testing, or =biteship for real courier rates.
     */
    'provider' => env('SHIPPING_PROVIDER', 'none'),

    'biteship' => [
        'api_key' => env('BITESHIP_API_KEY', ''),
        'base_url' => env('BITESHIP_BASE_URL', 'https://api.biteship.com'),
        'webhook_signature_key' => env('BITESHIP_WEBHOOK_SIGNATURE_KEY', ''),
        'webhook_signature_secret' => env('BITESHIP_WEBHOOK_SIGNATURE_SECRET', ''),
        /*
         * Courier codes sent to Biteship's /v1/rates/couriers. Only codes that
         * Biteship actually recognises are listed here. Notes:
         *  - GoSend is Biteship's `gojek` courier code.
         *  - Maxim is NOT a Biteship courier; it needs a direct Maxim API
         *    integration (see docs/shipping.md). Do not add it here.
         *  - J&T Cargo (`jntcargo`) has mandatory insurance and needs a
         *    declared item value, which the provider sends automatically.
         *  - The Biteship Starter plan allows at most 3 installed couriers.
         */
        'couriers' => array_values(array_filter(array_map('trim', explode(',', env('BITESHIP_COURIERS', 'grab,jnt,jne,jntcargo'))))),
        'max_couriers' => (int) env('BITESHIP_MAX_COURIERS', 4),
        'timeout_seconds' => (int) env('BITESHIP_TIMEOUT_SECONDS', 15),
        /*
         * Human labels for courier codes so checkout shows the storefront name
         * (GoSend instead of gojek) without inventing service availability.
         */
        'courier_labels' => [
            'jne' => 'JNE',
            'jnt' => 'J&T',
            'jntcargo' => 'J&T Cargo',
            'pos' => 'POS Indonesia',
            'gojek' => 'GoSend',
            'grab' => 'GrabExpress',
            'sicepat' => 'SiCepat',
            'anteraja' => 'AnterAja',
        ],
        /* Shipper details sent to POST /v1/orders. Fill via env in production. */
        'shipper_name' => env('BITESHIP_SHIPPER_NAME', 'Planet Shoes Purwokerto'),
        'shipper_phone' => env('BITESHIP_SHIPPER_PHONE', ''),
        'shipper_email' => env('BITESHIP_SHIPPER_EMAIL', ''),
        'shipper_organization' => env('BITESHIP_SHIPPER_ORGANIZATION', 'Planet Shoes Purwokerto'),
        'shipper_address' => env('BITESHIP_SHIPPER_ADDRESS', ''),
        'shipper_postal_code' => env('BITESHIP_SHIPPER_POSTAL_CODE', ''),
    ],

    'default_item_weight_grams' => (int) env('SHIPPING_ITEM_WEIGHT_GRAMS', env('SHIPPING_DEFAULT_ITEM_WEIGHT_GRAMS', 1000)),

    /*
     * Legacy global origin. Kept as a fallback only — the authoritative origin
     * for a shipment is the branch master data (branches table). See
     * Branch::shippingOrigin(). Nothing should read this for a branch-scoped
     * order except as a last-resort fallback.
     */
    'origin' => [
        'name' => env('SHIPPING_ORIGIN_NAME', 'Planet Shoes Purwokerto'),
        'phone' => env('SHIPPING_ORIGIN_PHONE', ''),
        'address' => env('SHIPPING_ORIGIN_ADDRESS', ''),
        'postal_code' => env('SHIPPING_ORIGIN_POSTAL_CODE', ''),
        'province' => env('SHIPPING_ORIGIN_PROVINCE', ''),
        'city' => env('SHIPPING_ORIGIN_CITY', ''),
        'district' => env('SHIPPING_ORIGIN_DISTRICT', ''),
        'latitude' => is_numeric(env('SHIPPING_ORIGIN_LAT')) ? (float) env('SHIPPING_ORIGIN_LAT') : null,
        'longitude' => is_numeric(env('SHIPPING_ORIGIN_LNG')) ? (float) env('SHIPPING_ORIGIN_LNG') : null,
    ],

    'instant' => [
        'enabled' => filter_var(env('SHIPPING_INSTANT_ENABLED', false), FILTER_VALIDATE_BOOL),
        'radius_km' => (int) env('SHIPPING_INSTANT_RADIUS_KM', 15),
        'branch_slug' => env('SHIPPING_INSTANT_BRANCH', 'purwokerto'),
    ],
];
