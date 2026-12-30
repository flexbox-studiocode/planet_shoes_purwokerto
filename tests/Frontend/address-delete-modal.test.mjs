import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));

test('address deletion uses custom accessible modal instead of native window.confirm', async () => {
  const [blade, js, css] = await Promise.all([
    readFile(path.join(root, 'resources/views/customer/partials/section-addresses.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/js/account-hub.js'), 'utf8'),
    readFile(path.join(root, 'resources/css/account-hub.css'), 'utf8'),
  ]);

  assert.doesNotMatch(js, /window\.confirm\s*\(/, 'account-hub.js must not call native window.confirm');
  assert.match(blade, /data-address-delete-dialog/);
  assert.match(blade, /role="dialog"/);
  assert.match(blade, /aria-modal="true"/);
  assert.match(blade, /Hapus alamat ini\?/);
  assert.match(blade, /Alamat yang dihapus tidak dapat digunakan lagi untuk checkout berikutnya\./);
  assert.match(blade, /data-address-delete-cancel[^>]*>Tidak<\/button>/);
  assert.match(blade, /data-address-delete-confirm[^>]*>Ya, Hapus<\/button>/);
  assert.match(blade, /data-address-delete-error/);

  assert.match(js, /deleteInFlight/);
  assert.match(js, /Menghapus…/);
  assert.match(js, /event\.key !== 'Tab'/);
  assert.match(js, /deleteDialog\?\.addEventListener\('cancel'/);
  assert.match(css, /\.ps-confirm-dialog/);
});
