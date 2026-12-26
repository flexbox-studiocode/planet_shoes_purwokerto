import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const read = file => readFile(path.join(root, file), 'utf8');

test('account-hub no longer hardcodes region data or persists addresses in localStorage', async () => {
  const js = await read('resources/js/account-hub.js');

  assert.doesNotMatch(js, /const REGIONS\s*=/);
  assert.doesNotMatch(js, /'Jawa Tengah'\s*:\s*\{/);
  assert.doesNotMatch(js, /account-addresses:\$\{customerId\}`\);\s*$/m);
  assert.doesNotMatch(js, /function saveAddresses\(/);
});

test('address section loads regions and CRUD through Laravel endpoints with cascading selects', async () => {
  const [js, blade] = await Promise.all([
    read('resources/js/account-hub.js'),
    read('resources/views/customer/partials/section-addresses.blade.php'),
  ]);

  assert.match(js, /endpoints\.regions\?\.provinces/);
  assert.match(js, /endpoints\.regions\?\.regencies/);
  assert.match(js, /endpoints\.regions\?\.districts/);
  assert.match(js, /endpoints\.regions\?\.villages/);
  assert.match(js, /\$\{config\.param\}=\$\{encodeURIComponent\(parentId\)\}/);
  assert.match(js, /data-region-select/);
  assert.match(js, /X-CSRF-TOKEN/);
  assert.match(js, /loadChildren\('regency'/);
  assert.match(js, /loadChildren\('district'/);
  assert.match(js, /loadChildren\('village'/);
  assert.match(js, /data-address-primary/);
  assert.match(js, /data-address-delete/);
  assert.match(js, /data-address-edit/);

  assert.match(blade, /route\('customer\.addresses\.index'\)/);
  assert.match(blade, /route\('customer\.addresses\.store'\)/);
  assert.match(blade, /route\('regions\.provinces'\)/);
  // One select per level; the old duplicate search input must be gone.
  assert.doesNotMatch(blade, /data-region-search/);
  assert.doesNotMatch(js, /data-region-search/);
  assert.equal((blade.match(/data-region-select="province"/g) || []).length, 1);
  assert.equal((blade.match(/data-region-select="regency"/g) || []).length, 1);
  assert.equal((blade.match(/data-region-select="district"/g) || []).length, 1);
  assert.equal((blade.match(/data-region-select="village"/g) || []).length, 1);
  assert.match(blade, /name="province_id"/);
  assert.match(blade, /name="regency_id"/);
  assert.match(blade, /name="district_id"/);
  assert.match(blade, /name="village_id"/);
  assert.match(blade, /maxlength="5"/);
  assert.match(blade, /pattern="\[0-9\]\{5\}"/);
  assert.match(blade, /Alamat tersimpan di akun Planet Shoes-mu/);
  assert.doesNotMatch(blade, /hanya tersimpan di perangkat/i);
});

test('legacy localStorage addresses are migrated only after hierarchy validation and server save', async () => {
  const js = await read('resources/js/account-hub.js');

  assert.match(js, /async function resolveLegacyRegions\(legacy, provinces\)/);
  assert.match(js, /async function migrateLegacyAddresses\(\)/);
  assert.match(js, /const key = `planet-shoes:account-addresses:\$\{customerId\}`/);
  assert.match(js, /remaining\.push\(legacy\)/);
  assert.match(js, /localStorage\.removeItem\(key\)/);
  assert.ok(
    js.indexOf('await apiRequest(endpoints.store') < js.indexOf('localStorage.removeItem(key)'),
    'legacy storage must only be cleared after server save',
  );
});

test('address form fields match database contract and primary badge text', async () => {
  const js = await read('resources/js/account-hub.js');

  for (const field of ['label', 'recipient_name', 'recipient_phone', 'province_id', 'regency_id', 'district_id', 'village_id', 'postal_code', 'address', 'is_primary']) {
    assert.match(js, new RegExp(`${field}:`), `payload must include ${field}`);
  }
  assert.match(js, /<span class="account-soft-badge">Utama<\/span>/);
  assert.match(js, /Alamat utama berhasil diperbarui/);
});
