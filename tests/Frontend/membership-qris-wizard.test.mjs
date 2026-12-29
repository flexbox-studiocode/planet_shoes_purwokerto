import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (rel) => fs.readFileSync(path.join(root, rel), 'utf8');

test('official Planet Shoes QRIS asset exists and is a non-empty PNG', () => {
  const qrisPath = path.join(root, 'public/assets/qris-planet-shoes.png');
  assert.ok(fs.existsSync(qrisPath), 'public/assets/qris-planet-shoes.png must exist');
  const buf = fs.readFileSync(qrisPath);
  assert.ok(buf.length > 10000, 'QRIS PNG should be a real high-resolution image');
  // PNG magic header: 89 50 4E 47
  assert.equal(buf[0], 0x89);
  assert.equal(buf[1], 0x50);
  assert.equal(buf[2], 0x4e);
  assert.equal(buf[3], 0x47);
});

test('membership registration form implements Konsep B 3-step QRIS wizard with QoL controls', () => {
  const blade = read('resources/views/customer/partials/member-registration-form.blade.php');

  // 3-step wizard structure & stepper tabs
  assert.match(blade, /data-member-wizard/);
  assert.match(blade, /data-wizard-tab="1"/);
  assert.match(blade, /data-wizard-tab="2"/);
  assert.match(blade, /data-wizard-tab="3"/);
  assert.match(blade, /data-wizard-panel="1"/);
  assert.match(blade, /data-wizard-panel="2"/);
  assert.match(blade, /data-wizard-panel="3"/);

  // Official QRIS display + QoL actions
  assert.match(blade, /assets\/qris-planet-shoes\.png/);
  assert.match(blade, /download="QRIS-Planet-Shoes-15000\.png"/);
  assert.match(blade, /PLANET SHOES/);
  assert.match(blade, /ID1023269523933/);
  assert.match(blade, /data-copy-value="15000"/);
  assert.match(blade, /data-qris-zoom-open/);
  assert.match(blade, /data-qris-modal/);
  assert.match(blade, /data-qris-guide-tab="same-device"/);
  assert.match(blade, /data-qris-guide-tab="other-device"/);

  // QoL: saved address autofill + review summary + draft status
  assert.match(blade, /data-member-autofill-address/);
  assert.match(blade, /customer\.addresses\.index/);
  assert.match(blade, /data-wizard-review/);
  assert.match(blade, /data-wizard-draft-status/);
});

test('account-hub CSS and JS wire Konsep B wizard, QRIS QoL, and responsive breakpoints', () => {
  const css = read('resources/css/account-hub.css');
  const js = read('resources/js/account-hub.js');

  assert.match(css, /\.member-wizard-shell\s*\{/);
  assert.match(css, /\.member-wizard-stepper\s*\{/);
  assert.match(css, /\.member-wizard-qris-grid\s*\{/);
  assert.match(css, /\.member-qris-modal\s*\{/);
  assert.match(css, /@media\s*\(max-width:\s*960px\)/);
  assert.match(css, /@media\s*\(max-width:\s*680px\)/);
  assert.match(css, /@media\s*\(max-width:\s*520px\)/);
  assert.match(css, /@media\s*\(max-width:\s*380px\)/);

  assert.match(js, /initWizardNav/);
  assert.match(js, /initQrisControls/);
  assert.match(js, /initSavedAddressAutofill/);
  assert.match(js, /sessionStorage\.setItem\(draftKey/);
  assert.match(js, /window\.addEventListener\('paste'/);
});
