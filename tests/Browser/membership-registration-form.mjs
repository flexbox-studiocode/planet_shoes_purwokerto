import test from 'node:test';
import assert from 'node:assert/strict';
import { writeFile, unlink } from 'node:fs/promises';
import path from 'node:path';
import os from 'node:os';
import { execFileSync } from 'node:child_process';
import { chromium, firefox, webkit } from 'playwright';

const base = process.env.MEMBER_QA_URL || 'http://127.0.0.1:8828';
const adminEmail = process.env.ADMIN_QA_EMAIL || 'admin@planet-shoes.test';
const adminPassword = process.env.ADMIN_QA_PASSWORD || 'password';
const phpExe = process.env.MEMBER_QA_PHP || 'D:\\Planet-shoes\\otp-qa-runtime\\php\\php.exe';
const runReset = Boolean(process.env.MEMBER_QA_CUSTOMER_RESET === '1');

const VIEWPORTS = [
  [360, 800],
  [390, 844],
  [430, 932],
  [768, 1024],
  [1024, 768],
  [1280, 900],
  [1440, 900],
];

// Minimal valid 1x1 PNG buffer for upload testing
const TINY_PNG = Buffer.from(
  '89504e470d0a1a0a0000000d4948445200000001000000010802000000907753de0000000c49444154789c63f8cfc000000301010018dd8d b00000000049454e44ae426082'.replace(/\s+/g, ''),
  'hex'
);

const proofPath = path.join(os.tmpdir(), 'planet-shoes-member-proof-test.png');

test.before(async () => {
  await writeFile(proofPath, TINY_PNG);
});

test.after(async () => {
  await unlink(proofPath).catch(() => {});
});

function resetCustomer(email) {
  if (!runReset) return;
  const code = `
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
    if (! app()->environment('testing') || Illuminate\\Support\\Facades\\DB::connection()->getDatabaseName() !== 'planet_shoes_browser_qa') { exit(2); }
    $c = App\\Models\\Customer::firstOrCreate(['email' => '${email}'], ['name' => 'QA Member Form', 'password' => 'qa-password', 'phone' => '081234567890']);
    $c->forceFill(['email_verified_at' => now(), 'is_active' => true, 'membership_status' => null, 'membership_starts_at' => null, 'membership_ends_at' => null])->save();
    App\\Models\\MembershipApplication::where('customer_id', $c->id)->delete();
  `;
  execFileSync(phpExe, ['-d', 'extension=gd', '-r', code], { stdio: 'inherit' });
}

for (const engine of [chromium, firefox, webkit]) {
  test(`${engine.name()}: membership registration form is responsive, cascades regions, previews proof and submits`, { timeout: 120_000 }, async t => {
    const email = `member-form-${engine.name()}@qa.test`;
    resetCustomer(email);

    const browser = await engine.launch({ headless: true });
    t.after(() => browser.close());

    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    await ctx.addInitScript(() => {
      localStorage.setItem('planet_shoes_preferred_branch', 'purwokerto');
      localStorage.setItem('planet-shoes:cookie-consent', JSON.stringify({ version: 1, analytics: false, savedAt: Date.now() }));
    });
    const page = await ctx.newPage();
    const pageErrors = [];
    page.on('pageerror', e => pageErrors.push(e.message));

    await page.goto(`${base}/masuk`, { waitUntil: 'networkidle' });
    await page.locator('#account-email').fill(email);
    await page.locator('#account-password').fill('qa-password');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(u => u.pathname.startsWith('/akun'));
    await page.goto(`${base}/akun#member`, { waitUntil: 'networkidle' });
    await page.locator('[data-member-form]').waitFor({ state: 'visible' });

    // Wait for cascading province select to load
    await page.waitForFunction(() => {
      const sel = document.querySelector('[data-member-region="province"]');
      return sel && !sel.disabled && sel.options.length > 5;
    });

    // Zero horizontal overflow across mobile, tablet, desktop
    for (const [width, height] of VIEWPORTS) {
      await page.setViewportSize({ width, height });
      await page.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))));
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      assert.ok(overflow <= 0, `${engine.name()} overflows by ${overflow}px at ${width}x${height}`);
    }

    // Verify flush history card headers align cleanly with row content on mobile and desktop
    for (const [width, height] of [[390, 844], [1280, 900]]) {
      await page.setViewportSize({ width, height });
      await page.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))));
      const alignment = await page.evaluate(() => {
        const cards = [...document.querySelectorAll('[data-account-panel="member"] .account-card-flush')];
        return cards.map(card => {
          const heading = card.querySelector('.account-history-header h2');
          const rowChild = card.querySelector('.account-history-row > *');
          if (!heading || !rowChild) return { ok: false, reason: 'missing heading or row content' };
          const hLeft = heading.getBoundingClientRect().left;
          const rLeft = rowChild.getBoundingClientRect().left;
          return {
            title: heading.textContent.trim(),
            diff: Math.abs(hLeft - rLeft),
            ok: Math.abs(hLeft - rLeft) <= 1.5,
          };
        });
      });
      assert.ok(alignment.length >= 2, `${engine.name()} should render both history cards`);
      for (const item of alignment) {
        assert.ok(item.ok, `${engine.name()} misaligned "${item.title}" at ${width}x${height} (diff: ${item.diff ?? item.reason})`);
      }
    }

    await page.setViewportSize({ width: 1280, height: 900 });
    const form = page.locator('[data-member-form]');
    await form.locator('input[name="full_name"]').fill(`Bronets ${engine.name()}`);
    await form.locator('.member-gender-option').filter({ hasText: 'LAKI LAKI' }).click();
    await form.locator('input[name="birth_date"]').fill('1998-04-21');
    await form.locator('input[name="applicant_phone"]').fill('081234567890');
    await form.locator('input[name="applicant_email"]').fill(email);

    // Select cascading Province -> Regency -> District
    await form.locator('[data-member-region="province"]').selectOption({ index: 1 });
    await page.waitForFunction(() => {
      const sel = document.querySelector('[data-member-region="regency"]');
      return sel && !sel.disabled && sel.options.length > 1;
    });
    await form.locator('[data-member-region="regency"]').selectOption({ index: 1 });
    await page.waitForFunction(() => {
      const sel = document.querySelector('[data-member-region="district"]');
      return sel && !sel.disabled && sel.options.length > 1;
    });
    await form.locator('[data-member-region="district"]').selectOption({ index: 1 });
    await form.locator('input[name="postal_code"]').fill('53111');
    await form.locator('textarea[name="address"]').fill('Jl. Jenderal Soedirman No. 123');

    // Upload payment proof & check live preview
    await form.locator('[data-proof-input]').setInputFiles(proofPath);
    await form.locator('[data-proof-preview]').waitFor({ state: 'visible' });
    assert.match(await form.locator('[data-proof-filename]').textContent(), /planet-shoes-member-proof-test\.png/);

    await form.locator('input[name="terms"]').check();
    await form.locator('button[type="submit"]').click();
    await page.waitForURL(u => u.pathname.startsWith('/akun'));
    await page.getByRole('heading', { name: 'Permohonan menunggu persetujuan' }).waitFor({ state: 'visible' });
    const appText = await page.locator('[data-account-panel="member"]').textContent();
    assert.match(appText, /Bronets/);
    assert.match(appText, /Rp 15\.000/);

    // Verify submitted proof loads in admin review view (Chromium checks admin flow)
    if (engine.name() === 'chromium') {
      const adminCtx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
      const ap = await adminCtx.newPage();
      await ap.goto(`${base}/admin/login`, { waitUntil: 'networkidle' });
      await ap.locator('#email').fill(adminEmail);
      await ap.locator('#password').fill(adminPassword);
      await ap.getByRole('button', { name: 'Masuk sebagai admin' }).click();
      await ap.waitForURL(u => u.pathname.startsWith('/admin') && u.pathname !== '/admin/login');
      await ap.goto(`${base}/admin/members?status=pending`, { waitUntil: 'networkidle' });
      await ap.locator('table a[href*="/admin/members/applications/"]').first().click();
      await ap.waitForURL(u => u.pathname.includes('/admin/members/applications/'));
      await ap.getByRole('heading', { name: 'Bukti pembayaran Rp 15.000' }).waitFor({ state: 'visible' });
      const imgOk = await ap.locator('.admin-member-proof img').evaluate(img => img.complete && img.naturalWidth > 0);
      assert.equal(imgOk, true, 'Admin proof preview image must load cleanly');
      await adminCtx.close();
    }

    assert.deepEqual(pageErrors, []);
    await ctx.close();
    resetCustomer(email);
  });
}
