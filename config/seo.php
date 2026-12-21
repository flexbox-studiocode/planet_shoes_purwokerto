<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Production Canonical Base URL
    |--------------------------------------------------------------------------
    | Set SEO_CANONICAL_URL to the live HTTPS production origin
    | (for example https://planetshoes.example.id). Localhost, 127.0.0.1,
    | and private/staging origins are never emitted in canonicals or sitemaps.
    */
    'canonical_url' => env('SEO_CANONICAL_URL') ?: 'https://planetshoes.id',

    /*
    |--------------------------------------------------------------------------
    | Indexing Gate
    |--------------------------------------------------------------------------
    | When null, indexing is enabled automatically only when APP_ENV is
    | "production", on the configured canonical host, with a public HTTPS origin.
    */
    'indexable' => env('SEO_INDEXABLE') !== null
        ? filter_var(env('SEO_INDEXABLE'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
        : null,

    'google_site_verification' => env('SEO_GSC_VERIFICATION', ''),
    'bing_site_verification' => env('SEO_BING_VERIFICATION', ''),
    'ga4_measurement_id' => env('SEO_GA4_MEASUREMENT_ID', ''),

    /*
    |--------------------------------------------------------------------------
    | Verified Branch Overrides
    |--------------------------------------------------------------------------
    | Populate once exact street addresses, coordinates, and opening hours are
    | confirmed by store management (see PRD Section 12). Empty values are omitted.
    */
    'branches' => [
        'purwokerto' => [
            'street_address' => env('SEO_BRANCH_PURWOKERTO_STREET', ''),
            'postal_code' => env('SEO_BRANCH_PURWOKERTO_POSTAL', ''),
            'latitude' => env('SEO_BRANCH_PURWOKERTO_LAT', ''),
            'longitude' => env('SEO_BRANCH_PURWOKERTO_LNG', ''),
            'opening_hours' => env('SEO_BRANCH_PURWOKERTO_HOURS', ''),
            'maps_url' => env('SEO_BRANCH_PURWOKERTO_MAPS_URL', ''),
        ],
        'purbalingga' => [
            'street_address' => env('SEO_BRANCH_PURBALINGGA_STREET', ''),
            'postal_code' => env('SEO_BRANCH_PURBALINGGA_POSTAL', ''),
            'latitude' => env('SEO_BRANCH_PURBALINGGA_LAT', ''),
            'longitude' => env('SEO_BRANCH_PURBALINGGA_LNG', ''),
            'opening_hours' => env('SEO_BRANCH_PURBALINGGA_HOURS', ''),
            'maps_url' => env('SEO_BRANCH_PURBALINGGA_MAPS_URL', ''),
        ],
    ],
];
