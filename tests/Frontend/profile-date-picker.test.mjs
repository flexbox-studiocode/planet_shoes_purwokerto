import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { parseIsoDate, toIsoDate, formatIndonesianDate } from '../../resources/js/date-picker.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

test('date-picker helpers parse ISO dates, reject invalid calendar dates, and format Indonesian labels', () => {
  assert.deepEqual(parseIsoDate('1998-08-17'), { year: 1998, month: 8, day: 17 });
  assert.equal(parseIsoDate('17/08/1998'), null);
  assert.equal(parseIsoDate('2025-02-30'), null);
  assert.equal(parseIsoDate('2024-02-29')?.day, 29);
  assert.equal(toIsoDate({ year: 1998, month: 8, day: 5 }), '1998-08-05');
  assert.equal(formatIndonesianDate('1998-08-17'), '17 Agustus 1998');
  assert.equal(formatIndonesianDate('invalid'), '');
});

test('profile section binds birth_date from server and mounts custom date picker without localStorage-only persistence', async () => {
  const [profileBlade, accountHubJs, datePickerJs, accountHubCss] = await Promise.all([
    readFile(path.join(root, 'resources/views/customer/partials/section-profile.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/js/account-hub.js'), 'utf8'),
    readFile(path.join(root, 'resources/js/date-picker.js'), 'utf8'),
    readFile(path.join(root, 'resources/css/account-hub.css'), 'utf8'),
  ]);

  assert.match(profileBlade, /\$customer->birth_date/);
  assert.match(profileBlade, /data-date-picker/);
  assert.match(profileBlade, /name="birth_date"/);
  assert.doesNotMatch(profileBlade, /data-profile-local="birth_date"/);
  assert.match(accountHubJs, /initDatePicker/);
  assert.doesNotMatch(accountHubJs, /savedProfile\.birth_date/);
  assert.match(datePickerJs, /data-dp-month/);
  assert.match(datePickerJs, /data-dp-year/);
  assert.match(datePickerJs, /data-dp-today/);
  assert.match(datePickerJs, /data-dp-cancel/);
  assert.match(datePickerJs, /data-dp-apply/);
  assert.match(accountHubCss, /\.ps-date-dialog/);
});
