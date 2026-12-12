import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import { additionalBrandLogos } from '../../resources/js/brand-logos.js';
import { brandNames } from '../../resources/js/taxonomy.js';

test('additional logos belong to known brands and match their recorded original downloads', async () => {
  const records = JSON.parse(await readFile(new URL('../Fixtures/brand-logo-sources.json', import.meta.url), 'utf8'));
  assert.equal(Object.keys(additionalBrandLogos).length, records.length);
  for (const record of records) {
    assert.ok(brandNames.includes(record.name), record.name);
    assert.equal(additionalBrandLogos[record.name], record.file);
    assert.match(record.file, /^[a-f0-9]{16}\.(svg|png|webp)$/);
    assert.equal(new URL(record.source).protocol, 'https:');
    const bytes = await readFile(new URL('../../public/assets/' + record.file, import.meta.url));
    assert.ok(bytes.length > 100, record.name);
    assert.equal(createHash('sha256').update(bytes).digest('hex'), record.sha256);
    if (record.file.endsWith('.webp')) {
      assert.equal(bytes.toString('ascii', 0, 4), 'RIFF');
      assert.equal(bytes.toString('ascii', 8, 12), 'WEBP');
    } else if (record.file.endsWith('.svg')) {
      assert.match(bytes.toString(), /<svg\b/);
      assert.doesNotMatch(bytes.toString(), /<script|<foreignObject|\bonload\s*=/i);
    }
  }
});
