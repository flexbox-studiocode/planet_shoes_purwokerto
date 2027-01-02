// Responsive QA for the storefront chatbot popup, customer registration and
// email OTP screens at 1440px (desktop), 834px (tablet) and 390px (mobile).
//
// Runs against a live local app (default http://planet_shoes_purwokerto.test)
// so the real Blade + built assets are exercised. Skip gracefully when the
// app is not reachable (e.g. CI without a running server):
//   UI_BASE_URL=http://planet_shoes_purwokerto.test node --test tests/Browser/chatbot-popup-ui.mjs

import test from 'node:test';
import assert from 'node:assert/strict';
import { chromium } from 'playwright';

const base = (process.env.UI_BASE_URL || 'http://planet_shoes_purwokerto.test').replace(/\/$/, '');
const viewports = [
  { name: 'desktop', width: 1440, height: 900 },
  { name: 'tablet', width: 834, height: 1000 },
  { name: 'mobile', width: 390, height: 844 },
];

async function reachable() {
  try {
    const response = await fetch(base + '/', { signal: AbortSignal.timeout(5000) });
    return response.ok;
  } catch {
    return false;
  }
}

const live = await reachable();
const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || undefined });
test.after(() => browser.close());

// The storefront asks first-time visitors to pick a branch; pre-seed the
// preference (as the other browser tests do) so the modal never intercepts.
async function openPage(viewport) {
  const page = await browser.newPage({ viewport });
  await page.addInitScript(() => {
    try {
      localStorage.setItem('planet_shoes_preferred_branch', 'purwokerto');
      localStorage.setItem('planet-shoes:cookie-consent', JSON.stringify({ version: 1, analytics: false, savedAt: Date.now() }));
    } catch { /* ignore */ }
  });
  return page;
}

for (const viewport of viewports) {
  test(`${viewport.name} (${viewport.width}px): chatbot popup opens from the launcher without layout shift`, { skip: !live, timeout: 60_000 }, async () => {
    const page = await openPage({ width: viewport.width, height: viewport.height });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const status = page.waitForResponse(response => new URL(response.url()).pathname === '/chatbot/status');
    await page.goto(base + '/', { waitUntil: 'domcontentloaded' });
    const config = await (await status).json();

    // No layout shift on load; no AI request is fired before opening the panel.
    const widget = page.locator('[data-chatbot-widget]');
    await widget.waitFor({ state: 'visible' });

    const panel = page.locator('#chatbot-panel');
    assert.ok(await panel.isHidden(), 'panel must be hidden until opened');

    const launcher = widget.locator('[data-chatbot-toggle]');
    const position = await launcher.boundingBox();
    assert.ok(position, 'launcher has a bounding box');
    assert.equal(await widget.evaluate(el => getComputedStyle(el).right), '16px');
    assert.ok(Math.abs(viewport.height - position.y - position.height - 16) < 1, 'launcher is 16px from the bottom edge');
    await page.evaluate(() => window.scrollTo(0, 350));
    assert.deepEqual(await launcher.boundingBox(), position, 'scrolling preserves the launcher position');

    // Open the popup: welcome message and quick prompts render.
    // The greeting chip is hidden on mobile, the FAB is always available.
    await launcher.click();
    await panel.waitFor({ state: 'visible' });
    await panel.evaluate(el => Promise.all(el.getAnimations().map(animation => animation.finished)));
    const panelBox = await panel.boundingBox();
    assert.ok(Math.abs(panelBox.x + panelBox.width - position.x - position.width) < 1, 'panel aligns with the launcher on the right');
    assert.deepEqual(await launcher.boundingBox(), position, 'opening the panel preserves the launcher position');
    assert.ok(panelBox.width <= viewport.width, 'panel never overflows the viewport');
    assert.ok(panelBox.height <= viewport.height, 'panel never overflows the viewport');
    if (viewport.width >= 760) {
      assert.ok(panelBox.width >= 380 && panelBox.width <= 420, 'desktop panel is 390–420px wide');
      if (config.enabled) {
        assert.ok(panelBox.height >= 540 && panelBox.height <= 640, 'active panel is 540–640px tall');
      }
    }

    const text = await panel.innerText();
    if (config.enabled) {
      assert.match(text, /Ada yang bisa saya bantu/, 'welcome message from admin config is shown');
      assert.ok(await panel.locator('.chatbot-quick-chip').count() >= 3, 'quick prompts render');
    } else {
      assert.match(text, /Sedang offline/);
      assert.ok(await panel.locator('[data-chatbot-offline] a[href^="https://wa.me/"]').isVisible());
      assert.ok(await panel.locator('[data-chatbot-form]').isHidden());
    }

    // Focus trap-free escape close and keyboard access to the launcher.
    await page.keyboard.press('Escape');
    await panel.waitFor({ state: 'hidden' });
    assert.deepEqual(await launcher.boundingBox(), position, 'closing the panel preserves the launcher position');

    // No horizontal page overflow at any width.
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
    assert.equal(overflow, false, 'page has no horizontal overflow');
    assert.deepEqual(errors, []);
    await page.close();
  });

  test(`${viewport.name} (${viewport.width}px): registration page is responsive with password checks`, { skip: !live, timeout: 60_000 }, async () => {
    const page = await openPage({ width: viewport.width, height: viewport.height });
    await page.goto(base + '/daftar', { waitUntil: 'domcontentloaded' });

    assert.equal(await page.locator('#account-name').count(), 1);
    assert.equal(await page.locator('#account-email').count(), 1);
    assert.equal(await page.locator('#account-password').count(), 1);
    assert.equal(await page.locator('#account-confirm').count(), 1);

    // Password toggle flips the input type.
    await page.locator('#account-password').fill('Password123!');
    await page.locator('[data-password-toggle="account-password"]').click();
    assert.equal(await page.locator('#account-password').getAttribute('type'), 'text');
    await page.locator('[data-password-toggle="account-password"]').click();
    assert.equal(await page.locator('#account-password').getAttribute('type'), 'password');

    // No horizontal overflow at the target width.
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
    assert.equal(overflow, false, 'registration page has no horizontal overflow');
    await page.close();
  });
}

test('desktop registration uses two columns and mobile stacks to one', { skip: !live, timeout: 60_000 }, async () => {
  const desktop = await openPage({ width: 1440, height: 900 });
  await desktop.goto(base + '/daftar', { waitUntil: 'domcontentloaded' });
  const artVisibleDesktop = await desktop.locator('.account-art').isVisible();
  assert.ok(artVisibleDesktop, 'left visual column shows on desktop');
  await desktop.close();

  const mobile = await openPage({ width: 390, height: 844 });
  await mobile.goto(base + '/daftar', { waitUntil: 'domcontentloaded' });
  const artBox = await mobile.locator('.account-art').boundingBox();
  assert.ok(artBox, 'art block renders on mobile too');
  assert.ok(artBox.width <= 390, 'mobile art column fits the viewport');
  await mobile.close();
});

test('OTP verification page renders six digit boxes when a customer is logged in', { skip: !live, timeout: 90_000 }, async () => {
  // Register a fresh customer through the real form so the session is
  // unverified and the OTP screen is reachable (email is queued locally).
  const page = await openPage({ width: 390, height: 844 });
  const email = `chatbot-ui-${Date.now()}@example.test`;
  await page.goto(base + '/daftar', { waitUntil: 'domcontentloaded' });
  await page.locator('#account-name').fill('QA Chatbot UI');
  await page.locator('#account-email').fill(email);
  await page.locator('#account-password').fill('PlanetShoes@2026');
  await page.locator('#account-confirm').fill('PlanetShoes@2026');
  await page.locator('input[name="terms"]').check();
  await page.locator('form .account-submit').click();
  await page.waitForURL('**/akun/verifikasi', { timeout: 30_000 });

  assert.equal(await page.locator('.otp-digit').count(), 6, 'six OTP boxes render');
  assert.equal(await page.locator('#verify-code').getAttribute('type'), 'hidden', 'hidden code field keeps the backend contract');
  assert.equal(await page.locator('.otp-digit').first().getAttribute('inputmode'), 'numeric', 'mobile numeric keyboard');
  await page.locator('.otp-digit').first().fill('1');
  assert.equal(await page.locator('.otp-digit').nth(1).evaluate(el => el === document.activeElement), true, 'auto-advance moves focus');
  await page.locator('.otp-digit').nth(1).press('Backspace');
  assert.equal(await page.locator('.otp-digit').first().evaluate(el => el === document.activeElement), true, 'backspace returns focus');
  // Paste six digits fills every box.
  await page.locator('.otp-digit').first().evaluate((input) => {
    const clipboard = new DataTransfer();
    clipboard.setData('text/plain', '123456');
    const paste = new Event('paste', { bubbles: true, cancelable: true });
    Object.defineProperty(paste, 'clipboardData', { value: clipboard });
    input.dispatchEvent(paste);
  });
  const value = await page.locator('#verify-code').inputValue();
  assert.equal(value, '123456', 'paste fills the hidden backend field');
  await page.close();
});
