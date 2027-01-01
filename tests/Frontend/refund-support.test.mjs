import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { handlePreviewRequest } from '../../scripts/preview.mjs';
import { translate } from '../../resources/js/language.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

async function request(url) {
  const result = { status: 200, headers: {}, body: '' };
  await handlePreviewRequest({ url, method: 'GET' }, {
    setHeader(name, value) { result.headers[name.toLowerCase()] = value; },
    writeHead(status, headers = {}) {
      result.status = status;
      for (const [name, value] of Object.entries(headers)) this.setHeader(name, value);
    },
    end(chunk) { result.body = chunk === undefined ? '' : chunk.toString(); },
  });
  return result;
}

test('/pengaduan includes manual refund topic and WhatsApp reply guidance', async () => {
  const res = await request('/pengaduan');
  assert.equal(res.status, 200);
  assert.match(res.body, /Pengembalian dana \(Refund\) &amp; retur/);
  assert.match(res.body, /membalas melalui WhatsApp/);
  assert.match(res.body, /href="https:\/\/wa\.me\/628981103354"/);
});

test('/kontak keeps refund support and /kebijakan-retur shows return instructions', async () => {
  const [contact, returns, footer, header] = await Promise.all([
    request('/kontak'),
    request('/kebijakan-retur'),
    readFile(path.join(root, 'resources/views/partials/footer.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/partials/header.blade.php'), 'utf8'),
  ]);

  assert.equal(contact.status, 200);
  assert.match(contact.body, /Pesanan, retur, atau refund\?/);
  assert.match(contact.body, /tidak memakai menu refund terpisah/);
  assert.match(contact.body, /href="\/pengaduan\?topik=refund"/);

  assert.equal(returns.status, 200);
  assert.match(returns.body, /<h1>Informasi Return<\/h1>/);
  assert.match(returns.body, /href="https:\/\/wa\.me\/628981103354"/);
  assert.match(returns.body, /Return berlaku hanya dalam waktu 3 hari saja/);
  assert.doesNotMatch(returns.body, /Pembatalan dan pengembalian dana/);

  assert.doesNotMatch(header, /href="\/refund"/i);
  assert.doesNotMatch(footer, /href="\/refund"/i);
});

test('storefront preselects refund topic when ?topik=refund is provided and order detail links to it', async () => {
  const [storefrontJs, orderDetail, ticketEditor] = await Promise.all([
    readFile(path.join(root, 'resources/js/storefront.js'), 'utf8'),
    readFile(path.join(root, 'resources/views/orders/detail.blade.php'), 'utf8'),
    readFile(path.join(root, 'resources/views/admin/operations/ticket-editor.blade.php'), 'utf8'),
  ]);

  assert.match(storefrontJs, /params\.get\('topik'\)/);
  assert.match(storefrontJs, /=== 'refund'/);
  assert.match(orderDetail, /topik=refund/);
  assert.match(orderDetail, /Bantuan pesanan &amp; refund/);
  assert.match(ticketEditor, /customerWhatsAppUrl\(\)/);
  assert.match(ticketEditor, /Balas via WhatsApp/);

  assert.equal(translate('Pengembalian dana (Refund) & retur', 'en'), 'Refund & return request');
  assert.equal(translate('Bantuan pesanan & refund', 'en'), 'Order & refund support');
});
