import assert from 'node:assert/strict';
import http from 'node:http';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { chromium } from 'playwright';

const backend = new URL(process.env.STOREFRONT_QA_URL);
assert.equal(backend.hostname, '127.0.0.1', 'Use the isolated Laravel fixture on loopback');
const output = process.env.STOREFRONT_QA_OUTPUT;
const moduleRoot = process.env.SEO_LIGHTHOUSE_MODULES;
const port = Number(process.env.SEO_LIGHTHOUSE_PROXY_PORT ?? '8242');
assert(output && moduleRoot && Number.isInteger(port), 'Set SEO audit paths and port');
const { default: lighthouse } = await import(pathToFileURL(path.join(moduleRoot, 'lighthouse/core/index.js')));
const { launch } = await import(pathToFileURL(path.join(moduleRoot, 'chrome-launcher/dist/index.js')));
const crawl = JSON.parse(await readFile(path.join(output, 'seo-crawl.json'), 'utf8'));
assert(!crawl.errors.length, 'The HTTP SEO audit must pass first');
const outputDir = path.join(output, 'lighthouse');
await mkdir(outputDir, { recursive: true });

const representativeTypes = [
  route => route === '/',
  route => route === '/kategori',
  route => route === '/brand',
  route => route === '/cabang',
  route => route === '/katalog',
  route => route.startsWith('/katalog?category='),
  route => route === '/katalog?page=2',
  route => route.startsWith('/produk/') && !route.includes('?'),
  route => route.startsWith('/produk/') && route.includes('?cabang='),
  route => route.startsWith('/kebijakan-'),
  route => route.startsWith('/kegiatan/'),
  route => route.startsWith('/sertifikat/'),
];
const allRoutes = crawl.pages.map(page => page.route);
const routes = process.argv.includes('--sample')
  ? [...new Set(representativeTypes.map(matches => allRoutes.find(matches)).filter(Boolean))]
  : allRoutes;
assert(routes.length > 0 && routes.every(route => route.startsWith('/') && !route.startsWith('//')));
const origin = 'http://127.0.0.1:' + port;
const proxy = http.createServer((request, response) => {
  const upstream = http.request({
    hostname: backend.hostname, port: backend.port, method: request.method, path: request.url,
    headers: { ...request.headers, host: 'planetshoes.id' },
  }, upstreamResponse => {
    response.writeHead(upstreamResponse.statusCode, upstreamResponse.headers);
    upstreamResponse.pipe(response);
  });
  upstream.setTimeout(15000, () => upstream.destroy());
  upstream.on('error', () => { response.writeHead(502); response.end(); });
  request.pipe(upstream);
});
await new Promise((resolve, reject) => {
  proxy.once('error', reject);
  proxy.listen(port, '127.0.0.1', resolve);
});

const results = [];
try {
  const chrome = await launch({
    chromePath: process.env.CHROMIUM_EXE || chromium.executablePath(),
    chromeFlags: [
      '--headless=new', '--disable-gpu', '--no-sandbox',
      '--host-resolver-rules=EXCLUDE 127.0.0.1, EXCLUDE localhost, MAP * ~NOTFOUND',
    ],
  });
  try {
    const browser = await chromium.connectOverCDP('http://127.0.0.1:' + chrome.port);
    const session = await browser.newBrowserCDPSession();
    for (const device of ['mobile', 'desktop']) {
      for (const [index, route] of routes.entries()) {
        for (const attempt of [1, 2]) {
          await session.send('Storage.clearCookies');
          const { lhr, report } = await lighthouse(origin + route, {
            port: chrome.port, logLevel: 'error', output: 'json',
            onlyCategories: ['seo'], maxWaitForLoad: 20000,
            pauseAfterLoadMs: 0, networkQuietThresholdMs: 150, cpuQuietThresholdMs: 150,
            ...(device === 'desktop' ? { preset: 'desktop' } : {}),
          });
          const score = lhr.categories.seo.score;
          const failed = lhr.categories.seo.auditRefs.filter(({ id }) => lhr.audits[id].score === 0).map(({ id }) => id);
          const validDocument = new URL(lhr.finalDisplayedUrl).href === new URL(origin + route).href;
          const row = { device, route, attempt, score: score === null ? null : Math.round(score * 100), failed, error: lhr.runtimeError?.code ?? null, validDocument };
          results.push(row);
          await writeFile(path.join(outputDir, `${device}-${index + 1}-${attempt}.json`), report);
          if (!(lhr.runtimeError || (failed.length === 1 && failed[0] === 'robots-txt'))) break;
        }
      }
    }
  } finally {
    await chrome.kill();
  }
} finally {
  proxy.close();
  await writeFile(path.join(outputDir, 'summary.json'), JSON.stringify(results, null, 2));
}
const last = new Map(results.map(row => [row.device + ' ' + row.route, row]));
assert.equal(last.size, routes.length * 2);
assert.deepEqual([...last.values()].filter(row => row.score !== 100 || row.error || !row.validDocument), []);
console.log(`Lighthouse SEO 100 on ${routes.length} fixture URLs in each device profile.`);
