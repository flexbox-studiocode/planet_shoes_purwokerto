import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));

test('membership registration form partial matches official Rp 15.000 3-year fields and multipart upload', async () => {
  const [formBlade, sectionBlade, accountJs, accountCss] = await Promise.all([
    readFile(path.join(root, 'resources/views/customer/partials/member-registration-form.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/customer/partials/section-member.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/js/account-hub.js'), 'utf8'),
    readFile(path.join(root, 'resources/css/account-hub.css'), 'utf8'),
  ]);

  assert.match(sectionBlade, /PENDAFTARAN MEMBERSHIP PLANET SHOES PURWOKERTO/);
  assert.match(sectionBlade, /Kumpulkan Poin/);
  assert.match(sectionBlade, /Promo &amp; Diskon Eksklusif/);
  assert.match(sectionBlade, /Lebih Banyak Keuntungan/);
  assert.match(sectionBlade, /HANYA RP 15\.000/);
  assert.match(sectionBlade, /Berlaku 3 Tahun/);
  assert.match(sectionBlade, /yuk Bronets!/);

  assert.match(formBlade, /enctype="multipart\/form-data"/);
  for (const name of ['full_name', 'gender', 'birth_date', 'applicant_email', 'applicant_phone', 'province', 'regency', 'district', 'address', 'postal_code', 'payment_proof', 'terms']) {
    assert.match(formBlade, new RegExp(`name="${name}"`), `Missing field name=${name}`);
  }
  assert.match(formBlade, /LAKI LAKI/);
  assert.match(formBlade, /PEREMPUAN/);
  assert.match(formBlade, /Maks\. 10 MB/);
  assert.match(accountJs, /ensureMemberFormReady/);
  assert.match(accountJs, /data-proof-dropzone/);
  assert.match(accountCss, /\.member-gender-grid/);
  assert.match(accountCss, /\.member-proof-dropzone/);
  assert.doesNotMatch(accountCss, /transition\s*:\s*all\b/i);
});
