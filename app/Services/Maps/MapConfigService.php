<?php

namespace App\Services\Maps;

use Illuminate\Support\Facades\Log;

/**
 * Central resolver for interactive address map tile configuration.
 *
 * Guarantees:
 *  - Private server API keys (`maps.api_key`) are NEVER leaked to browser JS.
 *    When a server API key is set or `maps.proxy_enabled` is true, browser
 *    requests route through `/peta/tile/{z}/{x}/{y}` which authenticates
 *    server-side.
 *  - Public volunteer OpenStreetMap tile servers (`tile.openstreetmap.org`)
 *    are rejected automatically so the storefront never suffers HTTP 403
 *    "Access blocked" policy denials.
 */
class MapConfigService
{
    /**
     * Volunteer tile hosts that block commercial web apps with HTTP 403.
     *
     * @var list<string>
     */
    private const BLOCKED_HOSTS = [
        'tile.openstreetmap.org',
        'a.tile.openstreetmap.org',
        'b.tile.openstreetmap.org',
        'c.tile.openstreetmap.org',
    ];

    /**
     * Resolved provider specification used by both the server proxy and the
     * browser map adapter.
     *
     * @return array{
     *   provider: string,
     *   upstream_url: string,
     *   attribution: string,
     *   subdomains: list<string>,
     *   min_zoom: int,
     *   max_zoom: int,
     *   timeout: int,
     *   uses_proxy: bool,
     *   key_configured: bool
     * }
     */
    public function resolve(): array
    {
        $requested = strtolower(trim((string) config('maps.provider', 'esri')));
        $presets = (array) config('maps.providers', []);
        $preset = $presets[$requested] ?? $presets['esri'] ?? [
            'tile_url' => 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}',
            'attribution' => 'Tiles &copy; Esri',
            'max_zoom' => 19,
            'subdomains' => [],
            'requires_key' => false,
        ];

        $provider = isset($presets[$requested]) ? $requested : 'esri';
        $customTileUrl = trim((string) config('maps.tile_url', ''));
        $rawUrl = $customTileUrl !== '' ? $customTileUrl : (string) ($preset['tile_url'] ?? '');

        $serverKey = trim((string) config('maps.api_key', ''));
        $publicKey = trim((string) config('maps.public_api_key', ''));
        $proxyRequested = (bool) config('maps.proxy_enabled', false);

        // Reject volunteer OSM tile servers so commercial traffic never gets 403 blocked.
        if ($this->isBlockedUrl($rawUrl) || $rawUrl === '') {
            if ($this->isBlockedUrl($rawUrl)) {
                Log::warning('Konfigurasi tile peta menunjuk ke host OSM publik yang diblokir; beralih ke preset Esri.', [
                    'provider' => $requested,
                ]);
            }

            $provider = 'esri';
            $preset = $presets['esri'] ?? $preset;
            $rawUrl = (string) ($preset['tile_url'] ?? 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}');
        }

        $needsKey = (bool) ($preset['requires_key'] ?? false) || str_contains($rawUrl, '{api_key}');
        $hasServerKey = $serverKey !== '';
        $hasPublicKey = $publicKey !== '';

        // If a keyed commercial provider is selected without any key, fall back
        // safely to Esri instead of rendering broken 401/403 watermarked tiles.
        if ($needsKey && ! $hasServerKey && ! $hasPublicKey) {
            Log::warning('Provider peta membutuhkan API key tetapi MAPS_API_KEY belum diisi; beralih ke preset Esri.', [
                'provider' => $provider,
            ]);

            $provider = 'esri';
            $preset = $presets['esri'] ?? $preset;
            $rawUrl = (string) ($preset['tile_url'] ?? 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}');
            $needsKey = false;
        }

        // Private server API keys MUST NEVER be exposed in client JS.
        $usesProxy = $proxyRequested || $hasServerKey;
        $attribution = trim((string) config('maps.attribution', '')) ?: (string) ($preset['attribution'] ?? '&copy; Map providers');
        $minZoom = max(1, min(18, (int) config('maps.min_zoom', 5)));
        $maxZoom = max($minZoom, min(20, (int) config('maps.max_zoom', (int) ($preset['max_zoom'] ?? 19))));
        $timeout = max(2, min(30, (int) config('maps.timeout', 10)));

        $subdomains = array_values(array_filter(
            array_map('strval', (array) ($preset['subdomains'] ?? [])),
            fn (string $s) => $s !== '',
        ));

        return [
            'provider' => $provider,
            'upstream_url' => $rawUrl,
            'attribution' => $attribution,
            'subdomains' => $subdomains,
            'min_zoom' => $minZoom,
            'max_zoom' => $maxZoom,
            'timeout' => $timeout,
            'uses_proxy' => $usesProxy,
            'key_configured' => $hasServerKey || $hasPublicKey,
        ];
    }

    /**
     * Build the safe browser payload (never contains `maps.api_key`).
     *
     * @return array{
     *   provider: string,
     *   tileUrl: string,
     *   attribution: string,
     *   subdomains: list<string>,
     *   minZoom: int,
     *   maxZoom: int,
     *   timeoutMs: int,
     *   usesProxy: bool,
     *   reverseGeocodeUrl: ?string
     * }
     */
    public function clientConfig(): array
    {
        $resolved = $this->resolve();

        if ($resolved['uses_proxy']) {
            $tileUrl = url('/peta/tile/{z}/{x}/{y}');
            $subdomains = [];
        } else {
            $publicKey = trim((string) config('maps.public_api_key', ''));
            $tileUrl = str_replace('{api_key}', rawurlencode($publicKey), $resolved['upstream_url']);
            $subdomains = $resolved['subdomains'];
        }

        return [
            'provider' => $resolved['provider'],
            'tileUrl' => $tileUrl,
            'attribution' => $resolved['attribution'],
            'subdomains' => $subdomains,
            'minZoom' => $resolved['min_zoom'],
            'maxZoom' => $resolved['max_zoom'],
            'timeoutMs' => $resolved['timeout'] * 1000,
            'usesProxy' => $resolved['uses_proxy'],
            'reverseGeocodeUrl' => config('maps.reverse_geocode_enabled', true)
                ? route('maps.reverse-geocode')
                : null,
        ];
    }

    /**
     * Build the server-side upstream URL for a specific tile coordinate.
     * Used strictly on the server by MapTileController.
     */
    public function upstreamTileUrlFor(int $z, int $x, int $y): string
    {
        $resolved = $this->resolve();
        $key = trim((string) config('maps.api_key', '')) ?: trim((string) config('maps.public_api_key', ''));
        $subdomain = $resolved['subdomains'][($x + $y) % max(1, count($resolved['subdomains']))] ?? 'a';

        return strtr($resolved['upstream_url'], [
            '{z}' => (string) $z,
            '{x}' => (string) $x,
            '{y}' => (string) $y,
            '{s}' => $subdomain,
            '{r}' => '',
            '{api_key}' => rawurlencode($key),
        ]);
    }

    public function isBlockedUrl(string $url): bool
    {
        if ($url === '') {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return in_array($host, self::BLOCKED_HOSTS, true);
    }
}
