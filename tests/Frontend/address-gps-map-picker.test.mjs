import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import {
  classifyGeolocationError,
  classifyTileError,
  isBlockedTileUrl,
  isValidCoordinates,
  normalizeMapConfig,
  DEFAULT_MAP_CENTER,
  GPS_OPTIONS,
  GPS_PERMISSION_EXPLAINER,
} from '../../resources/js/map-picker.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

test('geolocation error classifier provides distinct messages for every failure mode', () => {
  const unsupported = classifyGeolocationError(null, { hasApi: false, isSecureContext: true });
  const insecure = classifyGeolocationError(null, { hasApi: true, isSecureContext: false });
  const denied = classifyGeolocationError({ code: 1 }, { hasApi: true, isSecureContext: true });
  const unavailable = classifyGeolocationError({ code: 2 }, { hasApi: true, isSecureContext: true });
  const timeout = classifyGeolocationError({ code: 3 }, { hasApi: true, isSecureContext: true });

  assert.equal(unsupported.code, 'UNSUPPORTED');
  assert.equal(insecure.code, 'INSECURE_CONTEXT');
  assert.equal(denied.code, 'PERMISSION_DENIED');
  assert.equal(unavailable.code, 'POSITION_UNAVAILABLE');
  assert.equal(timeout.code, 'TIMEOUT');

  const uniqueMessages = new Set([unsupported.message, insecure.message, denied.message, unavailable.message, timeout.message]);
  assert.equal(uniqueMessages.size, 5, 'Every GPS failure mode must surface a specific message');
});

test('GPS configuration enforces high accuracy, 15s timeout, zero cache age, and explicit explainer text', () => {
  assert.equal(GPS_OPTIONS.enableHighAccuracy, true);
  assert.equal(GPS_OPTIONS.timeout, 15000);
  assert.equal(GPS_OPTIONS.maximumAge, 0);
  assert.match(GPS_PERMISSION_EXPLAINER, /Planet Shoes meminta izin lokasi/);
  assert.match(GPS_PERMISSION_EXPLAINER, /Instant Planet Shoes/);
});

test('map adapter rejects blocked OSM volunteer tile servers and classifies tile errors', () => {
  assert.equal(isBlockedTileUrl('https://tile.openstreetmap.org/15/1/1.png'), true);
  assert.equal(isBlockedTileUrl('https://a.tile.openstreetmap.org/15/1/1.png'), true);
  assert.equal(isBlockedTileUrl('https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}'), false);

  const sanitized = normalizeMapConfig({
    provider: 'osm',
    tileUrl: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
  });
  assert.equal(sanitized.provider, 'esri');
  assert.doesNotMatch(sanitized.tileUrl, /tile\.openstreetmap\.org/);

  assert.equal(classifyTileError({ status: 403 }).code, 'AUTH_OR_FORBIDDEN');
  assert.equal(classifyTileError({ status: 404 }).code, 'NOT_FOUND');
  assert.equal(classifyTileError({ status: 429 }).code, 'RATE_LIMITED');
  assert.equal(classifyTileError({ status: 500 }).code, 'SERVER_ERROR');
  assert.equal(classifyTileError({ offline: true }).code, 'OFFLINE');
  assert.equal(classifyTileError({ timedOut: true }).code, 'TIMEOUT');
});

test('coordinate validator accepts valid ranges and rejects invalid or blank values', () => {
  assert.equal(isValidCoordinates(DEFAULT_MAP_CENTER.lat, DEFAULT_MAP_CENTER.lng), true);
  assert.equal(isValidCoordinates('', ''), false);
  assert.equal(isValidCoordinates(null, null), false);
  assert.equal(isValidCoordinates(undefined, undefined), false);
  assert.equal(isValidCoordinates(-91, 109), false);
  assert.equal(isValidCoordinates(-7.4, 181), false);
  assert.equal(isValidCoordinates('abc', 109), false);
});

test('address form and checkout expose explicit GPS consent + Leaflet Map Picker without volunteer OSM tiles', async () => {
  const [addressBlade, checkoutBlade, mapJs, adapterJs, hubJs] = await Promise.all([
    readFile(path.join(root, 'resources/views/customer/partials/section-addresses.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/checkout.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/js/map-picker.js'), 'utf8'),
    readFile(path.join(root, 'resources/js/map-adapter.js'), 'utf8'),
    readFile(path.join(root, 'resources/js/account-hub.js'), 'utf8'),
  ]);

  assert.match(addressBlade, /Gunakan Lokasi Saya/);
  assert.match(addressBlade, /Pilih di Peta/);
  assert.match(addressBlade, /name="location_source"/);
  assert.match(checkoutBlade, /checkout-gps-btn/);
  assert.match(checkoutBlade, /checkout-map-btn/);
  assert.match(checkoutBlade, /requestGpsWithConsent/);
  assert.doesNotMatch(checkoutBlade, /navigator\.geolocation\.getCurrentPosition/, 'Checkout must not silently invoke browser GPS without user action');

  assert.match(mapJs, /Konfirmasi Lokasi/);
  assert.match(mapJs, /Lanjutkan dan Izinkan Lokasi/);
  assert.match(mapJs, /Coba GPS Lagi/);
  assert.match(mapJs, /Tentukan Manual di Peta/);
  assert.match(mapJs, /Muat Ulang Peta/);
  assert.match(mapJs, /data-map-zoom-in/);
  assert.match(mapJs, /data-map-zoom-out/);
  assert.match(mapJs, /reverseGeocode/);
  assert.doesNotMatch(mapJs, /https:\/\/tile\.openstreetmap\.org/, 'map-picker.js must not hardcode volunteer OSM tile server');
  assert.doesNotMatch(mapJs, /https:\/\/nominatim\.openstreetmap\.org/, 'map-picker.js must route reverse geocoding through server proxy');

  assert.match(adapterJs, /import\('leaflet'\)/);
  assert.match(adapterJs, /invalidateSize/);
  assert.match(adapterJs, /tileerror/);

  assert.match(hubJs, /openMapLocationPicker/);
  assert.match(hubJs, /requestGpsWithConsent/);
});

test('map picker modal uses Concept 3 floating card, center pin, and flat non-green storefront styling', async () => {
  const [mapJs, adapterJs, pagesCss, accountCss] = await Promise.all([
    readFile(path.join(root, 'resources/js/map-picker.js'), 'utf8'),
    readFile(path.join(root, 'resources/js/map-adapter.js'), 'utf8'),
    readFile(path.join(root, 'resources/css/pages.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/account-hub.css'), 'utf8'),
  ]);

  assert.match(mapJs, /class="ps-map-center-pin"/);
  assert.match(mapJs, /class="ps-map-float-card"/);
  assert.match(mapJs, /data-map-toggle-coords/);
  assert.match(mapJs, /centerPin:\s*true/);
  assert.doesNotMatch(mapJs, /\baccount-btn\b/, 'map-picker.js must use self-contained ps-map-btn classes so /checkout never falls back to browser buttons');

  assert.match(adapterJs, /centerPin\s*=\s*false/);
  assert.match(adapterJs, /onDragStateChange/);

  const mapCssBlock = pagesCss.slice(pagesCss.indexOf('.ps-map-dialog'), pagesCss.indexOf('.ps-confirm-dialog'));
  assert.match(mapCssBlock, /\.ps-map-float-card\{/);
  assert.match(mapCssBlock, /\.ps-map-btn-primary\{[^}]*background:#ffea00/);
  assert.doesNotMatch(mapCssBlock, /gradient\(/i, 'map picker CSS must stay flat with no gradients');
  assert.doesNotMatch(mapCssBlock, /#f0fdf4|#166534|#16a34a|#bbf7d0/i, 'map picker CSS must not render green status badges or dots');
  assert.doesNotMatch(accountCss, /^\.ps-map-dialog\s*\{/m, 'account-hub.css must defer .ps-map-dialog styles to pages.css');
});
