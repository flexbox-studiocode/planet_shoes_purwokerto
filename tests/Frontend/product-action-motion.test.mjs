import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));
const interactionsPath = path.join(root, 'resources/css/interactions.css');

test('product card action buttons define tactile hover, focus-visible, and active styles for both variants', async () => {
  const css = await readFile(interactionsPath, 'utf8');
  const sectionStart = css.indexOf('/* Tactile hover, focus, and press animations for product card action buttons. */');
  assert.ok(sectionStart >= 0, 'Missing product action button motion section in interactions.css');
  const section = css.slice(sectionStart);

  // Base clipping container strictly on button:not(:disabled) and disabled sheen suppression
  assert.match(section, /\.product-actions \.button:not\(:disabled\)\{position:relative;overflow:hidden;isolation:isolate;cursor:pointer\}/);
  assert.match(section, /\.product-actions \.button:disabled::after\{display:none\}/);

  // Focus-visible and hover visual styles for yellow (default) and dark variants
  assert.match(section, /\.product-actions \.button:not\(\.dark\):not\(:disabled\):focus-visible\{[^}]*box-shadow:0 3px 0 #171717/);
  assert.match(section, /\.product-actions \.button\.dark:not\(:disabled\):focus-visible\{[^}]*box-shadow:0 3px 0 var\(--yellow\)/);
  assert.match(section, /\.product-actions \.button\.dark:not\(:disabled\):focus-visible \.button-icon\{color:var\(--yellow\)\}/);

  assert.match(section, /\.product-actions \.button:not\(\.dark\):not\(:disabled\):hover\{[^}]*box-shadow:0 3px 0 #171717/);
  assert.match(section, /\.product-actions \.button\.dark:not\(:disabled\):hover\{[^}]*box-shadow:0 3px 0 var\(--yellow\)/);
  assert.match(section, /\.product-actions \.button\.dark:not\(:disabled\):hover \.button-icon\{color:var\(--yellow\)\}/);

  // Active shadow feedback for both variants
  assert.match(section, /\.product-actions \.button:not\(\.dark\):active:not\(:disabled\)\{box-shadow:0 1px 0 #171717/);
  assert.match(section, /\.product-actions \.button\.dark:active:not\(:disabled\)\{box-shadow:0 1px 0 var\(--yellow\)/);

  // No transition: all anywhere in the added section
  assert.doesNotMatch(section, /transition\s*:\s*all\b/i);
});

test('product card action button transforms and sheen are gated behind reduced-motion and press overrides hover', async () => {
  const css = await readFile(interactionsPath, 'utf8');
  const sectionStart = css.indexOf('/* Tactile hover, focus, and press animations for product card action buttons. */');
  assert.ok(sectionStart >= 0, 'Missing product action button motion section in interactions.css');
  const section = css.slice(sectionStart);

  // Motion rules gated behind prefers-reduced-motion:no-preference
  assert.match(section, /@media\(prefers-reduced-motion:no-preference\)\{[\s\S]*?\.product-actions \.button:not\(:disabled\)::after\{[\s\S]*?skewX\(-22deg\)/);
  assert.match(section, /\.product-actions \.button:not\(:disabled\):hover\{transform:translateY\(-2px\)\}/);
  assert.match(section, /\.product-actions \.button:not\(:disabled\):focus-visible\{transform:translateY\(-2px\)\}/);
  assert.match(section, /\.product-actions \.button:not\(\.dark\):not\(:disabled\):hover \.button-plus\{transform:rotate\(90deg\) scale\(1\.22\)\}/);
  assert.match(section, /\.product-actions \.button\.dark:not\(:disabled\):hover \.button-icon\{transform:translateX\(2px\) rotate\(-8deg\) scale\(1\.1\)\}/);

  // Active press transform must appear after the hover lift so pressing while hovered snaps down
  const hoverLiftIdx = section.indexOf('.product-actions .button:not(:disabled):hover{transform:translateY(-2px)}');
  const activePressIdx = section.indexOf('.product-actions .button:active:not(:disabled){transform:translateY(1px) scale(.97)}');
  assert.ok(hoverLiftIdx > -1, 'Missing hover translateY(-2px) rule');
  assert.ok(activePressIdx > hoverLiftIdx, 'Active press transform must follow hover lift rule to override it');
});
