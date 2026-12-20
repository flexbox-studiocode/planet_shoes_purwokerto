import { initNavigation, initBrandRail } from './navigation.js';
import { initMotion } from './motion.js';
import { brandNames, navigationCategories, catalogContext } from './taxonomy.js';
import {
  products,
  rupiah,
  filterProducts,
  normalizeProduct,
  resolveCatalogData,
  cleanupLegacyPreviewStorage,
} from './catalog.js';
import { renderProductGrid } from './components/product/ProductGrid.js';
import { renderProductDetail } from './components/product/ProductDetail.js';
import { createCartItemRow } from './components/cart/CartItem.js';
import { createCartSummary } from './components/cart/CartSummary.js';

const byId = id => document.getElementById(id);
const manifestEl = byId('asset-manifest');
const manifest = manifestEl ? JSON.parse(manifestEl.textContent) : {};
const preferredAsset = file => {
  if (!file) return '';
  if (file.endsWith('.png')) {
    const webp = file.slice(0, -4) + '.webp';
    if (manifest[webp]) return manifest[webp];
  }
  return manifest[file] || '';
};
const money = value => rupiah.format(value);
const safe = value => String(value).replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
const productUrl = id => '/produk/' + encodeURIComponent(id);
cleanupLegacyPreviewStorage();
const cartCountKey = 'planet-shoes:server-cart-count';
function updateCartCount(count) {
  if (count === undefined) {
    try { count = Number(sessionStorage.getItem(cartCountKey) || 0); } catch { count = 0; }
  } else {
    try { sessionStorage.setItem(cartCountKey, String(count)); } catch { /* Storage may be restricted. */ }
  }
  const badge = byId('cart-count');
  if (badge) badge.textContent = String(count);
  byId('open-cart')?.setAttribute('aria-label', 'Buka keranjang, ' + count + ' produk');
}
updateCartCount();
function markLoadedOnReady(img) {
  if (img.complete && img.naturalWidth) {
    img.classList.add('is-loaded');
    return;
  }
  img.addEventListener('load', () => {
    if (img.naturalWidth) img.classList.add('is-loaded');
  }, { once: true });
}

function image(file, alt = '', className = '') {
  const img = document.createElement('img');
  img.alt = alt;
  img.className = className;
  img.loading = 'lazy';
  img.decoding = 'async';
  const src = preferredAsset(file);
  if (src) img.src = src;
  markLoadedOnReady(img);
  return img;
}

function hydrateImages() {
  for (const img of document.querySelectorAll('img[data-asset]')) {
    if (!img.hasAttribute('decoding')) img.decoding = 'async';
    if (img.dataset.assetMobile && !img.parentElement?.matches('picture.hero-art')) {
      const mobileSrc = preferredAsset(img.dataset.assetMobile);
      if (mobileSrc) {
        const picture = document.createElement('picture');
        const source = document.createElement('source');
        picture.className = 'hero-art';
        source.media = '(max-width: 650px)';
        source.srcset = mobileSrc;
        img.before(picture);
        picture.append(source, img);
      }
    }
    const src = preferredAsset(img.dataset.asset);
    if (src && img.getAttribute('src') !== src) img.src = src;
    markLoadedOnReady(img);
  }
}
hydrateImages();

const complaintDraft = byId('complaint-draft');
if (complaintDraft) {
  const result = byId('complaint-result');
  const link = byId('complaint-whatsapp');
  complaintDraft.addEventListener('input', () => { result.hidden = true; });
  complaintDraft.addEventListener('submit', event => {
    event.preventDefault();
    const fields = new FormData(complaintDraft);
    const message = [
      'Halo Planet Shoes, saya membutuhkan bantuan.',
      'Nama: ' + fields.get('name'),
      'Email: ' + fields.get('email'),
      'Topik: ' + fields.get('topic'),
      'Nomor pesanan: ' + (fields.get('order') || '—'),
      'Rincian: ' + fields.get('message'),
    ].join('\n');
    link.href = 'https://wa.me/628981103354?text=' + encodeURIComponent(message);
    result.hidden = false;
    link.focus();
  });
}

function toast(message) {
  const el = byId('toast');
  if (!el) return;
  el.textContent = message;
  el.hidden = false;
  if (!matchMedia('(prefers-reduced-motion: reduce)').matches && Element.prototype.animate) {
    el.animate(
      [{ transform: 'translateY(4px)', opacity: 0.85 }, { transform: 'translateY(0)', opacity: 1 }],
      { duration: 160, easing: 'cubic-bezier(0, 0, 0.2, 1)' },
    );
  }
  clearTimeout(toast.timer);
  toast.timer = setTimeout(() => { el.hidden = true; }, 3000);
}
const navigation = document.querySelector('.navigation');
const narrow = matchMedia('(max-width: 940px)');
const syncNavigation = () => { if (navigation) navigation.open = !narrow.matches; };
if (navigation) {
  syncNavigation();
  narrow.addEventListener('change', syncNavigation);
  navigation.addEventListener('click', event => {
    if (narrow.matches && event.target.closest('a[href]') && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey && event.button === 0) {
      setTimeout(() => { navigation.open = false; }, 0);
    }
  });
}

function syncActiveNav() {
  const currentPath = { home: '/', categories: '/kategori', brands: '/brand', events: '/kegiatan', event: '/kegiatan', about: '/tentang', catalog: '/katalog', cart: '/keranjang', branches: '/cabang', login: '/masuk', register: '/daftar' }[document.body.dataset.page] || location.pathname;
  const currentParams = new URLSearchParams(location.search);
  const topHashLinks = [...document.querySelectorAll('.navigation nav > a[href*="#"]')];
  const hasMatchingTopHash = topHashLinks.some(link => {
    const url = new URL(link.href);
    return url.pathname === currentPath && url.hash && url.hash === location.hash;
  });
  for (const link of document.querySelectorAll('.navigation a')) {
    if (!link.getAttribute('href')) { link.removeAttribute('aria-current'); continue; }
    const href = new URL(link.href);
    let active = false;
    if (link.classList.contains('nav-category-link')) active = currentPath === '/kategori' || (currentPath === '/katalog' && !currentParams.get('brand'));
    else if (link.classList.contains('nav-brand-link')) active = currentPath === '/brand' || (currentPath === '/katalog' && Boolean(currentParams.get('brand')));
    else if (href.hash) active = href.pathname === currentPath && location.hash === href.hash;
    else if (href.pathname === '/brand') active = currentPath === '/brand' && (!href.searchParams.get('brand') || href.searchParams.get('brand') === (currentParams.get('brand') || 'Adidas'));
    else if (href.pathname === '/katalog') {
      if (currentPath === '/katalog') {
        const lp = href.searchParams;
        active = lp.size === 0
          ? !currentParams.get('brand') && !currentParams.get('category') && !currentParams.get('q')
          : (lp.get('brand') || '') === (currentParams.get('brand') || '') && (lp.get('category') || '') === (currentParams.get('category') || '');
      }
    } else active = href.pathname === currentPath && !hasMatchingTopHash;
    if (active) link.setAttribute('aria-current', 'page');
    else link.removeAttribute('aria-current');
  }

  document.querySelector('[data-nav-toggle="nav-categories"]')?.classList.toggle('is-active', currentPath === '/katalog' && !currentParams.get('brand'));
  document.querySelector('[data-nav-toggle="nav-brands"]')?.classList.toggle('is-active', currentPath === '/katalog' && Boolean(currentParams.get('brand')));
  document.querySelector('[data-nav-toggle="nav-branches"]')?.classList.toggle('is-active', currentPath === '/cabang');
}

const searchToggle = byId('open-search');
const searchPanel = byId('header-search');
let searchRaf = 0;
function positionSearch() {
  if (!searchPanel || !searchToggle || searchPanel.hidden) return;
  const anchor = searchToggle.getBoundingClientRect();
  const left = Math.max(12, Math.min(anchor.right - searchPanel.offsetWidth, window.innerWidth - searchPanel.offsetWidth - 12));
  const top = Math.max(12, Math.min(anchor.bottom + 8, window.innerHeight - searchPanel.offsetHeight - 12));
  searchPanel.style.left = left + 'px';
  searchPanel.style.top = top + 'px';
}
function schedulePositionSearch() {
  if (searchRaf || !searchPanel || searchPanel.hidden) return;
  searchRaf = requestAnimationFrame(() => {
    searchRaf = 0;
    positionSearch();
  });
}
function closeSearch(restoreFocus = false) {
  if (!searchPanel || !searchToggle) return;
  searchPanel.hidden = true;
  searchToggle.setAttribute('aria-expanded', 'false');
  window.removeEventListener('resize', schedulePositionSearch);
  window.removeEventListener('scroll', schedulePositionSearch);
  if (restoreFocus) searchToggle.focus({ preventScroll: true });
}
if (searchToggle && searchPanel) {
  searchToggle.addEventListener('click', () => {
    if (!searchPanel.hidden) { closeSearch(); return; }
    document.dispatchEvent(new CustomEvent('navigation:close-panels'));
    searchPanel.hidden = false;
    positionSearch();
    searchToggle.setAttribute('aria-expanded', 'true');
    window.addEventListener('resize', schedulePositionSearch, { passive: true });
    window.addEventListener('scroll', schedulePositionSearch, { passive: true });
    byId('query')?.focus({ preventScroll: true });
  });
  document.addEventListener('navigation:panel-opened', () => {
    if (!searchPanel.hidden) closeSearch();
  });
  byId('close-search')?.addEventListener('click', () => closeSearch(true));
  byId('search-form')?.addEventListener('submit', event => {
    event.preventDefault();
    const query = byId('query')?.value.trim();
    if (query) location.assign('/katalog?q=' + encodeURIComponent(query));
  });
}

function syncModalScrollLock() {
  document.documentElement.classList.toggle('has-modal-open', Boolean(document.querySelector('dialog[open]')));
}

function openDialog(dialog, trigger = null) {
  if (!dialog || dialog.open || typeof dialog.showModal !== 'function') return;
  dialog._returnFocus = trigger || (document.activeElement !== document.body ? document.activeElement : null);
  closeHeaderOverlays();
  document.documentElement.classList.add('has-modal-open');
  dialog.showModal();
}

document.addEventListener('click', event => {
  const sizeGuideTrigger = event.target.closest('[data-size-guide]');
  if (sizeGuideTrigger) openDialog(byId('size-dialog'), sizeGuideTrigger);
  if (navigation && narrow.matches && navigation.open && !navigation.contains(event.target)) navigation.open = false;
  if (searchPanel && searchToggle && !searchPanel.hidden && !searchPanel.contains(event.target) && !searchToggle.contains(event.target)) closeSearch();
});
document.addEventListener('keydown', event => {
  if (event.key !== 'Escape') return;
  if (searchPanel && !searchPanel.hidden) {
    event.preventDefault();
    closeSearch(true);
    return;
  }
  if (navigation && narrow.matches && navigation.open && !navigation.querySelector('[data-nav-toggle][aria-expanded="true"]')) {
    navigation.open = false;
    navigation.querySelector('summary')?.focus();
  }
});

for (const dialog of document.querySelectorAll('dialog')) {
  dialog.addEventListener('click', event => {
    const rect = dialog.getBoundingClientRect();
    if (event.target === dialog && (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom)) dialog.close();
  });
  if (dialog.id !== 'branch-dialog') {
    dialog.addEventListener('close', () => {
      syncModalScrollLock();
      const target = dialog._returnFocus;
      dialog._returnFocus = null;
      if (target && target.isConnected && target.offsetParent !== null && typeof target.focus === 'function') {
        target.focus({ preventScroll: true });
      }
    });
  }
}

function createProductImage(product) {
  if (product?.imageUrl) {
    const img = document.createElement('img');
    img.alt = product.name || '';
    img.loading = 'lazy';
    img.decoding = 'async';
    img.src = product.imageUrl;
    markLoadedOnReady(img);
    return img;
  }
  return image(product?.image || '', product?.name || '');
}

function readRealCatalogProducts() {
  if (Array.isArray(window.__PLANET_SHOES_CATALOG__)) return window.__PLANET_SHOES_CATALOG__;
  const dataEl = byId('catalog-data');
  if (dataEl?.textContent) {
    try {
      const parsed = JSON.parse(dataEl.textContent);
      if (Array.isArray(parsed)) return parsed;
    } catch { /* Ignore malformed embedded catalog JSON. */ }
  }
  return products;
}

function getRealCatalog() {
  return readRealCatalogProducts().map(normalizeProduct).filter(Boolean);
}

function readRealSingleProduct(idOrSlug) {
  if (window.__PLANET_SHOES_PRODUCT__ && typeof window.__PLANET_SHOES_PRODUCT__ === 'object') {
    const normalized = normalizeProduct(window.__PLANET_SHOES_PRODUCT__);
    if (normalized) return normalized;
  }
  const productDataEl = byId('product-data');
  if (productDataEl?.textContent) {
    try {
      const normalized = normalizeProduct(JSON.parse(productDataEl.textContent));
      if (normalized) return normalized;
    } catch { /* Ignore malformed embedded product JSON. */ }
  }
  const catalog = getRealCatalog();
  return catalog.find(item => item.id === idOrSlug || item.slug === idOrSlug) || null;
}

function readRealCatalogError() {
  return window.__PLANET_SHOES_CATALOG_ERROR__ || null;
}

const baseBrands = [
  ['Specs', '8a6900177834dcb3.png'], ['Ortuseight', 'dc488f30b0663d2f.png'], ['Mills', 'a9c5ba42a2c5a582.png'],
  ['Nike', 'af8daa2917b5934f.png'], ['Adidas', '710d2ea6c4db68af.png'], ['Puma', '518416afb5191f1f.png'],
];
function buildBrandsList(additionalBrandLogos = {}) {
  const result = baseBrands.map(item => [...item]);
  for (const name of brandNames) {
    if (!result.some(([brand]) => brand === name)) result.push([name, additionalBrandLogos[name] || null]);
  }
  return result;
}

const categories = [
  ['Sepatu Voli', 'Voli', '71a40f725e3abf6c.png', 'VOLLEYBALL'],
  ['Sandal', 'Sandal', 'ecea12be31d20f09.png', 'SANDALS'],
  ['Jersey', 'Jersey', '62d85aa9e5e3638c.png', 'APPAREL'],
  ['Sepatu Running', 'Running', 'd29a61c785f8acb7.png', 'RUNNING'],
  ['Sepatu Futsal', 'Futsal', 'c5e751cc96e980dd.png', 'FUTSAL'],
  ['Sepatu Bola', 'Sepak Bola', '533897aa1596aabd.png', 'FOOTBALL'],
  ['Sepatu Lifestyle', 'Lifestyle', '75d8fe35848a11ce.png', 'CASUAL'],
  ['Sepatu Basket', 'Basket', '579e07a7a67d5918.png', 'BASKETBALL'],
  ['Aksesoris', 'Aksesoris', '5e2bf9d7828b3461.png', 'ACCESSORIES'],
  ['Sarung Tangan Kiper', 'Sarung Tangan', '112e49fe07da392d.png', 'GOALKEEPER'],
];

if (byId('brand-list') || byId('brand-directory')) {
  import('./brand-logos.js').then(({ additionalBrandLogos, croppedBrandLogos }) => {
    const brands = buildBrandsList(additionalBrandLogos);
    const brandList = byId('brand-list');
    if (brandList) {
      const fragment = document.createDocumentFragment();
      for (const [brand, file] of brands) {
        const link = document.createElement('a');
        link.href = '/brand?brand=' + encodeURIComponent(brand);
        link.className = 'brand-tile brand-' + brand.toLowerCase().replaceAll(' ', '-');
        link.setAttribute('aria-label', 'Lihat koleksi ' + brand);
        if (file) {
          const logo = image(file, brand, additionalBrandLogos[brand] ? 'brand-logo' : '');
          if (croppedBrandLogos.includes(brand)) {
            const logoWindow = document.createElement('span');
            logoWindow.className = 'brand-logo-window';
            logoWindow.append(logo);
            link.append(logoWindow);
          } else link.append(logo);
        } else {
          const name = document.createElement('span');
          name.className = 'brand-name';
          name.textContent = brand;
          link.append(name);
        }
        fragment.append(link);
      }
      brandList.replaceChildren(fragment);
      initBrandRail(brandList);
    }
    if (byId('brand-directory')) {
      import('./brands.js').then(({ initBrands }) => initBrands({ image, brands }));
    }
  });
}

if (byId('category-grid')) {
  const tileScales = new WeakMap();
  const categoryResize = new ResizeObserver(entries => {
    for (const entry of entries) {
      const scale = String(Math.round(Math.min(1, entry.contentRect.width / 220) * 1000) / 1000);
      if (tileScales.get(entry.target) === scale) continue;
      tileScales.set(entry.target, scale);
      entry.target.style.setProperty('--category-scale', scale);
    }
  });
  const grid = byId('category-grid');
  const fragment = document.createDocumentFragment();
  for (const [label, category, file, title] of categories) {
    const link = document.createElement('a');
    link.href = '/katalog?category=' + encodeURIComponent(category);
    const tile = document.createElement('div');
    tile.className = 'category-image';
    tile.append(image(file));
    const panel = document.createElement('span');
    panel.className = 'category-glass';
    panel.append(image('9c9ab18ddae9b115.svg'));
    const text = document.createElement('strong');
    text.textContent = title;
    panel.append(text);
    tile.append(panel);
    const caption = document.createElement('span');
    caption.textContent = label;
    link.append(tile, caption);
    fragment.append(link);
    categoryResize.observe(tile);
  }
  grid.replaceChildren(fragment);
}

if (byId('category-grid') || byId('category-directory-groups')) {
  import('./category-rail.js').then(({ initCategoryRail, initCategoryDirectory }) => {
    initCategoryRail();
    initCategoryDirectory();
  });
}

if (byId('product-grid')) {
  const originalHome = matchMedia('(max-width: 760px), (min-width: 1280px)');
  const homeState = { category: '', brand: '', query: '' };
  const tabs = ['Semua Produk', 'Lifestyle', 'Running', 'Aksesoris', 'Sepak Bola', 'Futsal', 'Mini Soccer', 'Voli', 'Basket'];
  const filtersEl = byId('filters');
  const tabFragment = document.createDocumentFragment();
  tabs.forEach((label, index) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = label;
    button.dataset.filter = index ? label : '';
    button.addEventListener('click', () => { homeState.category = button.dataset.filter; renderHome(); });
    tabFragment.append(button);
  });
  filtersEl.append(tabFragment);
  function renderHome() {
    const sort = byId('sort').value;
    const isFiltered = Boolean(homeState.category || homeState.brand || homeState.query || sort === 'low' || sort === 'high');
    const resolved = resolveCatalogData({
      realProducts: readRealCatalogProducts(),
      realError: readRealCatalogError(),
    });
    const found = isFiltered
      ? filterProducts({ ...homeState, sort }, resolved.items)
      : originalHome.matches
        ? resolved.items
        : [...resolved.items].sort((a, b) => b.createdAt.localeCompare(a.createdAt)).slice(0, 4);
    renderProductGrid(byId('product-grid'), found, {
      createImage: createProductImage,
      formatPrice: money,
      getProductUrl: item => productUrl(item.slug || item.id),
    });
    document.dispatchEvent(new Event('storefront:products-rendered'));
    const emptyEl = byId('product-empty');
    emptyEl.hidden = found.length > 0;
    emptyEl.classList.toggle('is-catalog-error', resolved.source === 'error');
    const emptyTitle = emptyEl.querySelector('h2');
    const emptyText = emptyEl.querySelector('p');
    if (resolved.source === 'error') {
      if (emptyTitle) emptyTitle.textContent = 'Katalog gagal dimuat';
      if (emptyText) emptyText.textContent = 'Terjadi gangguan saat memuat data katalog. Muat ulang halaman untuk mencoba lagi.';
    } else if (resolved.items.length > 0 && found.length === 0) {
      if (emptyTitle) emptyTitle.textContent = 'Produk tidak ditemukan';
      if (emptyText) emptyText.textContent = 'Coba pilih kategori lain atau reset filter untuk melihat produk yang tersedia.';
    } else {
      if (emptyTitle) emptyTitle.textContent = 'Katalog sedang disiapkan';
      if (emptyText) emptyText.textContent = 'Foto, harga, varian, dan ketersediaan produk akan tampil setelah katalog terhubung ke database.';
    }
    byId('reset-products').hidden = resolved.items.length === 0;
    for (const button of filtersEl.children) button.setAttribute('aria-pressed', String(button.dataset.filter === homeState.category));
    byId('active-filter').hidden = !homeState.category && !homeState.query;
    byId('filter-text').textContent = [homeState.category, homeState.query].filter(Boolean).join(' · ');
  }
  const resetHome = () => { Object.assign(homeState, { category: '', brand: '', query: '' }); byId('sort').value = 'featured'; renderHome(); };
  byId('clear-filter').addEventListener('click', resetHome);
  byId('reset-products').addEventListener('click', resetHome);
  byId('sort').addEventListener('change', renderHome);
  originalHome.addEventListener('change', resetHome);
  byId('quick-search').addEventListener('submit', event => {
    event.preventDefault();
    location.assign('/katalog?q=' + encodeURIComponent(byId('quick-query').value.trim()));
  });
  renderHome();
  const deals = byId('home-discounts');
  if (deals) {
    const discounted = getRealCatalog().filter(item => item.oldPrice > item.price).slice(0, 4);
    renderProductGrid(deals, discounted, {
      createImage: createProductImage,
      formatPrice: money,
      getProductUrl: item => productUrl(item.slug || item.id),
    });
    byId('home-discounts-empty').hidden = discounted.length > 0;
  }
}

if (byId('catalog-grid')) {
  const params = new URLSearchParams(location.search);
  const form = byId('catalog-filters');
  function radios(target, name, options, selected) {
    const fragment = document.createDocumentFragment();
    for (const value of options) {
      const label = document.createElement('label');
      label.className = 'filter-option';
      const input = document.createElement('input');
      input.type = 'radio'; input.name = name; input.value = value;
      input.checked = value === selected;
      label.append(input, document.createTextNode(value || ({ category: 'Semua produk', brand: 'Semua brand', size: 'Semua ukuran' }[name])));
      fragment.append(label);
    }
    target.replaceChildren(fragment);
  }
  function syncCatalogFilterOptions(catalogItems) {
    const currentFields = new FormData(form);
    const currentCategory = currentFields.get('category') || params.get('category') || '';
    const currentBrand = currentFields.get('brand') || params.get('brand') || '';
    const currentSize = currentFields.get('size') || params.get('size') || '';
    radios(byId('catalog-categories'), 'category', ['', ...navigationCategories.map(item => item.value), ...new Set(catalogItems.map(p => p.category)), ...[currentCategory].filter(Boolean)].filter((v, i, a) => a.indexOf(v) === i), currentCategory);
    radios(byId('catalog-brands'), 'brand', ['', ...new Set(catalogItems.map(p => p.brand)), ...[currentBrand].filter(Boolean)].filter((v, i, a) => a.indexOf(v) === i), currentBrand);
    radios(byId('catalog-sizes'), 'size', ['', '38', '39', '40', '41', '42', '43', '44', 'One size'], currentSize);
  }
  syncCatalogFilterOptions(readRealCatalogProducts().map(normalizeProduct).filter(Boolean));
  byId('catalog-query').value = params.get('q') || '';
  byId('catalog-sort').value = ['low', 'high'].includes(params.get('sort')) ? params.get('sort') : 'featured';
  const baseCatalogTitle = !location.search
    ? document.title
    : 'Katalog Sepatu & Perlengkapan Olahraga — Planet Shoes Purwokerto';
  const screen = matchMedia('(max-width: 750px)');
  const sidebar = byId('catalog-sidebar');
  const sync = () => { sidebar.open = !screen.matches; }; sync(); screen.addEventListener('change', sync);
  function renderCatalog() {
    const fields = new FormData(form);
    const query = byId('catalog-query').value.trim();
    const category = fields.get('category') || '';
    const brand = fields.get('brand') || '';
    const size = fields.get('size') || '';
    const minimum = fields.get('minimum') ? Math.max(0, Number(fields.get('minimum'))) : 0;
    const maximum = fields.get('maximum') ? Math.max(0, Number(fields.get('maximum'))) : Infinity;
    const sort = byId('catalog-sort').value;
    const context = catalogContext({ category, brand });
    byId('catalog-title').textContent = context.title;
    byId('catalog-description').textContent = context.description;
    byId('catalog-category-breadcrumb').textContent = context.breadcrumb;
    byId('catalog-category-breadcrumb').hidden = !context.breadcrumb;
    byId('catalog-category-separator').hidden = !context.breadcrumb;
    const searchTitle = query ? `Pencarian: ${query} — Katalog Planet Shoes Purwokerto`
      : category && !brand ? `${category} — Koleksi di Planet Shoes Purwokerto`
      : `${context.title} — Katalog Planet Shoes Purwokerto`;
    if (query || brand || category || sort !== 'featured' || minimum > 0 || Number.isFinite(maximum)) {
      document.title = searchTitle;
    } else {
      document.title = baseCatalogTitle;
    }
    const resolved = resolveCatalogData({
      realProducts: readRealCatalogProducts(),
      realError: readRealCatalogError(),
    });
    const found = filterProducts({ category, brand, size, query, minimum, maximum, sort }, resolved.items);
    renderProductGrid(byId('catalog-grid'), found, {
      createImage: createProductImage,
      formatPrice: money,
      getProductUrl: item => productUrl(item.slug || item.id),
    });
    document.dispatchEvent(new Event('storefront:products-rendered'));
    byId('catalog-count').textContent = resolved.source === 'error'
      ? 'Katalog gagal dimuat'
      : found.length ? found.length + ' produk' : 'Katalog sedang disiapkan';
    const emptyEl = byId('catalog-empty');
    emptyEl.hidden = found.length > 0;
    emptyEl.classList.toggle('is-catalog-error', resolved.source === 'error');
    const emptyTitle = emptyEl.querySelector('h2');
    const emptyText = emptyEl.querySelector('p');
    if (resolved.source === 'error') {
      if (emptyTitle) emptyTitle.textContent = 'Katalog gagal dimuat';
      if (emptyText) emptyText.textContent = 'Terjadi gangguan saat memuat data katalog. Muat ulang halaman untuk mencoba lagi.';
    } else if (resolved.items.length > 0 && found.length === 0) {
      if (emptyTitle) emptyTitle.textContent = 'Produk tidak ditemukan';
      if (emptyText) emptyText.textContent = 'Ubah filter atau kata kunci pencarian untuk melihat produk lainnya.';
    } else {
      if (emptyTitle) emptyTitle.textContent = 'Katalog sedang disiapkan';
      if (emptyText) emptyText.textContent = 'Foto, harga, varian, dan ketersediaan produk akan tampil setelah katalog terhubung ke database.';
    }
    byId('catalog-reset').hidden = resolved.items.length === 0;
    byId('catalog-active').hidden = !query;
    byId('catalog-active').querySelector('span').textContent = 'Pencarian: ' + query;
    const next = new URLSearchParams();
    for (const [key, value] of Object.entries({ category, brand, size, q: query, sort: sort === 'featured' ? '' : sort, minimum: minimum || '', maximum: Number.isFinite(maximum) ? maximum : '' })) if (value !== '') next.set(key, value);
    if (location.protocol !== 'file:') history.replaceState(null, '', '/katalog' + (next.size ? '?' + next : ''));
    document.dispatchEvent(new CustomEvent('storefront:catalog-updated'));
  }
  for (const field of ['minimum', 'maximum']) if (params.has(field)) form.elements[field].value = params.get(field);
  form.addEventListener('change', renderCatalog);
  byId('catalog-sort').addEventListener('change', renderCatalog);
  byId('catalog-search').addEventListener('submit', event => { event.preventDefault(); renderCatalog(); });
  byId('catalog-query').addEventListener('search', renderCatalog);
  byId('catalog-clear-query').addEventListener('click', () => { byId('catalog-query').value = ''; renderCatalog(); });
  const reset = () => {
    form.reset();
    for (const name of ['category', 'brand', 'size']) form.querySelector('input[name="' + name + '"][value=""]').checked = true;
    form.elements.minimum.value = ''; form.elements.maximum.value = '';
    byId('catalog-query').value = ''; byId('catalog-sort').value = 'featured';
    renderCatalog();
  };
  form.addEventListener('reset', event => { event.preventDefault(); for (const input of form.querySelectorAll('input[type="radio"]')) input.checked = input.value === ''; form.elements.minimum.value = ''; form.elements.maximum.value = ''; byId('catalog-query').value = ''; byId('catalog-sort').value = 'featured'; renderCatalog(); });
  byId('catalog-reset').addEventListener('click', reset);
  renderCatalog();
}

if (byId('product-page')) {
  const id = decodeURIComponent(location.pathname.split('/').filter(Boolean).at(-1));
  const page = byId('product-page');
  const product = readRealSingleProduct(id);

  if (!product) {
    page.innerHTML = '<div class="empty"><h1>Produk tidak ditemukan.</h1><p>Kembali ke katalog untuk melihat koleksi yang tersedia.</p><a class="button" href="/katalog">Lihat katalog</a></div>';
  } else {
    byId('product-breadcrumb').textContent = product.name;
    const catCrumb = byId('product-category-breadcrumb');
    const catSep = byId('product-category-separator');
    if (catCrumb && product.category) {
      catCrumb.textContent = product.category;
      catCrumb.href = '/katalog?category=' + encodeURIComponent(product.category);
      catCrumb.hidden = false;
      if (catSep) catSep.hidden = false;
    }
    document.title = product.name + ' — Planet Shoes';

    const focusBuyNow = new URLSearchParams(location.search).get('action') === 'buy';

    /**
     * Find the database variant matching the selected size (and colour, when
     * the product has multiple colours). Returns null when no active variant
     * exists or when the variant has no remaining stock.
     */
    function resolveVariant(item, size, color) {
      const variants = Array.isArray(item.variants) ? item.variants : [];
      const active = variants.filter(v => v && v.is_active !== false && v.id != null);
      if (active.length === 0) return null;
      const bySize = active.filter(v => String(v.size) === String(size));
      if (bySize.length === 0) return null;
      if (bySize.length === 1) return bySize[0];
      if (color) {
        const byColor = bySize.find(v => String(v.color || '') === String(color));
        if (byColor) return byColor;
      }
      return bySize[0];
    }

    /** Send the add-to-cart request and return the parsed JSON payload. */
    async function postCartItem(variantId, quantity) {
      const response = await fetch('/keranjang/items', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
        credentials: 'same-origin',
        body: JSON.stringify({ variant_id: variantId, quantity }),
      });
      let payload = null;
      try { payload = await response.json(); } catch { /* non-JSON response */ }
      return { response, payload };
    }

    renderProductDetail(page, product, {
      createImage: createProductImage,
      formatPrice: money,
      focusBuyNow,
      onZoom(item, trigger) {
        const previewEl = byId('photo-preview');
        const img = createProductImage(item);
        if (previewEl && img) {
          previewEl.replaceChildren(img);
          openDialog(byId('photo-dialog'), trigger);
        }
      },
      async onAddToCart({ product: item, size, color, quantity, variant: selectedVariant }) {
        const variant = selectedVariant || resolveVariant(item, size, color);
        if (!variant?.id) return toast('Varian produk tidak tersedia.');
        await completeCartAction(() => postCartItem(variant.id, quantity), '/keranjang');
      },
      async onBuyNow({ product: item, size, color, quantity, variant: selectedVariant }) {
        const variant = selectedVariant || resolveVariant(item, size, color);
        if (!variant?.id) return toast('Varian produk tidak tersedia.');
        await completeCartAction(() => postCartItem(variant.id, quantity), '/checkout');
      },
    });
  }
}

let addingProduct = false;
async function completeCartAction(post, target) {
  if (addingProduct) return;
  addingProduct = true;
  const controls = [...document.querySelectorAll('#detail-form [data-action]')];
  controls.forEach(control => { control.disabled = true; });
  try {
    const { response, payload } = await post();
    if (!response.ok || !Number.isInteger(payload?.quantity)) {
      throw new Error(payload?.message || 'Produk tidak dapat ditambahkan. Periksa stok dan jumlah, lalu coba kembali.');
    }
    updateCartCount(payload.quantity);
    location.assign(target);
  } catch (error) {
    toast(error.message);
    controls.forEach(control => { control.disabled = false; });
    addingProduct = false;
  }
}

function submitCartChange(item, method, quantity) {
  const form = document.createElement('form');
  form.method = 'post';
  form.action = '/keranjang/items/' + encodeURIComponent(item);
  for (const [name, value] of Object.entries({
    _token: document.querySelector('meta[name="csrf-token"]')?.content || '',
    _method: method,
    ...(method === 'PATCH' ? { quantity } : {}),
  })) {
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = name;
    input.value = value;
    form.append(input);
  }
  document.body.append(form);
  form.requestSubmit();
}

function renderCartPage() {
  const page = byId('cart-page');
  const data = byId('server-cart-data');
  if (!page || !data) return;
  const server = JSON.parse(data.textContent);
  const activeLines = server.lines.map(line => ({
    ...normalizeProduct(line.variant.product),
    key: String(line.item.id),
    size: line.size,
    color: line.color,
    quantity: line.item.quantity,
    price: line.unit_price_cents / 100,
    oldPrice: Number(line.variant.compare_at_price || line.variant.price),
    maxQuantity: Math.min(99, Number(line.variant.inventory?.quantity_on_hand || 0)),
  }));
  for (const item of server.unavailable_items || []) {
    const variant = item.variant;
    const product = variant?.product;
    activeLines.push({
      ...normalizeProduct(product),
      name: product?.name || 'Produk tidak tersedia',
      slug: product?.status === 'active' && product.category?.is_active ? product.slug : '',
      key: String(item.id),
      size: variant?.size || '—',
      color: variant?.color || '',
      quantity: item.quantity,
      price: Number(variant?.price || 0),
      oldPrice: Number(variant?.compare_at_price || variant?.price || 0),
      maxQuantity: 0,
    });
  }
  const totals = {
    quantity: server.quantity + (server.unavailable_items || []).reduce((sum, item) => sum + Number(item.quantity), 0),
    retail: server.retail_cents / 100,
    discount: server.discount_cents / 100,
    subtotal: server.subtotal_cents / 100,
  };
  updateCartCount(totals.quantity);
  byId('cart-page-count').textContent = totals.quantity + ' item dalam keranjangmu.';
  const heading = document.querySelector('[data-page="cart"] .page-heading');
  heading.hidden = activeLines.length === 0;
  if (!activeLines.length) return;

  const stockChanged = activeLines.some(line => line.quantity > line.maxQuantity);
  if (stockChanged) {
    heading.querySelector('h1').textContent = 'Periksa kembali keranjangmu';
    const warning = document.createElement('div');
    warning.className = 'cart-reminder';
    warning.setAttribute('role', 'alert');
    warning.innerHTML = '<strong>Stok produk berubah</strong><p>Sesuaikan jumlah atau pilih ukuran lain sebelum checkout.</p>';
    page.before(warning);
  }
  const layout = document.createElement('div');
  layout.className = 'cart-layout';
  const leftCol = document.createElement('section');
  const listWrap = document.createElement('div');
  listWrap.id = 'page-cart-items';
  for (const line of activeLines) {
    const row = createCartItemRow(line, {
      createImage: createProductImage,
      formatPrice: money,
      productUrl: line.slug ? productUrl(line.slug) : '/katalog',
      maxQuantity: line.maxQuantity,
      onQuantityChange(delta) {
        const quantity = line.quantity + delta;
        if (quantity <= 0) submitCartChange(line.key, 'DELETE');
        else submitCartChange(line.key, 'PATCH', Math.min(quantity, line.maxQuantity));
      },
      onRemove() {
        submitCartChange(line.key, 'DELETE');
      },
    });
    listWrap.append(row);
  }
  const reminder = document.createElement('p');
  reminder.className = 'cart-reminder';
  reminder.textContent = 'Periksa ukuran dan jumlah sebelum melanjutkan. Produk di keranjang belum dipesan.';
  const guideBtn = document.createElement('button');
  guideBtn.type = 'button';
  guideBtn.className = 'button cart-guide-button';
  guideBtn.setAttribute('data-size-guide', '');
  guideBtn.textContent = 'Lihat panduan ukuran';
  leftCol.append(listWrap, reminder, guideBtn);
  const summaryAside = createCartSummary(totals, {
    formatPrice: money,
    checkoutEnabled: !stockChanged,
    checkoutUrl: '/checkout',
    loginUrl: document.body.dataset.customerAuthenticated === 'true' ? '' : '/checkout/masuk',
    stockChanged,
  });
  layout.append(leftCol, summaryAside);
  page.replaceChildren(layout);
}
if (byId('cart-page')) renderCartPage();
if (document.body.dataset.cartCleared === 'true') updateCartCount(0);

for (const button of document.querySelectorAll('[data-copy-target]')) {
  button.addEventListener('click', async () => {
    const content = byId(button.dataset.copyTarget)?.textContent?.trim();
    if (!content) return;
    try {
      await navigator.clipboard.writeText(content);
      toast('Teks disalin.');
    } catch {
      toast('Tidak dapat menyalin otomatis. Pilih dan salin teks secara manual.');
    }
  });
}
if (byId('order-details') && location.hash === '#order-details') byId('order-details').open = true;
window.addEventListener('hashchange', () => {
  if (byId('order-details') && location.hash === '#order-details') byId('order-details').open = true;
});

/**
 * Render admin-managed (published) events above the static community cards.
 * Data is emitted by resources/views/events.blade.php as
 * window.__PLANET_SHOES_EVENTS__.
 */
function renderManagedEvents() {
  const container = byId('events-cards');
  const raw = Array.isArray(window.__PLANET_SHOES_EVENTS__) ? window.__PLANET_SHOES_EVENTS__ : [];
  const events = raw.filter(event => event && event.is_active !== false && event.is_published !== false);
  if (!container || events.length === 0) return;

  const fragment = document.createDocumentFragment();
  for (const event of events) {
    const card = document.createElement('article');
    card.className = 'event-card';

    const body = document.createElement('div');
    body.className = 'event-card-body';

    const status = document.createElement('span');
    status.className = 'event-status';
    status.textContent = event.starts_at ? new Date(event.starts_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : 'Segera hadir';

    const heading = document.createElement('h2');
    heading.textContent = event.title_id || '';

    const description = document.createElement('p');
    description.textContent = event.description_id || '';
    if (event.location) {
      description.append(document.createElement('br'), 'Lokasi: ' + event.location);
    }

    body.append(status, heading, description);
    card.append(body);
    fragment.append(card);
  }

  container.prepend(...fragment.childNodes);
}
renderManagedEvents();

initNavigation();
syncActiveNav();
window.addEventListener('hashchange', syncActiveNav);
window.addEventListener('popstate', syncActiveNav);
window.addEventListener('pageshow', () => {
  syncNavigation();
  syncActiveNav();
  if (searchPanel && !searchPanel.hidden) closeSearch();
  syncModalScrollLock();
});
window.addEventListener('pagehide', () => {
  if (searchPanel && !searchPanel.hidden) closeSearch();
  syncModalScrollLock();
});
document.addEventListener('navigation:updated', syncActiveNav);
document.addEventListener('storefront:catalog-updated', syncActiveNav);

if (document.querySelector('[data-hero-carousel]')) {
  import('./home-interactions.js').then(({ initHomeInteractions }) => initHomeInteractions());
}
if (document.querySelector('[data-account-form]')) {
  import('./account.js').then(({ initAccountForms }) => initAccountForms());
}
if (document.querySelector('[data-account-hub]')) {
  import('./account-hub.js').then(({ initAccountHub }) => initAccountHub());
}

function closeHeaderOverlays() {
  document.dispatchEvent(new CustomEvent('navigation:close-panels'));
  for (const button of document.querySelectorAll('[data-nav-toggle][aria-expanded="true"]')) {
    button.setAttribute('aria-expanded', 'false');
    const panel = byId(button.getAttribute('aria-controls'));
    if (panel) panel.hidden = true;
  }
  if (searchPanel && !searchPanel.hidden) closeSearch();
  if (navigation && narrow.matches && navigation.open) navigation.open = false;
}

if (byId('branch-dialog')) {
  import('./branch.js').then(({ initBranchSelection }) => initBranchSelection({
    toast,
    closeOverlays: closeHeaderOverlays,
  }));
}

initMotion();

let languagePromise;
const loadLanguage = opts => (languagePromise ||= import('./language.js')).then(m => m.initLanguage(opts));
let initialLang = 'id';
try { initialLang = localStorage.getItem('planet-shoes:language') || 'id'; } catch { /* Optional preference only. */ }
if (initialLang === 'en') {
  loadLanguage();
} else {
  byId('language-toggle')?.addEventListener('click', () => loadLanguage({ switchNow: true }), { once: true });
  window.addEventListener('storage', event => {
    if (event.key === 'planet-shoes:language' && event.newValue === 'en') loadLanguage();
  });
}
