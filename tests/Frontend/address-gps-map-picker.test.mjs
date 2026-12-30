import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { classifyGeolocationError, isValidCoordinates, DEFAULT_MAP_CENTER } from '../../resources/js/map-picker.js';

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

test('coordinate validator accepts valid ranges and rejects invalid or blank values', () => {
  assert.equal(isValidCoordinates(DEFAULT_MAP_CENTER.lat, DEFAULT_MAP_CENTER.lng), true);
  assert.equal(isValidCoordinates('', ''), false);
  assert.equal(isValidCoordinates(null, null), false);
  assert.equal(isValidCoordinates(undefined, undefined), false);
  assert.equal(isValidCoordinates(-91, 109), false);
  assert.equal(isValidCoordinates(-7.4, 181), false);
  assert.equal(isValidCoordinates('abc', 109), false);
});

test('address form and checkout expose explicit GPS + Map Picker without automatic geolocation on load', async () => {
  const [addressBlade, checkoutBlade, mapJs, hubJs] = await Promise.all([
    readFile(path.join(root, 'resources/views/customer/partials/section-addresses.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/checkout.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/js/map-picker.js'), 'utf8'),
    readFile(path.join(root, 'resources/js/account-hub.js'), 'utf8'),
  ]);

  assert.match(addressBlade, /Gunakan Lokasi Saya/);
  assert.match(addressBlade, /Pilih di Peta/);
  assert.match(addressBlade, /name="location_source"/);
  assert.match(checkoutBlade, /checkout-gps-btn/);
  assert.match(checkoutBlade, /checkout-map-btn/);
  assert.doesNotMatch(checkoutBlade, /navigator\.geolocation\.getCurrentPosition/, 'Checkout must not silently invoke browser GPS without user action');
  assert.match(mapJs, /Konfirmasi Lokasi/);
  assert.match(mapJs, /data-map-zoom-in/);
  assert.match(mapJs, /data-map-zoom-out/);
  assert.match(mapJs, /reverseGeocode/);
  assert.match(hubJs, /openMapLocationPicker/);
});
