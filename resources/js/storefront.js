import { initNavigation, initBrandRail } from './navigation.js';
import { initMotion } from './motion.js';
import { brandNames, navigationCategories, catalogContext } from './taxonomy.js';
import { products, rupiah, findProduct, cartKey, sanitizeCart, cartTotals, filterProducts, cartStorageKey, normalizeProduct, resolveCatalogData } from './catalog.js';
import { renderProductGrid } from './components/product/ProductGrid.js';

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
let cart = [];
try { cart = sanitizeCart(JSON.parse(localStorage.getItem(cartStorageKey) || '[]')); } catch { /* Local storage may be restricted. */ }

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
function saveCart() {
  cart = sanitizeCart(cart);
  let persisted = true;
  try { localStorage.setItem(cartStorageKey, JSON.stringify(cart)); } catch { persisted = false; toast('Browser memblokir penyimpanan keranjang. Aktifkan penyimpanan situs untuk melanjutkan.'); }
  updateCartCount();
  return persisted;
}
function updateCartCount() {
  const count = cartTotals(cart).quantity;
  const countEl = byId('cart-count');
  const openCartEl = byId('open-cart');
  if (countEl) countEl.textContent = count;
  if (openCartEl) openCartEl.setAttribute('aria-label', 'Buka keranjang, ' + count + ' produk');
}
updateCartCount();
window.addEventListener('storage', event => {
  if (event.key !== cartStorageKey) return;
  try { cart = sanitizeCart(JSON.parse(event.newValue || '[]')); } catch { cart = []; }
  updateCartCount();
  if (byId('cart-page')) renderCartPage();
});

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

const previewNotice = document.querySelector('.preview-notice');
if (previewNotice) {
  try { if (sessionStorage.getItem('planet-shoes:notice-dismissed') === '1') previewNotice.hidden = true; } catch { /* Notice remains visible when storage is unavailable. */ }
  document.querySelector('[data-dismiss-notice]')?.addEventListener('click', () => {
    previewNotice.hidden = true;
    try { sessionStorage.setItem('planet-shoes:notice-dismissed', '1'); } catch { /* Closing still works for this page. */ }
  });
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

function readRealCatalogError() {
  return window.__PLANET_SHOES_CATALOG_ERROR__ || null;
}

// [TEMPORARY PREVIEW HOOK START]
const previewFlagEnabled = typeof __PRODUCT_CATALOG_PREVIEW_ENABLED__ !== 'undefined'
  ? Boolean(__PRODUCT_CATALOG_PREVIEW_ENABLED__)
  : document.documentElement.dataset.productCatalogPreview === 'true';
const previewProviderPromise = (typeof __PRODUCT_CATALOG_PREVIEW_ENABLED__ === 'undefined' || __PRODUCT_CATALOG_PREVIEW_ENABLED__) && previewFlagEnabled
  ? import('./preview/product-catalog/catalog.preview.provider.js').catch(() => null)
  : Promise.resolve(null);
// [TEMPORARY PREVIEW HOOK END]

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
  let activePreviewApi = null;
  function renderHome() {
    const sort = byId('sort').value;
    const isFiltered = Boolean(homeState.category || homeState.brand || homeState.query || sort === 'low' || sort === 'high');
    const resolved = resolveCatalogData({
      realProducts: readRealCatalogProducts(),
      realError: readRealCatalogError(),
      previewProvider: activePreviewApi?.getPreviewCatalogProducts,
      context: 'home',
      filtered: isFiltered,
    });
    const found = isFiltered
      ? filterProducts({ ...homeState, sort }, resolved.items)
      : resolved.items;
    renderProductGrid(byId('product-grid'), found, {
      createImage: createProductImage,
      formatPrice: money,
      getProductUrl: item => productUrl(item.slug || item.id),
      onPreviewOpen: (item, trigger) => activePreviewApi?.openPreviewQuickView?.(item, {
        dialog: byId('photo-dialog'),
        previewEl: byId('photo-preview'),
        openDialog,
        formatPrice: money,
        trigger,
      }),
      onPreviewAction: (item, action) => activePreviewApi?.handlePreviewProductAction?.(item, action, { toast }),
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
  byId('quick-search').addEventListener('submit', event => {
    event.preventDefault();
    location.assign('/katalog?q=' + encodeURIComponent(byId('quick-query').value.trim()));
  });
  renderHome();
  previewProviderPromise.then(api => {
    if (!api) return;
    activePreviewApi = api;
    renderHome();
  });
}

if (byId('catalog-grid')) {
  const params = new URLSearchParams(location.search);
  const form = byId('catalog-filters');
  let activeCatalogPreviewApi = null;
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
      previewProvider: activeCatalogPreviewApi?.getPreviewCatalogProducts,
      context: 'catalog',
      filtered: true,
    });
    const found = filterProducts({ category, brand, size, query, minimum, maximum, sort }, resolved.items);
    renderProductGrid(byId('catalog-grid'), found, {
      createImage: createProductImage,
      formatPrice: money,
      getProductUrl: item => productUrl(item.slug || item.id),
      onPreviewOpen: (item, trigger) => activeCatalogPreviewApi?.openPreviewQuickView?.(item, {
        dialog: byId('photo-dialog'),
        previewEl: byId('photo-preview'),
        openDialog,
        formatPrice: money,
        trigger,
      }),
      onPreviewAction: (item, action) => activeCatalogPreviewApi?.handlePreviewProductAction?.(item, action, { toast }),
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
  previewProviderPromise.then(api => {
    if (!api) return;
    activeCatalogPreviewApi = api;
    const resolved = resolveCatalogData({
      realProducts: readRealCatalogProducts(),
      realError: readRealCatalogError(),
      previewProvider: api.getPreviewCatalogProducts,
      context: 'catalog',
      filtered: true,
    });
    syncCatalogFilterOptions(resolved.items);
    renderCatalog();
  });
}

if (byId('product-page')) {
  const id = decodeURIComponent(location.pathname.split('/').filter(Boolean).at(-1));
  const product = findProduct(id);
  const page = byId('product-page');
  if (!product) {
    page.innerHTML = '<div class="empty"><h1>Produk tidak ditemukan.</h1><p>Kembali ke katalog untuk melihat koleksi contoh yang tersedia.</p><a class="button" href="/katalog">Lihat katalog</a></div>';
  } else {
    byId('product-breadcrumb').textContent = product.name;
    document.title = product.name + ' — Planet Shoes';
    page.innerHTML = '<div class="product-detail-layout"><div><div class="detail-gallery"><span class="detail-sale">' + safe(product.discount || '') + '</span></div><div class="detail-thumbnails" role="group" aria-label="Foto produk"><button type="button" data-gallery-view="front" aria-pressed="true" aria-label="Tampilan utama"></button><button type="button" data-gallery-view="zoom" aria-label="Perbesar foto produk"></button></div><p class="muted gallery-caption">' + safe(product.name) + '</p></div><section class="detail-info"><p class="eyebrow">' + safe(product.brand + ' / ' + product.category) + '</p><h1>' + safe(product.name) + '</h1><p class="detail-price"><strong>' + money(product.price) + '</strong><del>' + money(product.oldPrice) + '</del></p><p class="saving-note">Hemat ' + money(product.oldPrice - product.price) + ' dari harga retail contoh.</p><form id="detail-form"><fieldset class="size-options"><legend>Pilih ukuran contoh</legend><button class="text-button size-help" type="button" data-size-guide>Panduan ukuran</button><div class="size-buttons">' +
      product.sizes.map(size => '<label><input type="radio" name="size" value="' + safe(size) + '" required ' + (product.soldOut ? 'disabled' : '') + '><span>' + safe(size) + '</span></label>').join('') +
      '</div></fieldset><p class="muted detail-caption">Ukuran dan stok pada halaman ini adalah contoh.</p><div class="detail-buy"><div class="detail-quantity"><button type="button" data-quantity-step="-1" aria-label="Kurangi jumlah">-</button><label class="sr-only" for="detail-quantity">Jumlah</label><input id="detail-quantity" type="number" min="1" max="99" step="1" value="1" required ' + (product.soldOut ? 'disabled' : '') + '><button type="button" data-quantity-step="1" aria-label="Tambah jumlah">+</button></div><button class="button" type="submit" ' + (product.soldOut ? 'disabled' : '') + '>' + (product.soldOut ? 'Stok Habis' : 'Tambah ke keranjang') + '</button></div></form><a class="button browse-brand" href="/katalog?brand=' + encodeURIComponent(product.brand) + '">Lihat produk dari ' + safe(product.brand) + '</a><div class="detail-service"><p>Pengiriman dihitung saat checkout tersedia.</p><p>Perlu bantuan memilih ukuran? <a class="text-link" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Hubungi toko ↗</a></p></div></section></div><section class="detail-description"><div class="detail-tabs" role="tablist" aria-label="Informasi produk"><button type="button" role="tab" id="tab-description" aria-controls="panel-description" aria-selected="true" tabindex="0">Deskripsi</button><button type="button" role="tab" id="tab-details" aria-controls="panel-details" aria-selected="false" tabindex="-1">Detail produk</button><button type="button" role="tab" id="tab-shipping" aria-controls="panel-shipping" aria-selected="false" tabindex="-1">Pengiriman &amp; retur</button></div><div id="panel-description" class="detail-tab-panel" role="tabpanel" aria-labelledby="tab-description" tabindex="0"><div><h2>Tentang produk</h2><p>' + safe(product.description) + '</p></div><dl><div><dt>Brand</dt><dd>' + safe(product.brand) + '</dd></div><div><dt>Kategori</dt><dd>' + safe(product.category) + '</dd></div><div><dt>Status katalog</dt><dd>Data contoh</dd></div></dl></div><div id="panel-details" class="detail-tab-panel" role="tabpanel" aria-labelledby="tab-details" tabindex="0" hidden><p>Ukuran contoh: ' + safe(product.sizes.join(', ')) + '. Hubungi toko untuk spesifikasi dan ketersediaan terbaru.</p></div><div id="panel-shipping" class="detail-tab-panel" role="tabpanel" aria-labelledby="tab-shipping" tabindex="0" hidden><p>Checkout dan perhitungan ongkir belum tersedia. Kebijakan pengiriman dan retur mengikuti informasi resmi toko; hubungi toko sebelum memesan.</p></div></section>';
    page.querySelector('.detail-gallery').append(image(product.image, product.name));
    for (const button of page.querySelectorAll('[data-gallery-view]')) {
      button.append(image(product.image, ''));
      button.addEventListener('click', () => {
        if (button.dataset.galleryView === 'zoom') {
          byId('photo-preview').replaceChildren(image(product.image, product.name));
          openDialog(byId('photo-dialog'), button);
        }
      });
    }
    for (const button of page.querySelectorAll('[data-quantity-step]')) button.addEventListener('click', () => {
      const input = byId('detail-quantity');
      if (product.soldOut) return;
      input.value = Math.min(99, Math.max(1, (Number(input.value) || 1) + Number(button.dataset.quantityStep)));
    });
    const tabs = [...page.querySelectorAll('[role="tab"]')];
    function selectTab(tab) {
      for (const item of tabs) {
        const selected = item === tab;
        item.setAttribute('aria-selected', String(selected));
        item.tabIndex = selected ? 0 : -1;
        byId(item.getAttribute('aria-controls')).hidden = !selected;
      }
    }
    for (const tab of tabs) {
      tab.addEventListener('click', () => selectTab(tab));
      tab.addEventListener('keydown', event => {
        let next;
        if (event.key === 'ArrowRight') next = (tabs.indexOf(tab) + 1) % tabs.length;
        else if (event.key === 'ArrowLeft') next = (tabs.indexOf(tab) + tabs.length - 1) % tabs.length;
        else if (event.key === 'Home') next = 0;
        else if (event.key === 'End') next = tabs.length - 1;
        else return;
        event.preventDefault(); selectTab(tabs[next]); tabs[next].focus();
      });
    }
    byId('detail-form').addEventListener('submit', event => {
      event.preventDefault();
      const form = event.currentTarget;
      if (!form.reportValidity() || product.soldOut) return;
      const size = new FormData(form).get('size');
      const quantity = Number(byId('detail-quantity').value);
      if (!product.sizes.includes(size) || !Number.isSafeInteger(quantity) || quantity < 1 || quantity > 99) return;
      const item = cart.find(item => cartKey(item.id, item.size) === cartKey(product.id, size));
      if (item) item.quantity = Math.min(99, item.quantity + quantity);
      else cart.push({ id: product.id, size, quantity });
      if (!saveCart()) return;
      toast(product.name + ' masuk keranjang.');
      location.assign('/keranjang');
    });
  }
}

function renderCartPage() {
  const page = byId('cart-page');
  const heading = document.querySelector('[data-page="cart"] .page-heading');
  const totals = cartTotals(cart);
  byId('cart-page-count').textContent = totals.quantity ? totals.quantity + ' item dalam keranjangmu.' : 'Keranjangmu masih kosong.';
  if (heading) heading.hidden = !cart.length;
  if (!cart.length) {
    if (!page.querySelector('.cart-empty')) {
      page.innerHTML = '<div class="cart-empty"><svg class="cart-empty-icon" viewBox="0 0 24 24" width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 7.5h14l1 13H4l1-13Z"/><path d="M8.5 8V6a3.5 3.5 0 0 1 7 0v2"/></svg><h1>Keranjang masih kosong</h1><p>Pilih produk dan ukuran yang kamu perlukan, lalu tambahkan ke keranjang.</p><a class="button cart-empty-cta" href="/katalog">Mulai belanja</a></div>';
    }
    return;
  }
  page.innerHTML = '<div class="cart-layout"><section><div id="page-cart-items"></div><p class="cart-reminder">Periksa ukuran dan jumlah sebelum melanjutkan. Produk di keranjang belum dipesan.</p><button type="button" class="text-button" data-size-guide>Lihat panduan ukuran</button></section><aside class="cart-summary"><h2>Ringkasan belanja</h2><dl><div><dt>Harga retail (' + totals.quantity + ' item)</dt><dd>' + money(totals.retail) + '</dd></div><div class="cart-discount"><dt>Diskon produk</dt><dd>−' + money(totals.discount) + '</dd></div><div><dt>Subtotal</dt><dd>' + money(totals.subtotal) + '</dd></div><div><dt>Pengiriman</dt><dd>Dihitung saat checkout</dd></div><div class="cart-grand"><dt>Total sementara</dt><dd>' + money(totals.subtotal) + '</dd></div></dl><p class="checkout-unavailable">Checkout belum tersedia pada pratinjau ini.</p><a class="button" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Tanya produk ke toko ↗</a><p class="muted">Keranjang ini tidak membuat pesanan atau mengurangi stok toko.</p></aside></div>';
  for (const item of cart) {
    const product = findProduct(item.id);
    const row = document.createElement('article');
    row.className = 'cart-item';
    const key = cartKey(item.id, item.size);
    row.innerHTML = '<a class="cart-item-image" href="' + productUrl(item.id) + '"></a><div class="cart-item-info"><h2><a href="' + productUrl(item.id) + '">' + safe(product.name) + '</a></h2><p class="muted">' + safe(product.brand) + ' · ' + (item.size === 'One size' ? 'One size' : 'EU ' + safe(item.size)) + '</p><div class="quantity"><button type="button" data-change="-1" aria-label="Kurangi ' + safe(product.name) + '">−</button><span>' + item.quantity + '</span><button type="button" data-change="1" aria-label="Tambah ' + safe(product.name) + '" ' + (item.quantity >= 99 ? 'disabled' : '') + '>+</button></div></div><div class="cart-item-price"><strong>' + money(product.price * item.quantity) + '</strong><del>' + money(product.oldPrice * item.quantity) + '</del><button type="button" class="text-button" data-remove>Hapus</button></div>';
    row.querySelector('.cart-item-image').append(image(product.image, product.name));
    row.addEventListener('click', event => {
      const change = event.target.closest('[data-change]');
      const remove = event.target.closest('[data-remove]');
      if (!change && !remove) return;
      const index = cart.findIndex(item => cartKey(item.id, item.size) === key);
      if (index < 0) return;
      if (remove || cart[index].quantity + Number(change.dataset.change) <= 0) cart.splice(index, 1);
      else cart[index].quantity = Math.min(99, cart[index].quantity + Number(change.dataset.change));
      saveCart();
      renderCartPage();
      const focusTarget = page.querySelector('.quantity button') || page.querySelector('a');
      focusTarget?.focus();
    });
    byId('page-cart-items').append(row);
  }
}
if (byId('cart-page')) renderCartPage();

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
