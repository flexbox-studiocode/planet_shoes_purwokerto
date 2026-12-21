import assert from 'node:assert/strict';
import http from 'node:http';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const base = process.env.STOREFRONT_PERF_URL;
const sitemapBase = process.env.STOREFRONT_QA_URL || base;
const output = process.env.STOREFRONT_QA_OUTPUT;
const moduleRoot = process.env.LIGHTHOUSE_MODULE_ROOT;
const chromePath = process.env.CHROME_PATH;
assert(base && output && moduleRoot && chromePath, 'Set STOREFRONT_PERF_URL, STOREFRONT_QA_OUTPUT, LIGHTHOUSE_MODULE_ROOT and CHROME_PATH.');
for (const url of [base, sitemapBase]) assert(['127.0.0.1', 'localhost'].includes(new URL(url).hostname), 'Use only an isolated local QA server.');
const { default: lighthouse } = await import(pathToFileURL(path.join(moduleRoot, 'lighthouse/core/index.js')).href);
const { launch } = await import(pathToFileURL(path.join(moduleRoot, 'chrome-launcher/dist/index.js')).href);
await mkdir(output, { recursive: true });

const official = 'https://planetshoes.id';
function sitemap() {
  return new Promise((resolve, reject) => {
    const request = http.get(sitemapBase + '/sitemap.xml', { headers: { Host: 'planetshoes.id' } }, response => {
      assert.equal(response.statusCode, 200);
      const chunks = [];
      response.on('data', chunk => chunks.push(chunk));
      response.on('end', () => resolve(Buffer.concat(chunks).toString('utf8')));
      response.on('error', reject);
    });
    request.on('error', reject);
  });
}

let targets;
if (process.env.STOREFRONT_PERF_TARGETS) {
  targets = JSON.parse(await readFile(process.env.STOREFRONT_PERF_TARGETS, 'utf8'));
} else {
  const xml = await sitemap();
  const routes = Array.from(xml.matchAll(/<loc>([^<]+)<\/loc>/g), match => match[1].replaceAll('&amp;', '&').slice(official.length));
  assert(routes.length > 0, 'Sitemap must contain real public URLs.');
  targets = [...new Set([...routes, '/pengaduan', '/keranjang', '/masuk', '/daftar', '/akun/lupa-kata-sandi', '/checkout/masuk', '/kegiatan/sunday-5k-run'])].map(route => ({ route }));
}
const results = [];
const desktopConfig = process.env.LIGHTHOUSE_FORM_FACTOR === 'desktop'
  ? {
      extends: 'lighthouse:default',
      settings: {
        formFactor: 'desktop',
        screenEmulation: { mobile: false, width: 1350, height: 940, deviceScaleFactor: 1, disabled: false },
        throttling: { rttMs: 40, throughputKbps: 10240, cpuSlowdownMultiplier: 1 },
      },
    }
  : undefined;
for (const [index, target] of targets.entries()) {
  assert(target.route.startsWith('/') && !target.route.startsWith('//'), 'Target must be local');
  const chrome = await launch({ chromePath, chromeFlags: ['--headless', '--disable-gpu', '--no-sandbox'] });
  try {
    const flags = { port: chrome.port, logLevel: 'error', output: 'json', onlyCategories: ['performance'], maxWaitForLoad: 30000, throttlingMethod: 'simulate', disableStorageReset: false };
    if (target.headersFile) flags.extraHeaders = JSON.parse(await readFile(target.headersFile, 'utf8'));
    const result = await lighthouse(base + target.route, flags, desktopConfig);
    const lhr = result.lhr;
    const audit = lhr.audits;
    const row = {
      route: target.label ?? target.route,
      finalUrl: target.private ? target.label : lhr.finalDisplayedUrl,
      status: lhr.runtimeError ? 'ERROR' : 'MEASURED',
      score: Math.round(lhr.categories.performance.score * 100),
      lcpMs: Math.round(audit['largest-contentful-paint'].numericValue),
      cls: audit['cumulative-layout-shift'].numericValue,
      tbtMs: Math.round(audit['total-blocking-time'].numericValue),
      fcpMs: Math.round(audit['first-contentful-paint'].numericValue),
      serverResponseMs: Math.round(audit['server-response-time']?.numericValue ?? 0),
      ...(lhr.runtimeError ? { error: lhr.runtimeError.message } : {}),
    };
    if (new URL(lhr.finalDisplayedUrl).pathname !== new URL(base + target.route).pathname) row.status = 'REDIRECTED';
    results.push(row);
    await writeFile(path.join(output, `lighthouse-${String(index + 1).padStart(2, '0')}.json`), JSON.stringify(lhr));
    console.log(`${index + 1}/${targets.length} ${row.route}: ${row.score} (${row.status}), LCP ${row.lcpMs}ms, CLS ${row.cls}, TBT ${row.tbtMs}ms`);
  } catch (error) {
    results.push({ route: target.label ?? target.route, status: 'ERROR', error: error.message });
    console.error(target.label ?? target.route, error.message);
  } finally {
    await chrome.kill();
    await writeFile(path.join(output, 'summary.json'), JSON.stringify(results, null, 2));
  }
}
const failures = results.filter(result => result.status !== 'MEASURED' || result.score < 90);
console.log(`${results.length - failures.length}/${targets.length} pages measured at Lighthouse 90+.`);
if (failures.length) process.exitCode = 1;
