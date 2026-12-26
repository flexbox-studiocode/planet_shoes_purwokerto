import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { handlePreviewRequest } from '../../scripts/preview.mjs';
import { initRailScrollbar } from '../../resources/js/navigation.js';
import { translate } from '../../resources/js/language.js';

const root = fileURLToPath(new URL('../../', import.meta.url));

async function request(url, method = 'GET') {
  const result = { status: 200, headers: {}, body: '' };
  await handlePreviewRequest({ url, method }, {
    setHeader(name, value) { result.headers[name.toLowerCase()] = value; },
    writeHead(status, headers = {}) {
      result.status = status;
      for (const [name, value] of Object.entries(headers)) this.setHeader(name, value);
    },
    end(chunk) { result.body = chunk === undefined ? '' : chunk.toString(); },
  });
  return result;
}

function createFakeElement(tag = 'div') {
  const listeners = new Map();
  const classes = new Set();
  const styleProps = new Map();
  return {
    tagName: tag.toUpperCase(),
    hidden: false,
    disabled: false,
    value: '0',
    scrollLeft: 0,
    scrollWidth: 0,
    clientWidth: 0,
    classList: {
      add: name => classes.add(name),
      remove: name => classes.delete(name),
      contains: name => classes.has(name),
    },
    style: {
      setProperty: (k, v) => styleProps.set(k, String(v)),
      getPropertyValue: k => styleProps.get(k) || '',
    },
    addEventListener(type, fn) {
      if (!listeners.has(type)) listeners.set(type, []);
      listeners.get(type).push(fn);
    },
    dispatch(type, event = {}) {
      for (const fn of listeners.get(type) || []) fn(event);
    },
  };
}

function setupMockRail({ scrollWidth, clientWidth, reducedMotion = false }) {
  const prevBtn = createFakeElement('button');
  const nextBtn = createFakeElement('button');
  const bar = createFakeElement('div');
  bar.querySelector = selector => {
    if (selector === '[data-rail-prev]') return prevBtn;
    if (selector === '[data-rail-next]') return nextBtn;
    return null;
  };
  const scrollbar = createFakeElement('input');
  scrollbar.clientWidth = Math.max(0, clientWidth - 60);
  scrollbar.closest = selector => (selector === '[data-rail-scrollbar-bar]' ? bar : null);

  const scrollCalls = [];
  const rail = createFakeElement('div');
  rail.scrollWidth = scrollWidth;
  rail.clientWidth = clientWidth;
  rail.scrollTo = opts => {
    scrollCalls.push(opts);
    const limit = Math.max(0, rail.scrollWidth - rail.clientWidth);
    rail.scrollLeft = Math.max(0, Math.min(limit, opts.left));
    rail.dispatch('scroll');
  };

  const origMatchMedia = globalThis.matchMedia;
  const origResizeObserver = globalThis.ResizeObserver;
  const origAddEventListener = globalThis.addEventListener;
  const origRemoveEventListener = globalThis.removeEventListener;

  globalThis.matchMedia = query => ({
    matches: query.includes('prefers-reduced-motion: reduce') ? reducedMotion : false,
    addEventListener() {},
    removeEventListener() {},
  });
  globalThis.ResizeObserver = class {
    constructor(cb) { this.cb = cb; }
    observe() {}
    disconnect() {}
  };
  globalThis.addEventListener = () => {};
  globalThis.removeEventListener = () => {};

  const restore = () => {
    globalThis.matchMedia = origMatchMedia;
    globalThis.ResizeObserver = origResizeObserver;
    globalThis.addEventListener = origAddEventListener;
    globalThis.removeEventListener = origRemoveEventListener;
  };

  return { rail, scrollbar, bar, prevBtn, nextBtn, scrollCalls, restore };
}

test('/ and /kategori render flush rail scrollbar wrappers with clickable prev/next arrows', async () => {
  const home = await request('/');
  assert.equal(home.status, 200);
  for (const id of ['brand-list', 'category-grid']) {
    const scrollbarId = id === 'brand-list' ? 'brand-scrollbar' : 'category-scrollbar';
    assert.match(home.body, new RegExp(`data-rail-prev[^>]*aria-controls="${id}"`));
    assert.match(home.body, new RegExp(`<input class="rail-scrollbar" id="${scrollbarId}" type="range" min="0" max="1000" value="0"[^>]*aria-controls="${id}"`));
    assert.match(home.body, new RegExp(`data-rail-next[^>]*aria-controls="${id}"`));
  }
  assert.equal((home.body.match(/class="rail-scrollbar-bar"/g) || []).length, 2);

  const cats = await request('/kategori');
  assert.equal(cats.status, 200);
  assert.equal((cats.body.match(/class="rail-scrollbar-bar"/g) || []).length, 1);
  assert.match(cats.body, /data-rail-prev[^>]*aria-label="Geser kategori ke kiri"[^>]*aria-controls="category-grid"/);
  assert.match(cats.body, /data-rail-next[^>]*aria-label="Geser kategori ke kanan"[^>]*aria-controls="category-grid"/);
  assert.match(cats.body, /id="category-scrollbar"[^>]*aria-controls="category-grid"/);
});

test('categories.css aligns rail scrollbar flush without 32px offsets and enforces >=24px arrow targets', async () => {
  const css = await readFile(path.join(root, 'resources/css/categories.css'), 'utf8');
  assert.doesNotMatch(css, /width:calc\(100% - 64px\);height:8px;margin:0 32px/);
  assert.match(css, /\.rail-scrollbar-bar\{[^}]*width:100%;height:24px;margin:0/);
  assert.match(css, /\.rail-scrollbar-bar\[hidden\]\{display:none\}/);
  const arrowMatch = css.match(/\.rail-scrollbar-arrow\{([^}]*)\}/);
  assert.ok(arrowMatch, 'Expected .rail-scrollbar-arrow rule');
  const w = Number(arrowMatch[1].match(/(?:^|;)width:(\d+)px/)?.[1]);
  const h = Number(arrowMatch[1].match(/(?:^|;)height:(\d+)px/)?.[1]);
  assert.ok(w >= 24 && h >= 24, `Expected arrow target >= 24x24, got ${w}x${h}`);
});

test('initRailScrollbar hides bar and scrollbar when content does not overflow', () => {
  const env = setupMockRail({ scrollWidth: 800, clientWidth: 800 });
  try {
    initRailScrollbar(env.rail, env.scrollbar);
    assert.equal(env.bar.hidden, true);
    assert.equal(env.scrollbar.hidden, true);
    assert.equal(env.prevBtn.disabled, true);
    assert.equal(env.nextBtn.disabled, true);
  } finally {
    env.restore();
  }
});

test('initRailScrollbar arrow controls scroll smoothly, update disabled states, and snap cleanly to edges', () => {
  const env = setupMockRail({ scrollWidth: 2000, clientWidth: 1000, reducedMotion: false });
  try {
    initRailScrollbar(env.rail, env.scrollbar);
    assert.equal(env.bar.hidden, false);
    assert.equal(env.scrollbar.hidden, false);
    assert.equal(env.prevBtn.disabled, true);
    assert.equal(env.nextBtn.disabled, false);

    // First next click -> mid-scroll (step = 650)
    env.nextBtn.dispatch('click');
    assert.deepEqual(env.scrollCalls.at(-1), { left: 650, behavior: 'smooth' });
    assert.equal(env.prevBtn.disabled, false);
    assert.equal(env.nextBtn.disabled, false);
    assert.equal(env.scrollbar.value, '650');

    // Second next click -> clamped to end (limit = 1000)
    env.nextBtn.dispatch('click');
    assert.deepEqual(env.scrollCalls.at(-1), { left: 1000, behavior: 'smooth' });
    assert.equal(env.prevBtn.disabled, false);
    assert.equal(env.nextBtn.disabled, true);
    assert.equal(env.scrollbar.value, '1000');

    // Prev clicks back toward start and snaps to 0
    env.prevBtn.dispatch('click');
    assert.deepEqual(env.scrollCalls.at(-1), { left: 350, behavior: 'smooth' });
    assert.equal(env.prevBtn.disabled, false);
    assert.equal(env.nextBtn.disabled, false);

    env.prevBtn.dispatch('click');
    assert.deepEqual(env.scrollCalls.at(-1), { left: 0, behavior: 'smooth' });
    assert.equal(env.prevBtn.disabled, true);
    assert.equal(env.nextBtn.disabled, false);
  } finally {
    env.restore();
  }
});

test('initRailScrollbar respects prefers-reduced-motion when scrolling by arrow', () => {
  const env = setupMockRail({ scrollWidth: 2000, clientWidth: 1000, reducedMotion: true });
  try {
    initRailScrollbar(env.rail, env.scrollbar);
    env.nextBtn.dispatch('click');
    assert.deepEqual(env.scrollCalls.at(-1), { left: 650, behavior: 'auto' });
  } finally {
    env.restore();
  }
});

test('language.js provides English translations for rail scrollbar arrow labels', () => {
  assert.equal(translate('Geser kategori ke kiri', 'en'), 'Scroll categories left');
  assert.equal(translate('Geser kategori ke kanan', 'en'), 'Scroll categories right');
  assert.equal(translate('Geser brand ke kiri', 'en'), 'Scroll brands left');
  assert.equal(translate('Geser brand ke kanan', 'en'), 'Scroll brands right');
});
