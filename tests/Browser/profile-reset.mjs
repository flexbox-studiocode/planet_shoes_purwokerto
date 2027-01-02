import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import { chromium, firefox, webkit } from 'playwright';

for (const engine of [chromium, firefox, webkit]) {
  test('Batal restores the profile and discards the current password in ' + engine.name(), async t => {
    const browser = await engine.launch().catch(error => {
      if (engine !== chromium || !error.message.includes("Executable doesn't exist")) throw error;
      return chromium.launch({ channel: 'chrome' });
    });
    t.after(() => browser.close());
    const page = await browser.newPage();
    const origin = 'https://profile.example.test';
    await page.route('**/*', async route => {
      const url = new URL(route.request().url());
      if (url.origin !== origin) return route.abort();
      if (url.pathname === '/') {
        return route.fulfill({ contentType: 'text/html', body: `<main data-account-hub>
          <form data-profile-form>
            <input id="profile-email" name="email" value="original@example.test">
            <input type="password" name="current_password" autocomplete="current-password">
            <button type="button" data-profile-reset>Batal</button>
          </form>
        </main>
        <script type="module">
          import { initAccountHub } from './account-hub.js';
          initAccountHub();
        </script>` });
      }
      const profileModules = ['/account-hub.js', '/language.js', '/date-picker.js', '/map-picker.js', '/map-adapter.js'];
      if (!profileModules.includes(url.pathname)) return route.abort();
      const body = await readFile(new URL('../../resources/js' + url.pathname, import.meta.url));
      return route.fulfill({ contentType: 'text/javascript', body });
    });
    await page.goto(origin);
    await page.locator('[data-account-hub][data-hub-ready="true"]').waitFor();
    const email = page.locator('#profile-email');
    const password = page.locator('[name="current_password"]');
    await email.fill('edited@example.test');
    await password.fill('Dummy input only');
    await page.getByRole('button', { name: 'Batal' }).click();
    assert.equal(await email.inputValue(), 'original@example.test');
    assert.equal(await password.evaluate(input => input.value.length), 0);
  });
}
