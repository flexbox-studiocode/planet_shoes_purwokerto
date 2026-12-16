import { initNavigation, initBrandRail } from './navigation.js';
import { initMotion } from './motion.js';
import { brandNames, navigationCategories, catalogContext } from './taxonomy.js';
import { products, rupiah, findProduct, cartKey, sanitizeCart, cartTotals, filterProducts, cartStorageKey, normalizeProduct, resolveCatalogData } from './catalog.js';
import { renderProductGrid } from './components/product/ProductGrid.js';
import { renderProductDetail } from './components/product/ProductDetail.js';
import { createCartItemRow } from './components/cart/CartItem.js';
import { createCartSummary } from './components/cart/CartSummary.js';
import { renderCheckoutFlow } from './components/checkout/CheckoutFlow.js';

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
let activePreviewState = null;
let previewProviderPromise = Promise.resolve(null);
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
  const realCount = cartTotals(cart).quantity;
  const previewCount = realCount === 0 && typeof activePreviewState?.getPreviewCartSummary === 'function'
    ? activePreviewState.getPreviewCartSummary().totals.quantity
    : 0;
  const count = realCount > 0 ? realCount : previewCount;
  const countEl = byId('cart-count');
  const openCartEl = byId('open-cart');
  if (countEl) countEl.textContent = count;
  if (openCartEl) openCartEl.setAttribute('aria-label', 'Buka keranjang, ' + count + ' produk');
}
updateCartCount();
window.addEventListener('storage', event => {
  if (event.key === cartStorageKey) {
    try { cart = sanitizeCart(JSON.parse(event.newValue || '[]')); } catch { cart = []; }
    updateCartCount();
    if (byId('cart-page')) renderCartPage();
  }
  if (activePreviewState && event.key === activePreviewState.PREVIEW_CART_STORAGE_KEY) {
    updateCartCount();
    if (byId('cart-page')) renderCartPage();
  }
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
previewProviderPromise = (typeof __PRODUCT_CATALOG_PREVIEW_ENABLED__ === 'undefined' || __PRODUCT_CATALOG_PREVIEW_ENABLED__) && previewFlagEnabled
  ? import('./preview/product-catalog/catalog.preview.provider.js').catch(() => null)
  : Promise.resolve(null);
previewProviderPromise.then(api => {
  if (!api?.previewShoppingState) return;
  activePreviewState = api.previewShoppingState;
  updateCartCount();
  if (byId('cart-page') && !cart.length) renderCartPage();
});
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
      onQuickView: (item, trigger) => activePreviewApi?.openPreviewQuickView?.(item, {
        dialog: byId('photo-dialog'),
        previewEl: byId('photo-preview'),
        openDialog,
        formatPrice: money,
        trigger,
      }),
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
      onQuickView: (item, trigger) => activeCatalogPreviewApi?.openPreviewQuickView?.(item, {
        dialog: byId('photo-dialog'),
        previewEl: byId('photo-preview'),
        openDialog,
        formatPrice: money,
        trigger,
      }),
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
  (async () => {
    const id = decodeURIComponent(location.pathname.split('/').filter(Boolean).at(-1));
    const page = byId('product-page');
    const normalizedReal = readRealCatalogProducts().map(normalizeProduct).filter(item => item && !item.isPreview);
    let product = normalizedReal.find(item => item.id === id || item.slug === id) || null;

    if (!product) {
      const api = await previewProviderPromise;
      const rawPreview = api?.findPreviewCatalogProduct?.(id);
      if (rawPreview) product = normalizeProduct({ ...rawPreview, isPreview: true });
    }

    if (!product) {
      page.innerHTML = '<div class="empty"><h1>Produk tidak ditemukan.</h1><p>Kembali ke katalog untuk melihat koleksi yang tersedia.</p><a class="button" href="/katalog">Lihat katalog</a></div>';
      return;
    }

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
      onAddToCart({ product: item, size, color, quantity }) {
        if (item.isPreview) {
          if (!activePreviewState) return;
          const res = activePreviewState.addToPreviewCart({ productId: item.id, size, color, quantity });
          if (!res.ok) {
            toast('Ukuran yang dipilih sedang habis.');
            return;
          }
          updateCartCount();
          toast(item.name + ' masuk keranjang pratinjau.');
          location.assign('/keranjang');
          return;
        }
        const existing = cart.find(entry => cartKey(entry.id, entry.size) === cartKey(item.id, size));
        if (existing) existing.quantity = Math.min(99, existing.quantity + quantity);
        else cart.push({ id: item.id, size, quantity });
        if (!saveCart()) return;
        toast(item.name + ' masuk keranjang.');
        location.assign('/keranjang');
      },
      onBuyNow({ product: item, size, color, quantity }) {
        if (item.isPreview) {
          if (!activePreviewState) return;
          const direct = activePreviewState.setPreviewBuyNow({ productId: item.id, size, color, quantity });
          if (!direct) {
            toast('Produk atau ukuran ini tidak tersedia.');
            return;
          }
          const prevCheckout = activePreviewState.readPreviewCheckout();
          activePreviewState.savePreviewCheckout({ ...prevCheckout, step: 'shipping', orderSnapshot: null, confirmedCheck: false });
          location.assign('/checkout?mode=buy-now');
          return;
        }
        const existing = cart.find(entry => cartKey(entry.id, entry.size) === cartKey(item.id, size));
        if (existing) existing.quantity = Math.min(99, existing.quantity + quantity);
        else cart.push({ id: item.id, size, quantity });
        if (!saveCart()) return;
        location.assign('/checkout');
      },
    });
  })();
}

function renderCartPage() {
  const page = byId('cart-page');
  if (!page) return;
  const heading = document.querySelector('[data-page="cart"] .page-heading');
  const usingRealCart = cart.length > 0;
  const previewSummary = !usingRealCart && activePreviewState ? activePreviewState.getPreviewCartSummary() : null;
  const isPreviewCart = !usingRealCart && Boolean(previewSummary && previewSummary.items.length > 0);
  const activeLines = usingRealCart
    ? cart.map(item => {
        const product = findProduct(item.id);
        return product ? { ...item, ...product, key: cartKey(item.id, item.size), maxQuantity: 99 } : null;
      }).filter(Boolean)
    : isPreviewCart
      ? previewSummary.items
      : [];
  const totals = usingRealCart
    ? cartTotals(cart)
    : isPreviewCart
      ? previewSummary.totals
      : { quantity: 0, retail: 0, subtotal: 0, discount: 0 };

  byId('cart-page-count').textContent = totals.quantity ? totals.quantity + ' item dalam keranjangmu.' : 'Keranjangmu masih kosong.';
  if (heading) heading.hidden = activeLines.length === 0;

  if (!activeLines.length) {
    page.innerHTML = '<div class="cart-empty"><svg class="cart-empty-icon" viewBox="0 0 24 24" width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 7.5h14l1 13H4l1-13Z"/><path d="M8.5 8V6a3.5 3.5 0 0 1 7 0v2"/></svg><h1>Keranjang masih kosong</h1><p>Pilih produk dan ukuran yang kamu perlukan, lalu tambahkan ke keranjang.</p><a class="button cart-empty-cta" href="/katalog">Mulai belanja</a></div>';
    return;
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
      productUrl: productUrl(line.slug || line.id),
      maxQuantity: line.maxQuantity || 99,
      onQuantityChange(delta) {
        if (isPreviewCart && activePreviewState) {
          activePreviewState.updatePreviewCartQuantity(line.key, delta);
          updateCartCount();
        } else {
          const index = cart.findIndex(entry => cartKey(entry.id, entry.size) === line.key);
          if (index < 0) return;
          if (cart[index].quantity + delta <= 0) cart.splice(index, 1);
          else cart[index].quantity = Math.min(99, cart[index].quantity + delta);
          saveCart();
        }
        renderCartPage();
        (page.querySelector('.quantity button') || page.querySelector('a'))?.focus();
      },
      onRemove() {
        if (isPreviewCart && activePreviewState) {
          activePreviewState.removePreviewCartItem(line.key);
          updateCartCount();
        } else {
          const index = cart.findIndex(entry => cartKey(entry.id, entry.size) === line.key);
          if (index >= 0) cart.splice(index, 1);
          saveCart();
        }
        renderCartPage();
        (page.querySelector('.quantity button') || page.querySelector('a'))?.focus();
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
    checkoutEnabled: isPreviewCart,
    checkoutUrl: '/checkout',
    isPreview: isPreviewCart,
    onResetPreview() {
      activePreviewState?.resetAllPreviewShoppingState();
      updateCartCount();
      renderCartPage();
      toast('Keranjang pratinjau telah dikosongkan.');
    },
  });

  layout.append(leftCol, summaryAside);
  page.replaceChildren(layout);
}
if (byId('cart-page')) {
  renderCartPage();
}

// [TEMPORARY PREVIEW CHECKOUT HOOK START]
if (byId('checkout-preview-page')) {
  (async () => {
    const container = byId('checkout-preview-page');
    const api = await previewProviderPromise;
    const stateApi = api?.previewShoppingState;
    if (!stateApi) {
      container.innerHTML = '<div class="empty"><h1>Checkout pratinjau tidak aktif.</h1><p>Aktifkan mode pratinjau katalog untuk melihat alur checkout demonstrasi.</p><a class="button" href="/katalog">Kembali ke katalog</a></div>';
      return;
    }

    const params = new URLSearchParams(location.search);
    const isBuyNow = params.get('mode') === 'buy-now';
    const items = isBuyNow ? stateApi.readPreviewBuyNow() : stateApi.getPreviewCartSummary().items;
    const totals = stateApi.computePreviewTotals(items);
    const savedState = stateApi.readPreviewCheckout();
    const urlStep = params.get('step');
    const resolvedStep = urlStep || (savedState.step && savedState.step !== 'confirmed' && savedState.step !== 'waiting' ? savedState.step : 'shipping');
    const branchMod = await import('./branch.js');
    const branchId = branchMod.readPreferredBranch();
    const branchName = branchId && branchMod.BRANCHES[branchId] ? branchMod.BRANCHES[branchId].name : 'Planet Shoes Purwokerto';

    renderCheckoutFlow(container, {}, {
      createImage: createProductImage,
      formatPrice: money,
      branchName,
      mode: isBuyNow ? 'buy-now' : 'cart',
      items,
      totals,
      generateOrderCode: () => stateApi.createPreviewOrderCode(),
      initialState: {
        ...savedState,
        orderSnapshot: (resolvedStep === 'waiting' || resolvedStep === 'confirmed') ? savedState.orderSnapshot : null,
        step: resolvedStep,
      },
      onStateChange(nextState) {
        stateApi.savePreviewCheckout(nextState);
      },
      onDemoOrderConfirmed({ mode: orderMode }) {
        if (orderMode === 'buy-now') {
          stateApi.clearPreviewBuyNow();
        } else {
          stateApi.clearPreviewCart();
        }
        updateCartCount();
      },
      onResetDemo() {
        stateApi.resetAllPreviewShoppingState();
        updateCartCount();
      },
      toast,
    });
  })();
}
// [TEMPORARY PREVIEW CHECKOUT HOOK END]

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
