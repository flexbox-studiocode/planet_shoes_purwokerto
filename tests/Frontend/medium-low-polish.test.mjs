import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { translate } from '../../resources/js/language.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

test('events fitting poster and fallback artwork replace plain gray card and stale 5K copy', async () => {
  const [eventsBlade, managedBlade, editorialCss, storefrontJs] = await Promise.all([
    readFile(path.join(root, 'resources/views/events.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/managed-event.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/css/editorial.css'), 'utf8'),
    readFile(path.join(root, 'resources/js/storefront.js'), 'utf8'),
  ]);

  assert.match(eventsBlade, /event-visual-fitting[\s\S]*event-texture/);
  assert.doesNotMatch(eventsBlade, /event-visual-fitting[\s\S]*>5K</);
  assert.match(eventsBlade, /CEK UKURAN/);
  assert.match(eventsBlade, /KONSULTASI FIT/);
  assert.match(managedBlade, /event-visual-fallback/);
  assert.match(storefrontJs, /event-visual event-visual-fallback/);
  assert.match(editorialCss, /\.event-visual-fitting\{background:linear-gradient/);
  assert.equal(translate('CEK UKURAN', 'en'), 'SIZE CHECK');
});

test('branches, contact, and size guide pages include visual media, channel icons, and SVG diagram', async () => {
  const [branchesBlade, contactBlade, sizeguideBlade, pagesCss, sectionOneCss, sectionTwoCss] = await Promise.all([
    readFile(path.join(root, 'resources/views/branches.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/contact.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/sizeguide.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/css/pages.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/section-one.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/section-two.css'), 'utf8'),
  ]);

  assert.match(branchesBlade, /branch-card-media/);
  assert.match(branchesBlade, /branch-meta-list/);
  assert.match(pagesCss, /\.branch-card-media\{/);

  assert.match(contactBlade, /contact-channel-icon-wa/);
  assert.match(contactBlade, /contact-channel-tag/);
  assert.match(sectionOneCss, /\.contact-channel-card\s*\{/);

  assert.match(sizeguideBlade, /size-table-card/);
  assert.match(sizeguideBlade, /size-measure-diagram/);
  assert.match(sizeguideBlade, /size-steps-list/);
  assert.match(sectionTwoCss, /\.size-measure-diagram\s*\{/);
  assert.equal(translate('Respon cepat', 'en'), 'Fast response');
  assert.equal(translate('Tumit', 'en'), 'Heel');
});

test('low-priority polish replaces unicode empty icon, styles category directory chips, and modernizes dialogs', async () => {
  const [homeBlade, dialogsBlade, categoryRailJs, previewMjs, seoPhp, categoriesCss, pagesCss] = await Promise.all([
    readFile(path.join(root, 'resources/views/home.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/partials/dialogs.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/js/category-rail.js'), 'utf8'),
    readFile(path.join(root, 'scripts/preview.mjs'), 'utf8'),
    readFile(path.join(root, 'app/Services/SeoManager.php'), 'utf8'),
    readFile(path.join(root, 'resources/css/categories.css'), 'utf8'),
    readFile(path.join(root, 'resources/css/pages.css'), 'utf8'),
  ]);

  assert.doesNotMatch(homeBlade, /&#9633;/);
  assert.match(homeBlade, /catalog-placeholder-icon[\s\S]*<svg\b/);
  assert.match(dialogsBlade, /id="account-help-dialog" class="info-dialog"/);
  assert.match(dialogsBlade, /id="size-dialog" class="info-dialog size-dialog"/);
  assert.match(dialogsBlade, /size-dialog-diagram/);
  assert.match(categoryRailJs, /category-directory-count/);
  assert.match(previewMjs, /category-directory-count/);
  assert.match(seoPhp, /category-directory-count/);
  assert.match(categoriesCss, /\.category-directory-count\{/);
  assert.match(pagesCss, /dialog\.info-dialog\{/);
  assert.equal(translate('13 kategori', 'en'), '13 categories');
  assert.equal(translate('1 kategori', 'en'), '1 category');
});
