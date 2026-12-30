<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Active Map Tile Provider
    |--------------------------------------------------------------------------
    | Commercial-friendly tile provider for the interactive address map picker.
    | Never point production traffic at volunteer OpenStreetMap tile servers
    | (tile.openstreetmap.org), which enforce strict non-commercial usage
    | blocks (HTTP 403 / x-blocked).
    |
    | Supported presets: esri (default keyless basemap), maptiler, mapbox,
    | carto, custom.
    */
    'provider' => env('MAPS_PROVIDER', 'esri'),

    /*
    |--------------------------------------------------------------------------
    | Optional Custom Tile URL & Attribution Overrides
    |--------------------------------------------------------------------------
    | When MAPS_TILE_URL is set, it overrides the preset tile URL template.
    | Supported placeholders: {z}, {x}, {y}, {s}, {r}, {api_key}.
    */
    'tile_url' => env('MAPS_TILE_URL', ''),
    'attribution' => env('MAPS_ATTRIBUTION', ''),

    /*
    |--------------------------------------------------------------------------
    | Provider Credentials
    |--------------------------------------------------------------------------
    | `api_key` is kept strictly server-side (never rendered to JavaScript);
    | when present, tiles are served through the authenticated server proxy
    | (/peta/tile/{z}/{x}/{y}).
    |
    | `public_api_key` may be used only for domain-restricted public map keys
    | when `proxy_enabled` is false.
    */
    'api_key' => env('MAPS_API_KEY', ''),
    'public_api_key' => env('MAPS_PUBLIC_API_KEY', ''),
    'proxy_enabled' => filter_var(env('MAPS_PROXY_ENABLED', false), FILTER_VALIDATE_BOOL),

    /*
    |--------------------------------------------------------------------------
    | Timeout & Zoom Bounds
    |--------------------------------------------------------------------------
    */
    'timeout' => (int) env('MAPS_TIMEOUT', 10),
    'min_zoom' => (int) env('MAPS_MIN_ZOOM', 5),
    'max_zoom' => (int) env('MAPS_MAX_ZOOM', 19),

    /*
    |--------------------------------------------------------------------------
    | Reverse Geocoding Proxy
    |--------------------------------------------------------------------------
    | Proxied through Laravel (/peta/reverse-geocode) with rate limiting,
    | coordinate validation, caching, and a compliant application User-Agent.
    */
    'reverse_geocode_enabled' => filter_var(env('MAPS_REVERSE_GEOCODE_ENABLED', true), FILTER_VALIDATE_BOOL),
    'reverse_geocode_url' => env('MAPS_REVERSE_GEOCODE_URL', 'https://nominatim.openstreetmap.org/reverse'),
    'user_agent' => env('MAPS_USER_AGENT', 'PlanetShoesPurwokerto/1.0 (+https://planetshoes.id)'),

    /*
    |--------------------------------------------------------------------------
    | Provider Presets
    |--------------------------------------------------------------------------
    */
    'providers' => [
        'esri' => [
            'tile_url' => 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}',
            'attribution' => 'Tiles &copy; Esri &mdash; Source: Esri, TomTom, Garmin, FAO, NOAA, USGS',
            'max_zoom' => 19,
            'subdomains' => [],
            'requires_key' => false,
        ],
        'maptiler' => [
            'tile_url' => 'https://api.maptiler.com/maps/streets-v2/256/{z}/{x}/{y}.png?key={api_key}',
            'attribution' => '&copy; MapTiler &copy; OpenStreetMap contributors',
            'max_zoom' => 19,
            'subdomains' => [],
            'requires_key' => true,
        ],
        'mapbox' => [
            'tile_url' => 'https://api.mapbox.com/styles/v1/mapbox/streets-v12/tiles/256/{z}/{x}/{y}?access_token={api_key}',
            'attribution' => '&copy; Mapbox &copy; OpenStreetMap contributors',
            'max_zoom' => 19,
            'subdomains' => [],
            'requires_key' => true,
        ],
        'carto' => [
            'tile_url' => 'https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}.png?api_key={api_key}',
            'attribution' => '&copy; CARTO &copy; OpenStreetMap contributors',
            'max_zoom' => 19,
            'subdomains' => ['a', 'b', 'c', 'd'],
            'requires_key' => true,
        ],
        'custom' => [
            'tile_url' => '',
            'attribution' => '&copy; Map data providers',
            'max_zoom' => 19,
            'subdomains' => [],
            'requires_key' => false,
        ],
    ],
];
