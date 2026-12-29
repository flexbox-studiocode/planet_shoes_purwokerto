import test from 'node:test';
import assert from 'node:assert/strict';
import { chromium, firefox, webkit } from 'playwright';

const base = process.env.CHECKOUT_QA_URL || 'http://127.0.0.1:8828';
const email = process.env.CHECKOUT_QA_EMAIL || 'browser-customer@qa.test';
const password = process.env.CHECKOUT_QA_PASSWORD || 'qa-password';

async function loginCustomer(page) {
  await page.goto(`${base}/masuk`, { waitUntil: 'networkidle' });
  await page.locator('#account-email').fill(email);
  await page.locator('#account-password').fill(password);
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await page.waitForURL(u => u.pathname.startsWith('/akun'));
}

const VIEWPORTS = [
  [360, 800],
  [390, 844],
  [430, 932],
  [768, 1024],
  [1280, 900],
];

async function addFirstAvailableProduct(page) {
  await page.goto(`${base}/katalog`, { waitUntil: 'networkidle' });
  const productLinks = await page.locator('a[href*="/produk/"]').evaluateAll(els =>
    [...new Set(els.map(a => a.getAttribute('href')).filter(Boolean))]
  );
  assert.ok(productLinks.length > 0, 'Catalog must expose at least one product link');

  for (const href of productLinks.slice(0, 10)) {
    const url = href.startsWith('http') ? href : `${base}${href}`;
    await page.goto(url, { waitUntil: 'networkidle' });
    const enabledSize = page.locator('.size-buttons label').filter({ has: page.locator('input:not([disabled])') }).first();
    if (await enabledSize.count()) {
      await enabledSize.click();
      await Promise.all([
        page.waitForResponse(r => r.url().includes('/keranjang/items') && r.request().method() === 'POST' && r.status() < 400),
        page.getByRole('button', { name: 'Tambah ke keranjang' }).click(),
      ]);
      await page.waitForFunction(() => Number(document.getElementById('cart-count')?.textContent || '0') > 0);
      return;
    }
  }
  throw new Error('No in-stock product found in first 10 catalog links');
}

async function fillRegionSelects(page) {
  await page.waitForFunction(() => {
    const sel = document.querySelector('[data-region-select="province"]');
    return sel && !sel.disabled && sel.options.length > 1;
  });
  await page.locator('[data-region-select="province"]').selectOption({ index: 1 });
  await page.waitForFunction(() => {
    const sel = document.querySelector('[data-region-select="city"]');
    return sel && !sel.disabled && sel.options.length > 1;
  });
  await page.locator('[data-region-select="city"]').selectOption({ index: 1 });
  await page.waitForFunction(() => {
    const sel = document.querySelector('[data-region-select="district"]');
    return sel && !sel.disabled && sel.options.length > 1;
  });
  await page.locator('[data-region-select="district"]').selectOption({ index: 1 });
  await page.waitForFunction(() => {
    const sel = document.querySelector('[data-region-select="village"]');
    return sel && !sel.disabled && sel.options.length > 1;
  });
  await page.locator('[data-region-select="village"]').selectOption({ index: 1 });
}

for (const engine of [chromium, firefox, webkit]) {
  test(`${engine.name()}: checkout renders terms and submit button below total across viewports and submits cleanly`, { timeout: 120_000 }, async t => {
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

    await loginCustomer(page);
    await addFirstAvailableProduct(page);
    await page.goto(`${base}/checkout`, { waitUntil: 'networkidle' });
    await page.locator('#checkout-form').waitFor({ state: 'visible' });

    for (const [width, height] of VIEWPORTS) {
      await page.setViewportSize({ width, height });
      await page.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))));

      const check = await page.evaluate(() => {
        const overflow = document.documentElement.scrollWidth - window.innerWidth;
        const summary = document.querySelector('.cart-summary.section-one-checkout-summary');
        const total = document.getElementById('checkout-estimate');
        const terms = document.querySelector('#checkout-form input[name="terms"]');
        const submit = document.querySelector('#checkout-form button[type="submit"]');
        if (!summary || !total || !terms || !submit) {
          return { ok: false, reason: 'missing checkout summary elements' };
        }
        const totalRect = total.getBoundingClientRect();
        const termsRect = terms.getBoundingClientRect();
        const submitRect = submit.getBoundingClientRect();
        return {
          ok: true,
          overflow,
          termsInSummary: summary.contains(terms),
          submitInSummary: summary.contains(submit),
          termsBelowTotal: termsRect.top >= totalRect.bottom - 1,
          submitBelowTerms: submitRect.top >= termsRect.bottom - 1,
          submitBelowTotal: submitRect.top > totalRect.bottom,
          termsW: termsRect.width,
          termsH: termsRect.height,
          totalBottom: totalRect.bottom,
          termsTop: termsRect.top,
          submitTop: submitRect.top,
        };
      });

      assert.equal(check.ok, true, `${engine.name()} ${width}x${height}: ${check.reason}`);
      assert.ok(check.overflow <= 0, `${engine.name()} overflows by ${check.overflow}px at ${width}x${height}`);
      assert.equal(check.termsInSummary, true, `${engine.name()} terms must be inside .cart-summary at ${width}x${height}`);
      assert.equal(check.submitInSummary, true, `${engine.name()} submit must be inside .cart-summary at ${width}x${height}`);
      assert.equal(check.termsBelowTotal, true, `${engine.name()} terms (${check.termsTop}) must be below total (${check.totalBottom}) at ${width}x${height}`);
      assert.equal(check.submitBelowTerms, true, `${engine.name()} submit (${check.submitTop}) must be below terms (${check.termsTop}) at ${width}x${height}`);
      assert.equal(check.submitBelowTotal, true, `${engine.name()} submit (${check.submitTop}) must be below total (${check.totalBottom}) at ${width}x${height}`);
      assert.ok(check.termsW >= 14 && check.termsW <= 20 && check.termsH >= 14 && check.termsH <= 20, `${engine.name()} checkbox distorted (${check.termsW}x${check.termsH}) at ${width}x${height}`);
    }

    await page.setViewportSize({ width: 390, height: 844 });
    const otherAddress = page.locator('[data-address-card="other"]');
    if (await otherAddress.count() > 0) {
      await otherAddress.click();
    }
    await page.locator('[name="recipient_name"]').fill('Penerima QA');
    await page.locator('[name="recipient_phone"]').fill('081234567890');
    await page.locator('[name="address"]').fill('Jl. Jenderal Soedirman No. 10');
    await fillRegionSelects(page);
    await page.locator('[name="postal_code"]').fill('53111');
    const shippingAction = page.locator('#calculate-shipping');
    assert.equal(await page.locator('.checkout-shipping-toolbar button:visible').count(), 1);
    assert.equal(await page.locator('#checkout-total-label').innerText(), 'Total sementara');
    await shippingAction.click();
    const rateRadio = page.locator('.instant-card input[type="radio"], .service-badge input[type="radio"], #shipping-rates input[type="radio"]').first();
    await rateRadio.waitFor({ state: 'visible' });
    assert.equal(await shippingAction.innerText(), 'Perbarui ongkir');
    await rateRadio.check();
    assert.equal(await page.locator('#checkout-total-label').innerText(), 'Total');
    assert.equal(await page.locator('#shipping-hint').isVisible(), false);

    const submitBtn = page.getByRole('button', { name: 'Lanjut ke pembayaran' });
    await page.waitForFunction(() => {
      const btn = document.querySelector('#checkout-form button[type="submit"]');
      return btn && !btn.disabled;
    });
    assert.equal(await submitBtn.isEnabled(), true, 'Submit button must enable once shipping rate is selected');

    await page.locator('#checkout-form input[name="terms"]').check();
    await submitBtn.click();
    await page.waitForURL('**/pesanan/**');
    await page.getByRole('heading', { name: 'Pilih pembayaran' }).waitFor({ state: 'visible' });

    assert.deepEqual(pageErrors, []);
    await ctx.close();
  });
}
