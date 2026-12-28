import test from 'node:test';
import assert from 'node:assert/strict';
import { HERO_AUTOPLAY_INTERVAL_MS, initHomeInteractions, initSlideCarousel } from '../../resources/js/home-interactions.js';

class FakeEventTarget {
  constructor() {
    this._listeners = new Map();
  }
  addEventListener(type, fn) {
    if (!this._listeners.has(type)) this._listeners.set(type, new Set());
    this._listeners.get(type).add(fn);
  }
  removeEventListener(type, fn) {
    this._listeners.get(type)?.delete(fn);
  }
  dispatch(type, event = {}) {
    for (const fn of [...(this._listeners.get(type) ?? [])]) fn(event);
  }
}

class FakeElement extends FakeEventTarget {
  constructor(classes = [], dataset = {}) {
    super();
    this._classes = new Set(classes);
    this.dataset = { ...dataset };
    this.attributes = new Map();
    this.hidden = false;
    this.inert = false;
    this.textContent = '';
    this.classList = {
      add: (...names) => names.forEach(n => this._classes.add(n)),
      remove: (...names) => names.forEach(n => this._classes.delete(n)),
      contains: name => this._classes.has(name),
    };
    this._children = [];
  }
  setAttribute(name, value) {
    this.attributes.set(name, String(value));
  }
  getAttribute(name) {
    return this.attributes.get(name) ?? null;
  }
  contains(node) {
    return node === this || this._children.includes(node);
  }
  focus() {}
  matches() {
    return false;
  }
}

function setupHeroEnv(t, { reducedMotion = false, originalHome = true } = {}) {
  const saved = {
    document: globalThis.document,
    matchMedia: globalThis.matchMedia,
    addEventListener: globalThis.addEventListener,
    removeEventListener: globalThis.removeEventListener,
    Element: globalThis.Element,
  };

  t.mock.timers.enable({ apis: ['setInterval'] });

  const windowTarget = new FakeEventTarget();
  const docTarget = new FakeEventTarget();
  const slide0 = new FakeElement(['hero-slide', 'hero-collection'], { title: 'Koleksi sepatu hitam' });
  const slide1 = new FakeElement(['hero', 'hero-slide'], { title: 'Dua cabang, satu tujuan' });
  const slides = [slide0, slide1];
  const prevBtn = new FakeElement(['hero-arrow', 'hero-prev']);
  const nextBtn = new FakeElement(['hero-arrow', 'hero-next']);
  const statusEl = new FakeElement(['sr-only']);
  statusEl.setAttribute('aria-live', 'polite');

  const carousel = new FakeElement(['hero-carousel']);
  carousel._children = [slide0, slide1, prevBtn, nextBtn, statusEl];
  carousel.querySelectorAll = selector => (selector === '[data-hero-slide]' ? slides : []);
  carousel.querySelector = selector => {
    if (selector === '[data-hero-prev]') return prevBtn;
    if (selector === '[data-hero-next]') return nextBtn;
    if (selector === '[data-hero-status]') return statusEl;
    return null;
  };

  const body = new FakeElement();
  const doc = {
    hidden: false,
    activeElement: null,
    body,
    getElementById: () => null,
    querySelector: selector => (selector === '[data-hero-carousel]' ? carousel : null),
    addEventListener: (type, fn) => docTarget.addEventListener(type, fn),
    removeEventListener: (type, fn) => docTarget.removeEventListener(type, fn),
    dispatch: (type, event) => docTarget.dispatch(type, event),
  };

  const reducedQuery = new FakeEventTarget();
  reducedQuery.matches = reducedMotion;
  const homeQuery = new FakeEventTarget();
  homeQuery.matches = originalHome;

  globalThis.Element = FakeElement;
  globalThis.document = doc;
  globalThis.matchMedia = query => {
    if (query.includes('prefers-reduced-motion')) return reducedQuery;
    return homeQuery;
  };
  globalThis.addEventListener = (type, fn) => windowTarget.addEventListener(type, fn);
  globalThis.removeEventListener = (type, fn) => windowTarget.removeEventListener(type, fn);

  const activeIndex = () => slides.findIndex(s => !s.hidden);

  let controller;
  t.after(() => {
    controller?.stop();
    windowTarget.dispatch('pagehide');
    globalThis.document = saved.document;
    globalThis.matchMedia = saved.matchMedia;
    globalThis.addEventListener = saved.addEventListener;
    globalThis.removeEventListener = saved.removeEventListener;
    globalThis.Element = saved.Element;
  });

  return {
    init(options) {
      controller = initHomeInteractions(options);
      return controller;
    },
    slides,
    prevBtn,
    nextBtn,
    statusEl,
    carousel,
    doc,
    windowTarget,
    reducedQuery,
    homeQuery,
    activeIndex,
  };
}

test('HERO_AUTOPLAY_INTERVAL_MS is 3000ms', () => {
  assert.equal(HERO_AUTOPLAY_INTERVAL_MS, 3000);
});

test('hero carousel auto-advances every 3 seconds and uses aria-live="off" for automatic ticks', t => {
  const env = setupHeroEnv(t);
  env.init();

  assert.equal(env.activeIndex(), 1);
  assert.equal(env.statusEl.getAttribute('aria-live'), 'polite');

  t.mock.timers.tick(2999);
  assert.equal(env.activeIndex(), 1);

  t.mock.timers.tick(1);
  assert.equal(env.activeIndex(), 0);
  assert.equal(env.statusEl.getAttribute('aria-live'), 'off');
  assert.match(env.statusEl.textContent, /1 dari 2: Koleksi sepatu hitam/);

  t.mock.timers.tick(3000);
  assert.equal(env.activeIndex(), 1);
  assert.equal(env.statusEl.getAttribute('aria-live'), 'off');
  assert.match(env.statusEl.textContent, /2 dari 2: Dua cabang, satu tujuan/);

  t.mock.timers.tick(3000);
  assert.equal(env.activeIndex(), 0);
  assert.equal(env.statusEl.getAttribute('aria-live'), 'off');
});

test('manual next and prev clicks announce politely and reset the 3-second interval', t => {
  const env = setupHeroEnv(t);
  env.init();

  assert.equal(env.activeIndex(), 1);

  t.mock.timers.tick(2000);
  env.nextBtn.dispatch('click');
  assert.equal(env.activeIndex(), 0);
  assert.equal(env.statusEl.getAttribute('aria-live'), 'polite');

  t.mock.timers.tick(2000);
  assert.equal(env.activeIndex(), 0);

  t.mock.timers.tick(1000);
  assert.equal(env.activeIndex(), 1);
  assert.equal(env.statusEl.getAttribute('aria-live'), 'off');

  env.prevBtn.dispatch('click');
  assert.equal(env.activeIndex(), 0);
  assert.equal(env.statusEl.getAttribute('aria-live'), 'polite');

  t.mock.timers.tick(2000);
  assert.equal(env.activeIndex(), 0);

  t.mock.timers.tick(1000);
  assert.equal(env.activeIndex(), 1);
});

test('autoplay pauses when document is hidden and resumes when visible again', t => {
  const env = setupHeroEnv(t);
  env.init();

  assert.equal(env.activeIndex(), 1);
  env.doc.hidden = true;
  env.doc.dispatch('visibilitychange');

  t.mock.timers.tick(6000);
  assert.equal(env.activeIndex(), 1);

  env.doc.hidden = false;
  env.doc.dispatch('visibilitychange');

  t.mock.timers.tick(3000);
  assert.equal(env.activeIndex(), 0);
});

test('autoplay respects prefers-reduced-motion and toggles on preference change', t => {
  const env = setupHeroEnv(t, { reducedMotion: true });
  env.init();

  assert.equal(env.activeIndex(), 1);
  t.mock.timers.tick(6000);
  assert.equal(env.activeIndex(), 1);

  env.reducedQuery.matches = false;
  env.reducedQuery.dispatch('change');

  t.mock.timers.tick(3000);
  assert.equal(env.activeIndex(), 0);

  env.reducedQuery.matches = true;
  env.reducedQuery.dispatch('change');

  t.mock.timers.tick(6000);
  assert.equal(env.activeIndex(), 0);
});

test('autoplay stops on pagehide and resumes on pageshow', t => {
  const env = setupHeroEnv(t);
  env.init();

  assert.equal(env.activeIndex(), 1);
  env.windowTarget.dispatch('pagehide');

  t.mock.timers.tick(6000);
  assert.equal(env.activeIndex(), 1);

  env.windowTarget.dispatch('pageshow');

  t.mock.timers.tick(3000);
  assert.equal(env.activeIndex(), 0);
});

test('returned stop() cleans up the autoplay interval', t => {
  const env = setupHeroEnv(t);
  const controller = env.init();

  assert.equal(env.activeIndex(), 1);
  controller.stop();

  t.mock.timers.tick(9000);
  assert.equal(env.activeIndex(), 1);
});

test('initSlideCarousel supports generic slides, dot indicators, counter, and autoplay', t => {
  const saved = {
    document: globalThis.document,
    matchMedia: globalThis.matchMedia,
    addEventListener: globalThis.addEventListener,
    removeEventListener: globalThis.removeEventListener,
    Element: globalThis.Element,
  };
  t.mock.timers.enable({ apis: ['setInterval'] });

  const windowTarget = new FakeEventTarget();
  const docTarget = new FakeEventTarget();
  const slide0 = new FakeElement(['about-cert-slide'], { title: 'Sertifikat 1' });
  const slide1 = new FakeElement(['about-cert-slide'], { title: 'Sertifikat 2' });
  const slide2 = new FakeElement(['about-cert-slide'], { title: 'Sertifikat 3' });
  const slides = [slide0, slide1, slide2];
  const dots = [0, 1, 2].map(i => {
    const dot = new FakeElement(['about-cert-dot'], { carouselDot: String(i) });
    dot.removeAttribute = name => dot.attributes.delete(name);
    dot.classList.toggle = (name, force) => {
      if (force) dot._classes.add(name);
      else dot._classes.delete(name);
    };
    return dot;
  });
  const prevBtn = new FakeElement(['hero-prev']);
  const nextBtn = new FakeElement(['hero-next']);
  const statusEl = new FakeElement(['sr-only']);
  const counterEl = new FakeElement(['about-cert-counter']);

  const carousel = new FakeElement(['about-cert-carousel']);
  carousel._children = [...slides, ...dots, prevBtn, nextBtn, statusEl, counterEl];
  carousel.querySelectorAll = selector => {
    if (selector === '[data-carousel-slide]') return slides;
    if (selector === '[data-carousel-dot]') return dots;
    return [];
  };
  carousel.querySelector = selector => {
    if (selector === '[data-carousel-prev]') return prevBtn;
    if (selector === '[data-carousel-next]') return nextBtn;
    if (selector === '[data-carousel-status]') return statusEl;
    if (selector === '[data-carousel-counter]') return counterEl;
    return null;
  };

  const reducedQuery = new FakeEventTarget();
  reducedQuery.matches = false;
  globalThis.Element = FakeElement;
  globalThis.document = {
    hidden: false,
    activeElement: null,
    addEventListener: (type, fn) => docTarget.addEventListener(type, fn),
    removeEventListener: (type, fn) => docTarget.removeEventListener(type, fn),
  };
  globalThis.matchMedia = () => reducedQuery;
  globalThis.addEventListener = (type, fn) => windowTarget.addEventListener(type, fn);
  globalThis.removeEventListener = (type, fn) => windowTarget.removeEventListener(type, fn);

  const controller = initSlideCarousel(carousel, { autoplayIntervalMs: 4000 });
  t.after(() => {
    controller.stop();
    windowTarget.dispatch('pagehide');
    globalThis.document = saved.document;
    globalThis.matchMedia = saved.matchMedia;
    globalThis.addEventListener = saved.addEventListener;
    globalThis.removeEventListener = saved.removeEventListener;
    globalThis.Element = saved.Element;
  });

  assert.equal(controller.current(), 0);
  assert.equal(counterEl.textContent, '1 / 3');
  assert.equal(dots[0].getAttribute('aria-current'), 'true');
  assert.equal(dots[1].getAttribute('aria-current'), null);

  dots[2].dispatch('click');
  assert.equal(controller.current(), 2);
  assert.equal(counterEl.textContent, '3 / 3');
  assert.equal(dots[2].getAttribute('aria-pressed'), 'true');
  assert.equal(dots[0].getAttribute('aria-current'), null);
  assert.equal(statusEl.getAttribute('aria-live'), 'polite');

  t.mock.timers.tick(4000);
  assert.equal(controller.current(), 0);
  assert.equal(counterEl.textContent, '1 / 3');
  assert.equal(statusEl.getAttribute('aria-live'), 'off');

  prevBtn.dispatch('click');
  assert.equal(controller.current(), 2);
  nextBtn.dispatch('click');
  assert.equal(controller.current(), 0);

  controller.stop();
  t.mock.timers.tick(8000);
  assert.equal(controller.current(), 0);
});
