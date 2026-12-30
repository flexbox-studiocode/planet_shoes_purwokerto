<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Maps\MapConfigService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MapTileController extends Controller
{
    public function __construct(private readonly MapConfigService $maps) {}

    /**
     * Server-side tile proxy used when `maps.api_key` is configured or
     * `maps.proxy_enabled` is enabled. Keeps private provider credentials out
     * of client JavaScript and enforces clean error status codes.
     */
    public function tile(int $z, int $x, int $y): Response
    {
        $resolved = $this->maps->resolve();

        if ($z < 0 || $z > $resolved['max_zoom']) {
            return response('Zoom level out of range.', 404);
        }

        $maxCoord = (1 << $z) - 1;
        if ($x < 0 || $x > $maxCoord || $y < 0 || $y > $maxCoord) {
            return response('Tile coordinate out of range.', 404);
        }

        $cacheKey = sprintf('map-tile:%s:%d:%d:%d', $resolved['provider'], $z, $x, $y);
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['body'], $cached['type'])) {
            return response((string) $cached['body'], 200, [
                'Content-Type' => (string) $cached['type'],
                'Cache-Control' => 'public, max-age=86400',
                'X-Map-Provider' => $resolved['provider'],
            ]);
        }

        $upstreamUrl = $this->maps->upstreamTileUrlFor($z, $x, $y);
        if ($this->maps->isBlockedUrl($upstreamUrl)) {
            return response('Tile provider blocked.', 403);
        }

        try {
            $response = Http::timeout($resolved['timeout'])
                ->withHeaders([
                    'User-Agent' => (string) config('maps.user_agent', 'PlanetShoesPurwokerto/1.0 (+https://planetshoes.id)'),
                    'Accept' => 'image/avif,image/webp,image/png,image/jpeg,*/*;q=0.8',
                ])
                ->get($upstreamUrl);
        } catch (ConnectionException) {
            Log::warning('Map tile proxy timeout', ['provider' => $resolved['provider'], 'z' => $z]);

            return response('Tile server timeout.', 504);
        } catch (\Throwable $e) {
            Log::warning('Map tile proxy error', [
                'provider' => $resolved['provider'],
                'error' => class_basename($e),
            ]);

            return response('Tile server unavailable.', 502);
        }

        $status = $response->status();
        if ($response->header('x-blocked') !== '' && $response->header('x-blocked') !== null) {
            Log::warning('Map tile upstream returned x-blocked header', ['provider' => $resolved['provider']]);

            return response('Tile access blocked by provider.', 403);
        }

        if ($status === 401 || $status === 403) {
            Log::warning('Map tile upstream auth/forbidden error', ['provider' => $resolved['provider'], 'status' => $status]);

            return response('Tile provider rejected request.', $status);
        }

        if ($status === 429) {
            return response('Tile provider rate limited.', 429);
        }

        if ($status === 404) {
            return response('Tile not found.', 404);
        }

        if (! $response->successful()) {
            return response('Tile upstream error.', 502);
        }

        $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type', ''))[0]));
        if (! str_starts_with($contentType, 'image/')) {
            return response('Invalid tile content type.', 502);
        }

        $body = $response->body();
        if ($body === '') {
            return response('Empty tile response.', 502);
        }

        Cache::put($cacheKey, ['body' => $body, 'type' => $contentType], now()->addHours(6));

        return response($body, 200, [
            'Content-Type' => $contentType,
            'Cache-Control' => 'public, max-age=86400',
            'X-Map-Provider' => $resolved['provider'],
        ]);
    }

    /**
     * Rate-limited, coordinate-validated, cached reverse geocoding proxy.
     * Prevents abuse and ensures a compliant User-Agent header on outbound calls.
     */
    public function reverseGeocode(Request $request): JsonResponse
    {
        if (! config('maps.reverse_geocode_enabled', true)) {
            return response()->json(['data' => null], 200);
        }

        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $lat = round((float) $data['lat'], 5);
        $lng = round((float) $data['lng'], 5);
        $cacheKey = sprintf('map-revgeo:%.5f:%.5f', $lat, $lng);

        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return response()->json(['data' => $cached['data'] ?? null]);
        }

        $endpoint = (string) config('maps.reverse_geocode_url', 'https://nominatim.openstreetmap.org/reverse');
        $timeout = max(2, min(10, (int) config('maps.timeout', 10)));

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'User-Agent' => (string) config('maps.user_agent', 'PlanetShoesPurwokerto/1.0 (+https://planetshoes.id)'),
                    'Accept' => 'application/json',
                    'Accept-Language' => 'id,en;q=0.7',
                ])
                ->get($endpoint, [
                    'format' => 'jsonv2',
                    'lat' => $lat,
                    'lon' => $lng,
                    'zoom' => 18,
                    'addressdetails' => 1,
                ]);

            if (! $response->successful()) {
                return response()->json(['data' => null]);
            }

            $json = $response->json();
            $displayName = is_string($json['display_name'] ?? null) ? trim($json['display_name']) : '';
            if ($displayName === '') {
                Cache::put($cacheKey, ['data' => null], now()->addMinutes(5));

                return response()->json(['data' => null]);
            }

            $addr = is_array($json['address'] ?? null) ? $json['address'] : [];
            $result = [
                'displayName' => $displayName,
                'road' => (string) ($addr['road'] ?? $addr['pedestrian'] ?? $addr['residential'] ?? ''),
                'suburb' => (string) ($addr['village'] ?? $addr['suburb'] ?? $addr['neighbourhood'] ?? ''),
                'city' => (string) ($addr['city'] ?? $addr['county'] ?? $addr['town'] ?? ''),
                'postcode' => (string) ($addr['postcode'] ?? ''),
            ];

            Cache::put($cacheKey, ['data' => $result], now()->addMinutes(15));

            return response()->json(['data' => $result]);
        } catch (\Throwable) {
            return response()->json(['data' => null]);
        }
    }
}
