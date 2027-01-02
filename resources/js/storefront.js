import './cookie-consent.js';
import { initNavigation, initBrandRail, initRailScrollbar } from './navigation.js';
import { readBrandLogoMap, buildBrandList, isManagedLogo } from './brand-logo-map.js';
import { initCustomerNotifications } from './notifications.js';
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
import { renderPagination } from './components/product/Pagination.js';
import { createProductPlaceholder } from './components/product/ProductPlaceholder.js';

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

function image(file, alt = '', className = '', { eager = false, width = null, height = null } = {}) {
  const img = document.createElement('img');
  img.alt = alt;
  img.className = className;
  if (Number.isFinite(Number(width)) && Number(width) > 0 && Number.isFinite(Number(height)) && Number(height) > 0) {
    img.width = Number(width);
    img.height = Number(height);
  }
  img.loading = eager ? 'eager' : 'lazy';
  img.fetchPriority = eager ? 'auto' : 'low';
  img.decoding = 'async';
  const src = preferredAsset(file);
  if (src) img.src = src;
  markLoadedOnReady(img);
  return img;
}

function hydrateImages() {
  for (const img of document.querySelectorAll('img[data-asset]')) {
    if (!img.hasAttribute('decoding')) img.decoding = 'async';
    // Offscreen content and closed dialogs should not compete with the page hero.
    if (!img.hasAttribute('loading') && (!img.closest('.site-header, .hero-carousel') || img.closest('[hidden], dialog:not([open])'))) img.loading = 'lazy';
    if (img.loading === 'lazy') img.fetchPriority = 'low';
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
  const params = new URLSearchParams(location.search);
  complaintDraft.elements.order.value = (params.get('pesanan') || '').slice(0, 64);
  if ((params.get('topik') || '').trim().toLowerCase() === 'refund' && complaintDraft.elements.topic) {
    const refundOption = [...complaintDraft.elements.topic.options].find(opt => /refund/i.test(opt.value) || /refund/i.test(opt.text));
    if (refundOption) complaintDraft.elements.topic.value = refundOption.value;
  }
  const result = byId('complaint-result');
  const link = byId('complaint-whatsapp');
  const formRegion = byId('complaint-form-region');
  const heading = byId('complaint-heading');
  byId('complaint-edit').addEventListener('click', () => {
    result.hidden = true;
    formRegion.hidden = false;
    heading.hidden = false;
    complaintDraft.elements.name.focus();
  });
  complaintDraft.addEventListener('submit', event => {
    event.preventDefault();
    const fields = new FormData(complaintDraft);
    const message = [
      'Halo Planet Shoes, saya membutuhkan bantuan.',
      'Cabang: ' + activeBranchName(),
      'Nama: ' + fields.get('name'),
      'Email: ' + fields.get('email'),
      'Topik: ' + fields.get('topic'),
      'Nomor pesanan: ' + (fields.get('order') || '—'),
      'Rincian: ' + fields.get('message'),
    ].join('\n');
    link.href = 'https://wa.me/628981103354?text=' + encodeURIComponent(message);
    byId('complaint-result-order').textContent = fields.get('order') ? 'Pesanan ' + fields.get('order') : 'Pengaduan umum';
    byId('complaint-result-topic').textContent = fields.get('topic');
    byId('complaint-result-summary').textContent = fields.get('topic');
    byId('complaint-result-message').textContent = fields.get('message');
    byId('complaint-result-author').textContent = 'Disiapkan oleh ' + fields.get('name');
    formRegion.hidden = true;
    heading.hidden = true;
    result.hidden = false;
    byId('complaint-result-title').focus({ preventScroll: true });
    window.scrollTo({ top: 0, behavior: 'instant' });
  });
}
function activeBranchName() {
  let branchId = document.documentElement.dataset.preferredBranch || '';
  if (!branchId) {
    try { branchId = localStorage.getItem('planet_shoes_preferred_branch') || ''; } catch { /* Optional preference only. */ }
  }
  return branchId === 'purbalingga' ? 'Planet Shoes Purbalingga' : 'Planet Shoes Purwokerto';
}

const sizeGuideReturn = byId('size-guide-return');
if (sizeGuideReturn && document.referrer) {
  const previous = new URL(document.referrer);
  if (previous.origin === location.origin && previous.pathname.startsWith('/produk/')) sizeGuideReturn.href = previous.href;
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

const mobileStorefront = matchMedia('(max-width: 760px)');
const mobileMenu = byId('mobile-nav-dialog');
const menuTrigger = document.querySelector('.navigation > summary');
const layoutLink = document.querySelector('.section-six-layout-link');
const accountHelpBox = document.querySelector('.account-help-box');
const accountSidebar = document.querySelector('.account-hub-sidebar');
const accountGrid = document.querySelector('.account-hub-grid');
const accountArt = document.querySelector('[data-page="login"] .account-art');
const accountContent = document.querySelector('[data-page="login"] .account-content');
const layoutReturn = document.querySelector('.phase-four-layout-return');
const profileLayoutLink = document.querySelector('.phase-four-secondary-layout');
const contactLayoutLink = document.querySelector('.phase-four-contact-layout');
function syncMobileHeader() {
  if (accountHelpBox && accountSidebar && accountGrid) {
    if (mobileStorefront.matches) accountGrid.append(accountHelpBox);
    else accountSidebar.append(accountHelpBox);
  }
  if (!mobileStorefront.matches && mobileMenu?.open) mobileMenu.close();
  if (menuTrigger) {
    if (mobileStorefront.matches) {
      menuTrigger.setAttribute('aria-haspopup', 'dialog');
      menuTrigger.setAttribute('aria-expanded', String(Boolean(mobileMenu?.open)));
    } else {
      menuTrigger.removeAttribute('aria-haspopup');
      menuTrigger.removeAttribute('aria-expanded');
    }
  }
  const page = document.body.dataset.page;
  const mobile = mobileStorefront.matches;
  const view = new URLSearchParams(location.search).get('tampilan');
  const section = location.hash.slice(1);
  const compactAccount = page === 'profile' && ['pesanan', 'alamat'].includes(section);
  const supportsCompact = ['home', 'login', 'about', 'events', 'complaint'].includes(page) || compactAccount;
  const compact = mobile && page === 'home' && view === 'ringkas';
  const compactOrder = mobile && page === 'profile' && section === 'pesanan' && view === 'ringkas';
  const compactAddress = mobile && page === 'profile' && section === 'alamat' && view === 'ringkas';
  const collectionProfile = mobile && page === 'about' && ['ringkas', 'profil'].includes(view);
  const officialComplaint = mobile && page === 'complaint' && view === 'kontak';
  const legacyHeader = mobile && (
    (['login', 'about', 'events', 'complaint'].includes(page) && view === 'ringkas')
    || compactOrder || officialComplaint
  );
  document.body.classList.toggle('phase-four-compact-header', legacyHeader);
  document.body.classList.toggle('phase-four-compact-orders', compactOrder);
  document.body.classList.toggle('phase-four-compact-addresses', compactAddress);
  document.body.classList.toggle('phase-four-collection-profile', collectionProfile);
  document.body.classList.toggle('phase-four-official-complaint', officialComplaint);
  if (accountArt && accountContent) {
    if (legacyHeader) accountContent.after(accountArt);
    else accountContent.before(accountArt);
  }
  const alternate = legacyHeader || compactAddress || collectionProfile;
  const layoutPath = new URL(location.href);
  layoutPath.searchParams.delete('tampilan');
  if (layoutReturn) {
    layoutReturn.hidden = !alternate;
    layoutReturn.href = layoutPath.pathname + layoutPath.search + layoutPath.hash;
  }
  if (profileLayoutLink) profileLayoutLink.hidden = !mobile || page !== 'about' || collectionProfile;
  if (contactLayoutLink) contactLayoutLink.hidden = !mobile || page !== 'complaint' || officialComplaint;
  const layoutChanged = document.body.classList.contains('section-six-compact-home') !== compact;
  document.body.classList.toggle('section-six-compact-home', compact);
  if (layoutLink) {
    layoutLink.hidden = !mobile || !supportsCompact;
    if (!compact && !alternate) layoutPath.searchParams.set('tampilan', 'ringkas');
    layoutLink.href = layoutPath.pathname + layoutPath.search + layoutPath.hash;
    layoutLink.textContent = compact || alternate ? 'Tampilan lengkap' : 'Tampilan ringkas';
  }
  if (layoutChanged) document.dispatchEvent(new Event('storefront:home-layout-changed'));
}
syncMobileHeader();
mobileStorefront.addEventListener('change', syncMobileHeader);
window.addEventListener('hashchange', syncMobileHeader);
window.addEventListener('popstate', syncMobileHeader);
document.addEventListener('storefront:account-section-changed', syncMobileHeader);
if (mobileMenu && menuTrigger) {
  menuTrigger.addEventListener('click', event => {
    if (!mobileStorefront.matches) return;
    event.preventDefault();
    if (mobileMenu.open) mobileMenu.close();
    else openDialog(mobileMenu, menuTrigger);
  });
  mobileMenu.addEventListener('close', () => menuTrigger.setAttribute('aria-expanded', 'false'));
  mobileMenu.addEventListener('click', event => {
    if (event.target.closest('a[href]')) mobileMenu.close();
  });
  for (const group of mobileMenu.querySelectorAll('.section-six-menu-group')) {
    group.addEventListener('toggle', () => {
      if (group.open) {
        for (const other of mobileMenu.querySelectorAll('.section-six-menu-group[open]')) {
          if (other !== group) other.open = false;
        }
      }
    });
  }
}

function syncMobileNavigation() {
  const page = document.body.dataset.page;
  const section = ['catalog', 'product', 'categories', 'brands', 'cart', 'checkout', 'checkout-login', 'sizeguide'].includes(page)
    ? 'catalog'
    : ['event', 'events'].includes(page)
      ? 'event'
      : ['login', 'register', 'profile', 'forgot-password', 'reset-password', 'order-status'].includes(page) || location.pathname.startsWith('/akun')
        ? 'account'
        : page === 'home' ? 'home' : '';
  for (const link of document.querySelectorAll('[data-mobile-section]')) {
    if (link.dataset.mobileSection === section) link.setAttribute('aria-current', 'page');
    else link.removeAttribute('aria-current');
  }
}

function syncActiveNav() {
  syncMobileNavigation();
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
  for (const link of document.querySelectorAll('#mobile-nav-dialog [data-mobile-nav-link]')) {
    const target = link.dataset.mobileNavLink;
    const isActive = target === '/brand'
      ? currentPath === '/brand' || (currentPath === '/katalog' && Boolean(currentParams.get('brand')))
      : currentPath === target;
    if (isActive) link.setAttribute('aria-current', 'page');
    else link.removeAttribute('aria-current');
  }
}

const searchToggle = byId('open-search');
const searchPanel = byId('header-search');
const siteHeader = document.querySelector('.site-header');
const searchPanelBody = searchPanel?.querySelector('.header-search-panel');
const searchBackdrop = searchPanel?.querySelector('[data-search-backdrop]');
let searchRaf = 0;
let searchCloseTimer = 0;
function positionSearch() {
  if (!searchPanel || searchPanel.hidden) return;
  const bottom = siteHeader ? siteHeader.getBoundingClientRect().bottom : (searchToggle ? searchToggle.getBoundingClientRect().bottom : 80);
  searchPanel.style.setProperty('--search-top', Math.max(0, Math.round(bottom)) + 'px');
}
function schedulePositionSearch() {
  if (searchRaf || !searchPanel || searchPanel.hidden) return;
  searchRaf = requestAnimationFrame(() => {
    searchRaf = 0;
    positionSearch();
  });
}
function openSearch() {
  if (!searchPanel || !searchToggle) return;
  clearTimeout(searchCloseTimer);
  searchCloseTimer = 0;
  searchPanel.classList.remove('is-closing');
  document.dispatchEvent(new CustomEvent('navigation:close-panels'));
  searchPanel.hidden = false;
  positionSearch();
  searchToggle.setAttribute('aria-expanded', 'true');
  window.addEventListener('resize', schedulePositionSearch, { passive: true });
  window.addEventListener('scroll', schedulePositionSearch, { passive: true });
  byId('query')?.focus({ preventScroll: true });
}
function closeSearch(restoreFocus = false, immediate = false) {
  if (!searchPanel || !searchToggle) return;
  searchToggle.setAttribute('aria-expanded', 'false');
  window.removeEventListener('resize', schedulePositionSearch);
  window.removeEventListener('scroll', schedulePositionSearch);
  if (restoreFocus) searchToggle.focus({ preventScroll: true });
  if (searchPanel.hidden) {
    clearTimeout(searchCloseTimer);
    searchCloseTimer = 0;
    searchPanel.classList.remove('is-closing');
    return;
  }
  const instant = immediate || matchMedia('(prefers-reduced-motion: reduce)').matches;
  clearTimeout(searchCloseTimer);
  searchCloseTimer = 0;
  if (instant) {
    searchPanel.classList.remove('is-closing');
    searchPanel.hidden = true;
    return;
  }
  searchPanel.classList.add('is-closing');
  searchCloseTimer = setTimeout(() => {
    searchCloseTimer = 0;
    searchPanel.hidden = true;
    searchPanel.classList.remove('is-closing');
  }, 180);
}
if (searchToggle && searchPanel) {
  searchToggle.addEventListener('click', () => {
    if (!searchPanel.hidden && !searchPanel.classList.contains('is-closing')) { closeSearch(); return; }
    openSearch();
  });
  searchBackdrop?.addEventListener('click', () => closeSearch());
  searchPanel.addEventListener('click', event => {
    if (event.target.closest('a[href]')) closeSearch(false, true);
  });
  document.addEventListener('navigation:panel-opened', () => {
    if (!searchPanel.hidden) closeSearch(false, true);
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
  if (dialog === mobileMenu) menuTrigger?.setAttribute('aria-expanded', 'true');
}

function isCustomerAuthenticated() {
  return document.body.dataset.customerAuthenticated === 'true';
}

/**
 * Checkout and order creation are for signed-in customers only. Guests keep
 * the cart, but every checkout entry point pops this dialog instead of
 * navigating. The backend still enforces the rule server-side.
 */
function openLoginDialog(trigger = null) {
  const dialog = byId('login-required-dialog');
  if (!dialog) return false;
  openDialog(dialog, trigger);
  return true;
}

document.addEventListener('click', event => {
  const link = event.target.closest('[data-requires-login]');
  if (!link || isCustomerAuthenticated()) return;
  event.preventDefault();
  openLoginDialog(link);
});

document.addEventListener('click', event => {
  const sizeGuideTrigger = event.target.closest('[data-size-guide]');
  if (sizeGuideTrigger) openDialog(byId('size-dialog'), sizeGuideTrigger);
  const branchHero = event.target.closest('[data-hero-branch-link]');
  if (branchHero && mobileMenu && matchMedia('(max-width: 760px)').matches) {
    const branchLabel = mobileMenu.querySelector('[data-mobile-menu-branch-label]');
    if (branchLabel) {
      event.preventDefault();
      const branchGroup = branchLabel.closest('details');
      if (branchGroup) branchGroup.open = true;
      openDialog(mobileMenu, branchHero);
      branchLabel.closest('.mobile-nav-branch-block')?.scrollIntoView({ block: 'nearest' });
    }
  }
  if (navigation && narrow.matches && navigation.open && !navigation.contains(event.target)) navigation.open = false;
  if (searchPanel && searchToggle && !searchPanel.hidden && !searchPanel.classList.contains('is-closing') && !(searchPanelBody ? searchPanelBody.contains(event.target) : searchPanel.contains(event.target)) && !searchToggle.contains(event.target)) closeSearch();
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
  if (dialog.id !== 'branch-dialog') {
    dialog.addEventListener('click', event => {
      const rect = dialog.getBoundingClientRect();
      if (event.target === dialog && (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom)) dialog.close();
    });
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

function createProductImage(product, kind = 'card') {
  if (product?.imageUrl) {
    const img = document.createElement('img');
    const photo = product.storefrontImage;
    img.alt = kind === 'thumbnail' ? '' : (photo?.alt || product.name || '');
    if (kind === 'thumbnail') {
      img.width = 76;
      img.height = 76;
    } else if (Number.isFinite(Number(photo?.width)) && Number(photo.width) > 0 && Number.isFinite(Number(photo?.height)) && Number(photo.height) > 0) {
      img.width = Number(photo.width);
      img.height = Number(photo.height);
    } else {
      img.width = 640;
      img.height = 640;
    }
    img.loading = kind === 'detail' ? 'eager' : 'lazy';
    if (kind === 'detail') img.fetchPriority = 'high';
    img.decoding = 'async';
    if (photo?.srcset && (kind === 'card' || kind === 'detail')) {
      img.sizes = kind === 'detail' ? '(max-width: 760px) calc(100vw - 40px), (max-width: 1280px) 50vw, 640px' : '(max-width: 760px) 45vw, 248px';
      img.srcset = photo.srcset;
    }
    img.src = (kind === 'thumbnail' ? photo?.thumbnail : kind === 'zoom' ? photo?.original : photo?.src) || product.imageUrl;
    img.addEventListener('error', () => {
      img.replaceWith(createProductPlaceholder(kind));
    }, { once: true });
    markLoadedOnReady(img);
    return img;
  }
  if (product?.image && preferredAsset(product.image)) {
    return image(product.image, kind === 'thumbnail' ? '' : (product?.name || ''));
  }
  return createProductPlaceholder(kind);
}

let activePhotoLightboxKeyHandler = null;
function previewProductPhoto(product, trigger, galleryContext = null) {
  const preview = byId('photo-preview');
  const dialog = byId('photo-dialog');
  if (!preview || !dialog) return;
  if (activePhotoLightboxKeyHandler) {
    window.removeEventListener('keydown', activePhotoLightboxKeyHandler);
    activePhotoLightboxKeyHandler = null;
  }
  const slides = Array.isArray(galleryContext?.slides) && galleryContext.slides.length > 1
    ? galleryContext.slides
    : null;
  if (!slides) {
    const photo = createProductImage(product, 'zoom');
    photo.loading = 'eager';
    preview.replaceChildren(photo);
    openDialog(dialog, trigger);
    return;
  }
  let currentIndex = Math.max(0, Math.min(slides.length - 1, Number(galleryContext.index) || 0));
  const counter = document.createElement('span');
  counter.className = 'photo-lightbox-counter';
  counter.setAttribute('aria-live', 'polite');
  const prevBtn = document.createElement('button');
  prevBtn.type = 'button';
  prevBtn.className = 'photo-lightbox-nav is-prev';
  prevBtn.setAttribute('aria-label', 'Foto sebelumnya');
  prevBtn.textContent = '‹';
  const nextBtn = document.createElement('button');
  nextBtn.type = 'button';
  nextBtn.className = 'photo-lightbox-nav is-next';
  nextBtn.setAttribute('aria-label', 'Foto berikutnya');
  nextBtn.textContent = '›';
  const renderCurrent = () => {
    const photo = createProductImage(slides[currentIndex], 'zoom');
    photo.loading = 'eager';
    counter.textContent = `${currentIndex + 1} / ${slides.length}`;
    preview.replaceChildren(photo, prevBtn, nextBtn, counter);
  };
  const step = delta => {
    currentIndex = (currentIndex + delta + slides.length) % slides.length;
    renderCurrent();
  };
  prevBtn.addEventListener('click', () => step(-1));
  nextBtn.addEventListener('click', () => step(1));
  activePhotoLightboxKeyHandler = event => {
    if (!dialog.open) return;
    if (event.key === 'ArrowLeft') { event.preventDefault(); step(-1); }
    else if (event.key === 'ArrowRight') { event.preventDefault(); step(1); }
  };
  window.addEventListener('keydown', activePhotoLightboxKeyHandler);
  dialog.addEventListener('close', () => {
    if (activePhotoLightboxKeyHandler) {
      window.removeEventListener('keydown', activePhotoLightboxKeyHandler);
      activePhotoLightboxKeyHandler = null;
    }
  }, { once: true });
  renderCurrent();
  openDialog(dialog, trigger);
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

let normalizedCatalogSource;
let normalizedCatalogItems;
function getRealCatalog() {
  const source = readRealCatalogProducts();
  if (source !== normalizedCatalogSource) {
    normalizedCatalogSource = source;
    normalizedCatalogItems = source.map(normalizeProduct).filter(Boolean);
  }
  return normalizedCatalogItems;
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
  const managed = readBrandLogoMap();
  // Managed (CMS-uploaded) logo wins over the bundled static artwork.
  const logoFor = name => managed[name] || additionalBrandLogos[name] || null;
  const result = baseBrands.map(([name, file]) => [name, logoFor(name) || file]);
  for (const name of brandNames) {
    if (!result.some(([brand]) => brand === name)) result.push([name, logoFor(name)]);
  }
  for (const name of Object.keys(managed)) {
    if (!result.some(([brand]) => brand === name)) result.push([name, managed[name]]);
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

const extraCategoryArtwork = {
  'Trail Run': ['9316bf398f255733.png', 'TRAIL RUN'],
  Tennis: ['5c90f548f66cd544.png', 'TENNIS'],
  Spike: ['8369ec242a000a10.png', 'SPIKE'],
  Padel: ['5a77f2fc26d26303.png', 'PADEL'],
  'Mini Soccer': ['a7db50e53d7bed99.png', 'MINISOCCER'],
  Hyrox: ['eb9c98707d255394.png', 'HYROX'],
  Badminton: ['6721bf05d93ef52a.png', 'BADMINTON'],
  'T-Shirt': ['87191355c9eb2799.png', 'T-SHIRT'],
  Jaket: ['2e76fea07027cc32.png', 'JACKET'],
  Celana: ['9774a3dbfa048bd9.png', 'PANTS'],
  'Kaos Kaki': ['f858cb4836a129c1.png', 'SOCKS'],
  Tas: ['97932a27e61111fe.png', 'BAGS'],
  Bola: ['70c406f6d1347ef0.png', 'BALLS'],
};

function whenNearOrIdle(el, task, fallbackMs = 1800) {
  let ran = false;
  const run = () => {
    if (ran) return;
    ran = true;
    task();
  };
  if (!el || document.body.dataset.page !== 'home' || !('IntersectionObserver' in window)) {
    run();
    return;
  }
  const io = new IntersectionObserver(entries => {
    if (entries.some(e => e.isIntersecting)) {
      io.disconnect();
      run();
    }
  }, { rootMargin: '450px 0px' });
  io.observe(el);
  if ('requestIdleCallback' in window) {
    requestIdleCallback(() => { io.disconnect(); run(); }, { timeout: fallbackMs });
  } else {
    setTimeout(() => { io.disconnect(); run(); }, fallbackMs);
  }
}

if (byId('brand-list') || byId('brand-directory')) {
  const brandTarget = byId('brand-list') || byId('brand-directory');
  whenNearOrIdle(brandTarget, () => {
    import('./brand-logos.js').then(({ additionalBrandLogos, brandLogoDimensions, croppedBrandLogos, createBrandWordmark }) => {
      const brands = buildBrandsList(additionalBrandLogos);
      const brandList = byId('brand-list');
      if (brandList) {
        const fragment = document.createDocumentFragment();
        for (const [index, [brand, file]] of brands.entries()) {
          const link = document.createElement('a');
          link.href = '/brand?brand=' + encodeURIComponent(brand);
          link.className = 'brand-tile brand-' + brand.toLowerCase().replaceAll(' ', '-');
          link.setAttribute('aria-label', 'Lihat koleksi ' + brand);
          if (file) {
            const dims = brandLogoDimensions[brand];
            let logo;
            if (isManagedLogo(file)) {
              logo = document.createElement('img');
              logo.alt = brand;
              logo.className = 'brand-logo brand-logo--managed';
              logo.loading = index < 12 ? 'eager' : 'lazy';
              logo.decoding = 'async';
              logo.src = file;
              markLoadedOnReady(logo);
            } else {
              logo = image(file, brand, additionalBrandLogos[brand] ? 'brand-logo' : '', { eager: index < 12, ...(dims ? { width: dims[0], height: dims[1] } : {}) });
            }
            if (croppedBrandLogos.includes(brand)) {
              const logoWindow = document.createElement('span');
              logoWindow.className = 'brand-logo-window';
              logoWindow.append(logo);
              link.append(logoWindow);
            } else link.append(logo);
          } else {
            link.append(createBrandWordmark(brand));
          }
          fragment.append(link);
        }
        brandList.replaceChildren(fragment);
        initBrandRail(brandList);
        initRailScrollbar(brandList, byId('brand-scrollbar'));
      }
      if (byId('brand-directory')) {
        import('./brands.js').then(({ initBrands }) => initBrands({ image, brands, catalog: getRealCatalog(), createProductImage, formatPrice: money, onQuickView: previewProductPhoto }));
      }
    });
  }, 2200);
}

if (byId('category-grid')) {
  const grid = byId('category-grid');
  whenNearOrIdle(grid, () => {
    const tileScales = new WeakMap();
    const categoryResize = new ResizeObserver(entries => {
      for (const entry of entries) {
        const scale = String(Math.round(Math.min(1, entry.contentRect.width / 220) * 1000) / 1000);
        if (tileScales.get(entry.target) === scale) continue;
        tileScales.set(entry.target, scale);
        entry.target.style.setProperty('--category-scale', scale);
      }
    });
    const fragment = document.createDocumentFragment();
    function appendCategoryTile(label, category, file, title, extra = false) {
      const link = document.createElement('a');
      if (extra) link.className = 'category-extra';
      link.href = '/katalog?category=' + encodeURIComponent(category);
      const tile = document.createElement('div');
      if (file) {
        tile.className = 'category-image';
        tile.append(image(file));
        const panel = document.createElement('span');
        panel.className = 'category-glass';
        panel.append(image('9c9ab18ddae9b115.svg'));
        const text = document.createElement('strong');
        text.textContent = title;
        panel.append(text);
        tile.append(panel);
        categoryResize.observe(tile);
      } else {
        tile.className = 'category-image category-image-text';
        tile.textContent = label;
      }
      const caption = document.createElement('span');
      caption.textContent = label;
      link.append(tile, caption);
      fragment.append(link);
    }
    for (const [label, category, file, title] of categories) {
      appendCategoryTile(label, category, file, title, false);
    }
    const illustrated = new Set(categories.map(([, value]) => value));
    const remaining = navigationCategories.filter(item => !illustrated.has(item.value));
    if (document.body.dataset.page === 'home') {
      // Preserve the ten illustrated Figma tiles, then expose the remaining categories.
      for (const category of remaining) {
        const [file, title] = extraCategoryArtwork[category.value] || [];
        appendCategoryTile(category.label, category.value, file, title, true);
      }
    } else {
      for (const category of remaining.filter(item => extraCategoryArtwork[item.value])) {
        const [file, title] = extraCategoryArtwork[category.value];
        appendCategoryTile(category.label, category.value, file, title, false);
      }
    }
    [...fragment.children].forEach((link, index) => {
      const column = index < 10 ? index % 5 + 1 : 6 + Math.floor((index - 10) / 2);
      const row = index < 10 ? Math.floor(index / 5) + 1 : (index - 10) % 2 + 1;
      link.style.setProperty('--category-column', column);
      link.style.setProperty('--category-row', row);
    });
    grid.replaceChildren(fragment);
    import('./category-rail.js').then(({ initCategoryRail }) => initCategoryRail());
  }, 2000);
}

if (byId('category-directory-groups')) {
  import('./category-rail.js').then(({ initCategoryDirectory }) => {
    initCategoryDirectory();
  });
}

if (byId('product-grid')) {
  const originalHome = matchMedia('(max-width: 760px), (min-width: 1280px)');
  const homeState = { category: '', brand: '', query: '', page: 1 };
  const tabs = ['Semua Produk', 'Lifestyle', 'Running', 'Aksesoris', 'Sepak Bola', 'Futsal', 'Mini Soccer', 'Voli', 'Basket'];
  const filtersEl = byId('filters');
  const tabFragment = document.createDocumentFragment();
  tabs.forEach((label, index) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = label;
    button.dataset.filter = index ? label : '';
    button.addEventListener('click', () => {
      homeState.category = button.dataset.filter;
      homeState.page = 1;
      renderHome();
    });
    tabFragment.append(button);
  });
  filtersEl.append(tabFragment);
  const resolved = resolveCatalogData({
    realProducts: readRealCatalogProducts(),
    realError: readRealCatalogError(),
  });
  const homeTotalInitial = Number(window.__PLANET_SHOES_HOME_TOTAL__) || resolved.items.length;
  const homeApiCache = new Map();
  let homeRequestSeq = 0;

  const productGridEl = byId('product-grid');
  let homeSsrHydrated = false;

  function paintHomeGrid(found, totalItems, perPage, scrollToGrid = false, { reuseSsr = false } = {}) {
    const totalPages = Math.max(1, Math.ceil(totalItems / perPage));
    if (!reuseSsr) {
      renderProductGrid(productGridEl, found, {
        createImage: createProductImage,
        formatPrice: money,
        onQuickView: previewProductPhoto,
      });
    }
    productGridEl.removeAttribute('aria-busy');
    renderPagination(byId('home-pagination'), {
      page: homeState.page,
      totalPages,
      totalItems,
      perPage,
      onPageChange: nextPage => {
        homeState.page = nextPage;
        renderHome({ scrollToGrid: true });
      },
    });
    const moreWrap = byId('home-products-more');
    if (moreWrap) moreWrap.hidden = found.length === 0;
    if (!reuseSsr) document.dispatchEvent(new Event('storefront:products-rendered'));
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
      if (emptyText) emptyText.textContent = 'Coba pilih kategori lain atau jelajahi seluruh kategori yang tersedia.';
    } else {
      if (emptyTitle) emptyTitle.textContent = 'Katalog sedang disiapkan';
      if (emptyText) emptyText.textContent = 'Foto, harga, varian, dan ketersediaan produk akan tampil setelah katalog terhubung ke database.';
    }
    const resetLink = byId('reset-products');
    if (resetLink) resetLink.hidden = resolved.items.length === 0;
    for (const button of filtersEl.children) button.setAttribute('aria-pressed', String(button.dataset.filter === homeState.category));
    byId('active-filter').hidden = !homeState.category && !homeState.query;
    byId('filter-text').textContent = [homeState.category, homeState.query].filter(Boolean).join(' · ');
    if (scrollToGrid) byId('produk')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function renderHomeLocal(sort, perPage, scrollToGrid = false, { allowSsrReuse = false } = {}) {
    const isFiltered = Boolean(homeState.category || homeState.brand || homeState.query || sort === 'low' || sort === 'high');
    const allMatched = isFiltered
      ? filterProducts({ ...homeState, sort }, resolved.items)
      : (perPage >= 8 ? resolved.items : [...resolved.items].sort((a, b) => b.createdAt.localeCompare(a.createdAt)));
    const totalItems = isFiltered ? allMatched.length : Math.max(homeTotalInitial, allMatched.length);
    const startIdx = (homeState.page - 1) * perPage;
    const pageSlice = allMatched.slice(startIdx, startIdx + perPage);
    const reuseSsr = allowSsrReuse && !homeSsrHydrated && !isFiltered && perPage === 8
      && pageSlice.length > 0 && productGridEl.querySelectorAll('.product-card').length === pageSlice.length;
    if (reuseSsr) homeSsrHydrated = true;
    paintHomeGrid(pageSlice, totalItems, perPage, scrollToGrid, { reuseSsr });
  }

  async function renderHome({ scrollToGrid = false } = {}) {
    const sort = byId('sort').value;
    const isCompact = !originalHome.matches || document.body.classList.contains('section-six-compact-home');
    const perPage = isCompact ? 4 : 8;
    const isInitialDefault = !homeState.category && !homeState.brand && !homeState.query && sort === 'featured' && homeState.page === 1;

    if (isInitialDefault || location.protocol === 'file:' || resolved.items.length === 0) {
      renderHomeLocal(sort, perPage, scrollToGrid, { allowSsrReuse: isInitialDefault && !isCompact });
      return;
    }

    const effectiveSort = sort === 'featured' && isCompact ? 'newest' : sort;
    const qs = new URLSearchParams({
      ...(homeState.category ? { category: homeState.category } : {}),
      sort: effectiveSort,
      page: String(homeState.page),
      per_page: String(perPage),
    }).toString();

    if (homeApiCache.has(qs)) {
      const cached = homeApiCache.get(qs);
      paintHomeGrid(cached.items, cached.total, perPage, scrollToGrid);
      return;
    }

    for (const button of filtersEl.children) button.setAttribute('aria-pressed', String(button.dataset.filter === homeState.category));
    byId('active-filter').hidden = !homeState.category && !homeState.query;
    byId('filter-text').textContent = [homeState.category, homeState.query].filter(Boolean).join(' · ');
    productGridEl.setAttribute('aria-busy', 'true');

    const reqId = ++homeRequestSeq;
    try {
      const res = await fetch('/api/beranda/produk?' + qs, { headers: { Accept: 'application/json' } });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const payload = await res.json();
      const normalized = (Array.isArray(payload.items) ? payload.items : []).map(normalizeProduct).filter(Boolean);
      const entry = { items: normalized, total: Number(payload.total) || normalized.length };
      homeApiCache.set(qs, entry);
      if (reqId === homeRequestSeq) {
        paintHomeGrid(entry.items, entry.total, perPage, scrollToGrid);
      }
    } catch {
      if (reqId === homeRequestSeq) renderHomeLocal(sort, perPage, scrollToGrid);
    }
  }

  const resetHome = () => {
    Object.assign(homeState, { category: '', brand: '', query: '', page: 1 });
    byId('sort').value = 'featured';
    renderHome();
  };
  byId('clear-filter').addEventListener('click', resetHome);
  byId('sort').addEventListener('change', () => { homeState.page = 1; renderHome(); });
  originalHome.addEventListener('change', resetHome);
  byId('quick-search').addEventListener('submit', event => {
    event.preventDefault();
    location.assign('/katalog?q=' + encodeURIComponent(byId('quick-query').value.trim()));
  });
  document.addEventListener('storefront:home-layout-changed', renderHome);
  renderHome();
  const bestsellers = byId('home-bestsellers');
  if (bestsellers) {
    const sold = resolved.items.filter(item => item.soldUnits > 0).sort((a, b) => b.soldUnits - a.soldUnits).slice(0, 4);
    renderProductGrid(bestsellers, sold, {
      createImage: createProductImage,
      formatPrice: money,
      onQuickView: previewProductPhoto,
    });
    byId('home-bestsellers-empty').hidden = sold.length > 0;
  }
  const deals = byId('home-discounts');
  if (deals) {
    const discounted = resolved.items.filter(item => item.oldPrice > item.price).slice(0, 4);
    renderProductGrid(deals, discounted, {
      createImage: createProductImage,
      formatPrice: money,
      onQuickView: previewProductPhoto,
    });
    byId('home-discounts-empty').hidden = discounted.length > 0;
  }
}

if (byId('catalog-grid')) {
  const params = new URLSearchParams(location.search);
  const form = byId('catalog-filters');
  const catalogPage = document.querySelector('.catalog-page');
  const sorts = ['featured', 'high', 'low', 'popular', 'newest', 'discount'];
  const resolved = resolveCatalogData({
    realProducts: readRealCatalogProducts(),
    realError: readRealCatalogError(),
  });
  const items = resolved.items;
  const labels = { category: 'Semua produk', brand: 'Semua brand', size: 'Semua ukuran', color: 'Semua warna' };

  function filterOptions(target, name, options, selected, count) {
    const fragment = document.createDocumentFragment();
    for (const value of ['', ...new Set(options.filter(Boolean)), ...[selected].filter(value => value && !options.includes(value))]) {
      const label = document.createElement('label');
      label.className = 'filter-option';
      const input = document.createElement('input');
      input.type = 'radio';
      input.name = name;
      input.value = value;
      input.checked = value === selected;
      label.append(input, document.createTextNode(value || labels[name]));
      if (count) {
        const total = document.createElement('span');
        total.className = 'catalog-filter-count';
        total.textContent = String(count(value));
        label.append(total);
      }
      fragment.append(label);
    }
    target.replaceChildren(fragment);
  }

  const categoryParam = params.get('category') || '';
  const brandParam = params.get('brand') || '';
  const sameName = (left, right) => String(left || '').toLocaleLowerCase('id') === String(right || '').toLocaleLowerCase('id');
  const navCategory = navigationCategories.find(entry => sameName(entry.value, categoryParam) || sameName(entry.label, categoryParam));
  const category = categoryParam ? items.find(item => sameName(item.categorySlug, categoryParam) || sameName(item.category, categoryParam) || (navCategory && sameName(item.category, navCategory.label)))?.category || categoryParam : '';
  const brand = brandParam ? items.find(item => sameName(item.brandSlug, brandParam) || sameName(item.brand, brandParam))?.brand || brandParam : '';
  const categories = items.map(item => item.category);
  const brands = items.map(item => item.brand);
  const sizes = [...new Set(items.flatMap(item => item.sizes))].sort((a, b) => a.localeCompare(b, 'id', { numeric: true }));
  const colors = items.flatMap(item => (item.colorOptions || []).map(value => value.name));
  filterOptions(byId('catalog-categories'), 'category', categories, category, value => items.filter(item => !value || item.category === value).length);
  filterOptions(byId('catalog-brands'), 'brand', brands, brand, value => items.filter(item => !value || item.brand === value).length);
  filterOptions(byId('catalog-sizes'), 'size', sizes, params.get('size') || '');
  filterOptions(byId('catalog-colors'), 'color', colors, params.get('color') || '');
  byId('catalog-query').value = params.get('q') || '';
  byId('catalog-sort').value = sorts.includes(params.get('sort')) ? params.get('sort') : 'featured';
  for (const field of ['minimum', 'maximum']) if (params.has(field)) form.elements[field].value = params.get(field);

  const baseCatalogTitle = !location.search
    ? document.title
    : `Katalog Sepatu & Perlengkapan Olahraga — ${activeBranchName()}`;
  const screen = matchMedia('(max-width: 760px)');
  const sidebar = byId('catalog-sidebar');
  const mobileFilter = byId('mobile-catalog-filter');
  const filterDialog = byId('mobile-filter-dialog');
  const results = document.querySelector('.catalog-results');
  const sync = () => {
    if (screen.matches) byId('mobile-filter-content').append(sidebar);
    else {
      if (filterDialog.open) filterDialog.close();
      document.querySelector('.catalog-layout').insertBefore(sidebar, results);
    }
    sidebar.open = true;
    mobileFilter.setAttribute('aria-expanded', String(filterDialog.open));
  };
  mobileFilter.addEventListener('click', () => {
    openDialog(filterDialog, mobileFilter);
    mobileFilter.setAttribute('aria-expanded', String(filterDialog.open));
  });
  filterDialog.addEventListener('close', () => mobileFilter.setAttribute('aria-expanded', 'false'));
  sync();
  screen.addEventListener('change', sync);

  function clearField(name) {
    if (['category', 'brand', 'size', 'color'].includes(name)) {
      form.querySelector('input[name="' + name + '"][value=""]').checked = true;
    } else {
      form.elements[name].value = '';
    }
    renderCatalog();
  }

  const CATALOG_PER_PAGE = 24;
  let currentCatalogPage = Math.max(1, parseInt(params.get('page') || '1', 10) || 1);
  let initialCatalogRender = true;
  function renderCatalog({ resetPage = false, scrollToGrid = false } = {}) {
    if (resetPage) currentCatalogPage = 1;
    const fields = new FormData(form);
    const query = byId('catalog-query').value.trim();
    const category = fields.get('category') || '';
    const brand = fields.get('brand') || '';
    const size = fields.get('size') || '';
    const color = fields.get('color') || '';
    const minimum = fields.get('minimum') ? Math.max(0, Number(fields.get('minimum'))) : 0;
    const maximum = fields.get('maximum') ? Math.max(0, Number(fields.get('maximum'))) : Infinity;
    const sort = byId('catalog-sort').value;
    const navCategory = navigationCategories.find(entry => sameName(entry.value, category) || sameName(entry.label, category));
    const context = catalogContext({ category: navCategory?.value || category, brand, branchName: activeBranchName() });
    catalogPage.classList.toggle('is-search-results', Boolean(query));
    byId('catalog-crumb').textContent = query ? 'Pencarian' : 'Katalog';
    byId('catalog-title').textContent = query ? 'Cari produk' : (category && !context.category ? category : context.title);
    byId('catalog-description').textContent = context.description;
    byId('catalog-category-breadcrumb').textContent = context.breadcrumb || category;
    const hasBreadcrumb = Boolean(!query && (context.breadcrumb || category));
    byId('catalog-category-breadcrumb').hidden = !hasBreadcrumb;
    byId('catalog-category-separator').hidden = !hasBreadcrumb;
    // Keep the server-rendered SEO title and attribution URL on first load.
    if (!initialCatalogRender) {
      if (query || brand || category || sort !== 'featured' || minimum > 0 || Number.isFinite(maximum) || size || color) {
        document.title = query ? 'Pencarian: ' + query + ' — Planet Shoes' : byId('catalog-title').textContent + ' — Planet Shoes';
      } else {
        document.title = baseCatalogTitle;
      }
    }

    const found = filterProducts({ category, brand, size, color, query, minimum, maximum, sort }, items);
    const totalPages = Math.max(1, Math.ceil(found.length / CATALOG_PER_PAGE));
    if (currentCatalogPage > totalPages) currentCatalogPage = totalPages;
    const startIdx = (currentCatalogPage - 1) * CATALOG_PER_PAGE;
    const pageItems = found.slice(startIdx, startIdx + CATALOG_PER_PAGE);

    catalogPage.classList.toggle('is-search-empty', Boolean(query && !found.length));
    renderProductGrid(byId('catalog-grid'), pageItems, {
      createImage: createProductImage,
      formatPrice: money,
      onQuickView: previewProductPhoto,
      detailed: true,
      searchResult: Boolean(query),
    });
    renderPagination(byId('catalog-pagination'), {
      page: currentCatalogPage,
      totalPages,
      totalItems: found.length,
      perPage: CATALOG_PER_PAGE,
      onPageChange: nextPage => {
        currentCatalogPage = nextPage;
        renderCatalog({ scrollToGrid: true });
      },
    });
    document.dispatchEvent(new Event('storefront:products-rendered'));
    byId('catalog-count').textContent = found.length + ' produk';
    const rangeLabel = found.length > CATALOG_PER_PAGE
      ? `Menampilkan ${startIdx + 1}–${startIdx + pageItems.length} dari ${found.length} produk`
      : 'Menampilkan ' + found.length + ' produk';
    byId('catalog-result-count').textContent = query ? found.length + ' hasil untuk “' + query + '”' : rangeLabel;

    const emptyEl = byId('catalog-empty');
    emptyEl.hidden = found.length > 0;
    emptyEl.classList.toggle('is-catalog-error', resolved.source === 'error');
    const emptyTitle = emptyEl.querySelector('h2');
    const emptyText = emptyEl.querySelector('p');
    if (resolved.source === 'error') {
      emptyTitle.textContent = 'Katalog gagal dimuat';
      emptyText.textContent = 'Muat ulang halaman untuk mencoba lagi.';
    } else if (items.length > 0 || query) {
      emptyTitle.textContent = 'Produk tidak ditemukan';
      emptyText.textContent = query ? 'Tidak ada hasil untuk “' + query + '”. Coba kata kunci atau kategori lain.' : 'Ubah filter untuk melihat produk lainnya.';
    } else {
      emptyTitle.textContent = 'Katalog sedang disiapkan';
      emptyText.textContent = 'Foto, harga, varian, dan ketersediaan produk akan tampil setelah katalog terhubung ke database.';
    }
    byId('catalog-reset').hidden = !items.length && !query && !category && !brand && !size && !color;
    byId('catalog-clear-query').hidden = !query;

    const chips = byId('catalog-active');
    chips.replaceChildren();
    const active = { category, brand, size, color, minimum: minimum || '', maximum: Number.isFinite(maximum) ? maximum : '' };
    for (const [key, value] of Object.entries(active)) {
      if (value === '') continue;
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'catalog-filter-chip';
      button.textContent = (key === 'color' ? 'Warna: ' : key === 'size' ? 'Ukuran: ' : key === 'minimum' ? 'Minimum: ' : key === 'maximum' ? 'Maksimum: ' : '') + value + ' ×';
      button.setAttribute('aria-label', 'Hapus filter ' + value);
      button.addEventListener('click', () => clearField(key));
      chips.append(button);
    }
    chips.hidden = !chips.childElementCount;
    const next = new URLSearchParams([...params].filter(([key]) => key.startsWith('utm_') || ['gclid', 'fbclid', 'msclkid'].includes(key)));
    for (const [key, value] of Object.entries({ ...active, q: query, sort: sort === 'featured' ? '' : sort, page: currentCatalogPage > 1 ? String(currentCatalogPage) : '' })) {
      if (value !== '') next.set(key, value);
    }
    if (!initialCatalogRender && location.protocol !== 'file:') history.replaceState(null, '', '/katalog' + (next.size ? '?' + next : ''));
    initialCatalogRender = false;
    if (scrollToGrid) byId('catalog-grid')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    document.dispatchEvent(new CustomEvent('storefront:catalog-updated'));
  }
  form.addEventListener('change', () => renderCatalog({ resetPage: true }));
  byId('catalog-sort').addEventListener('change', () => renderCatalog({ resetPage: true }));
  byId('catalog-search').addEventListener('submit', event => { event.preventDefault(); renderCatalog({ resetPage: true }); });
  byId('catalog-query').addEventListener('search', () => renderCatalog({ resetPage: true }));
  byId('catalog-clear-query').addEventListener('click', () => { byId('catalog-query').value = ''; renderCatalog({ resetPage: true }); });
  form.addEventListener('reset', event => {
    event.preventDefault();
    for (const input of form.querySelectorAll('input[type="radio"]')) input.checked = input.value === '';
    form.elements.minimum.value = '';
    form.elements.maximum.value = '';
    byId('catalog-query').value = '';
    byId('catalog-sort').value = 'featured';
    renderCatalog({ resetPage: true });
  });
  byId('catalog-reset').addEventListener('click', () => form.reset());
  renderCatalog();
}

if (byId('product-page')) {
  const { renderProductDetail } = await import('./components/product/ProductDetail.js');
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
      return postCartItemRequest(variantId, quantity, false);
    }

    async function postBuyNowItem(variantId, quantity) {
      return postCartItemRequest(variantId, quantity, true);
    }

    async function postCartItemRequest(variantId, quantity, buyNow) {
      const response = await fetch('/keranjang/items', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
        credentials: 'same-origin',
        // body: JSON.stringify({ variant_id: variantId, quantity }) keeps non-buy-now contract explicit.
      body: JSON.stringify(buyNow ? { variant_id: variantId, quantity, buy_now: true } : { variant_id: variantId, quantity }),
      });
      let payload = null;
      try { payload = await response.json(); } catch { /* non-JSON response */ }
      return { response, payload };
    }

    const initialTabParam = new URLSearchParams(location.search).get('tab');
    const initialTab = location.hash === '#ulasan' ? 'ulasan' : (initialTabParam || null);

    async function submitProductReview({ rating, comment, orderId }) {
      const response = await fetch(`/produk/${encodeURIComponent(product.slug || id)}/ulasan`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
        credentials: 'same-origin',
        body: JSON.stringify({
          rating,
          comment,
          ...(orderId ? { order_id: orderId } : {}),
        }),
      });
      let payload = null;
      try { payload = await response.json(); } catch { /* non-JSON response */ }
      if (response.ok) {
        return { ok: true, message: payload?.message, reviews: payload?.reviews };
      }
      const firstError = payload?.errors ? Object.values(payload.errors).flat()[0] : null;
      return {
        ok: false,
        status: response.status,
        message: firstError || payload?.message || 'Ulasan tidak dapat dikirim.',
      };
    }

    renderProductDetail(page, product, {
      createImage: createProductImage,
      formatPrice: money,
      focusBuyNow,
      initialTab,
      reviewsData: window.__PLANET_SHOES_PRODUCT_REVIEWS__ || null,
      onSubmitReview: submitProductReview,
      onZoom: previewProductPhoto,
      async onAddToCart({ product: item, size, color, quantity, variant: selectedVariant }) {
        const variant = selectedVariant || resolveVariant(item, size, color);
        if (!variant?.id) return toast('Varian produk tidak tersedia.');
        await completeCartAction(() => postCartItem(variant.id, quantity), {
          name: item.name,
          size,
          color: color || variant.color || '',
          quantity,
          price: variant.price ?? item.price,
        });
      },
      async onBuyNow({ product: item, size, color, quantity, variant: selectedVariant }, dialog, trigger) {
        const variant = selectedVariant || resolveVariant(item, size, color);
        if (!variant?.id) throw new Error('Varian produk tidak tersedia.');
        const { response, payload } = await postBuyNowItem(variant.id, quantity);
        if (response.ok && payload?.login_required) {
          dialog.close();
          openLoginDialog(trigger);
          return;
        }
        if (!response.ok || !Number.isInteger(payload?.quantity)) {
          throw new Error(payload?.message || 'Periksa stok dan jumlah, lalu coba lagi.');
        }
        location.assign('/checkout');
      },
    });
  }
}

let addingProduct = false;
async function animateCartAction() {
  if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return;
  const source = document.querySelector('#detail-form img, [data-product-image]');
  const cart = document.querySelector('[data-cart-link], .header-cart, a[href="/keranjang"]');
  if (!source || !cart) return;
  const clone = source.cloneNode(true);
  const from = source.getBoundingClientRect();
  const to = cart.getBoundingClientRect();
  Object.assign(clone.style, {
    position: 'fixed', left: `${from.left}px`, top: `${from.top}px`, width: `${Math.min(from.width, 120)}px`,
    height: `${Math.min(from.height, 120)}px`, zIndex: '9999', pointerEvents: 'none', borderRadius: '12px',
    transition: 'transform 420ms cubic-bezier(.2,.8,.2,1), opacity 420ms ease',
  });
  document.body.append(clone);
  requestAnimationFrame(() => {
    clone.style.transform = `translate(${to.left - from.left}px, ${to.top - from.top}px) scale(.15)`;
    clone.style.opacity = '0';
  });
  clone.addEventListener('transitionend', () => clone.remove(), { once: true });
}

let successModal = null;
async function getSuccessModal() {
  if (!successModal) {
    successModal = await import('./components/cart/SuccessModal.js');
  }
  return successModal;
}

async function completeCartAction(post, productInfo = {}) {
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
    animateCartAction();
    const modal = await getSuccessModal();
    const info = {
      name: productInfo.name || '',
      size: productInfo.size || '',
      color: productInfo.color || '',
      quantity: productInfo.quantity || payload?.item?.quantity || 1,
      price: Number(productInfo.price || 0),
    };
    modal.openSuccessModal(info);
    controls.forEach(control => { control.disabled = false; });
    addingProduct = false;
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

function renderCartPage(createCartItemRow, createCartSummary) {
  const page = byId('cart-page');
  const data = byId('server-cart-data');
  if (!page || !data) return;
  const server = JSON.parse(data.textContent);
  const activeLines = server.lines.map(line => ({
    ...normalizeProduct(line.variant.product),
    imageUrl: line.thumbnail || '',
    storefrontImage: null,
    key: String(line.item.id),
    size: line.size,
    color: line.color,
    quantity: line.item.quantity,
    price: line.unit_price_cents / 100,
    oldPrice: Number(line.variant.compare_at_price || line.variant.price),
    maxQuantity: Math.min(99, Number(line.variant.inventory?.quantity_on_hand || 0)),
    selected: (server.selected_ids || []).map(Number).includes(Number(line.item.id)),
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
  document.body.classList.toggle('section-six-stock-changed', stockChanged);
  // Only purchasable rows can be selected for checkout.
  const purchasableLines = activeLines.filter(line => line.maxQuantity > 0 && line.quantity <= line.maxQuantity);
  const selectableIds = purchasableLines.map(line => Number(line.key));
  const storedSelection = Array.isArray(server.selected_ids) ? server.selected_ids : null;
  const selectedIds = new Set(
    (storedSelection && storedSelection.length ? storedSelection : selectableIds)
      .map(Number)
      .filter(id => selectableIds.includes(id)),
  );
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

  const persistSelection = async () => {
    const body = new FormData();
    body.append('_token', csrfToken);
    body.append('_method', 'PUT');
    [...selectedIds].forEach(id => body.append('items[]', String(id)));
    await fetch('/keranjang/pilihan', { method: 'POST', body, headers: { Accept: 'application/json' } });
  };

  const selectedTotals = () => {
    const lines = purchasableLines.filter(line => selectedIds.has(Number(line.key)));
    const retail = lines.reduce((sum, line) => sum + line.oldPrice * line.quantity, 0);
    const subtotal = lines.reduce((sum, line) => sum + line.price * line.quantity, 0);
    return {
      quantity: lines.reduce((sum, line) => sum + line.quantity, 0),
      retail,
      discount: Math.max(0, retail - subtotal),
      subtotal,
    };
  };

  if (stockChanged) {
    heading.querySelector('h1').textContent = 'Periksa kembali keranjangmu';
    const warning = document.createElement('div');
    warning.className = 'cart-reminder section-six-stock-alert';
    warning.setAttribute('role', 'alert');
    warning.innerHTML = '<strong>Stok produk berubah</strong><p>Sesuaikan jumlah atau pilih ukuran lain sebelum checkout.</p>';
    page.before(warning);
  }
  const layout = document.createElement('div');
  layout.className = 'cart-layout';
  const leftCol = document.createElement('section');

  // Select-all row (Shopee/Tokopedia style).
  const selectBar = document.createElement('div');
  selectBar.className = 'cart-select-bar';
  const selectAllLabel = document.createElement('label');
  selectAllLabel.className = 'cart-select-all';
  const selectAllInput = document.createElement('input');
  selectAllInput.type = 'checkbox';
  selectAllInput.checked = selectableIds.length > 0 && selectableIds.every(id => selectedIds.has(id));
  const selectAllText = document.createElement('span');
  selectAllText.textContent = 'Pilih semua';
  selectAllInput.addEventListener('change', () => {
    selectableIds.forEach(id => (selectAllInput.checked ? selectedIds.add(id) : selectedIds.delete(id)));
    for (const box of listWrap.querySelectorAll('.cart-item-select input')) box.checked = selectAllInput.checked;
    persistSelection().then(renderSummary);
  });
  selectAllLabel.append(selectAllInput, selectAllText);

  const deleteSelectedBtn = document.createElement('button');
  deleteSelectedBtn.type = 'button';
  deleteSelectedBtn.className = 'text-button cart-delete-selected';
  deleteSelectedBtn.textContent = 'Hapus terpilih';
  deleteSelectedBtn.addEventListener('click', async () => {
    if (!selectedIds.size) return toast('Belum ada produk terpilih.');
    deleteSelectedBtn.disabled = true;
    for (const id of selectedIds) {
      const form = new FormData();
      form.append('_token', csrfToken);
      form.append('_method', 'DELETE');
      await fetch('/keranjang/items/' + encodeURIComponent(id), { method: 'POST', body: form, headers: { Accept: 'application/json' } });
    }
    location.reload();
  });
  selectBar.append(selectAllLabel, deleteSelectedBtn);

  const listWrap = document.createElement('div');
  listWrap.id = 'page-cart-items';
  for (const line of activeLines) {
    const canSelect = line.maxQuantity > 0 && line.quantity <= line.maxQuantity;
    const row = createCartItemRow(line, {
      createImage: createProductImage,
      formatPrice: money,
      productUrl: line.slug ? productUrl(line.slug) : '/katalog',
      maxQuantity: line.maxQuantity,
      selectable: canSelect,
      selected: selectedIds.has(Number(line.key)),
      onQuantityChange(delta) {
        const quantity = line.quantity + delta;
        if (quantity <= 0) submitCartChange(line.key, 'DELETE');
        else submitCartChange(line.key, 'PATCH', Math.min(quantity, line.maxQuantity));
      },
      onRemove() {
        submitCartChange(line.key, 'DELETE');
      },
    });
    row.addEventListener('cart-select-change', event => {
      if (event.detail.checked) selectedIds.add(Number(event.detail.id));
      else selectedIds.delete(Number(event.detail.id));
      selectAllInput.checked = selectableIds.length > 0 && selectableIds.every(id => selectedIds.has(id));
      persistSelection().then(renderSummary);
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
  leftCol.append(selectBar, listWrap, reminder, guideBtn);

  const summaryOptions = {
    formatPrice: money,
    checkoutEnabled: !stockChanged,
    checkoutUrl: '/checkout',
    loginUrl: document.body.dataset.customerAuthenticated === 'true' ? '' : '/checkout/masuk',
    stockChanged,
  };
  const renderSummary = () => {
    const totals = selectedTotals();
    // Checkout is only possible when at least one line is selected.
    const aside = createCartSummary(totals, {
      ...summaryOptions,
      checkoutEnabled: !stockChanged && totals.quantity > 0,
    });
    if (summarySlot.firstElementChild) summarySlot.firstElementChild.replaceWith(aside);
    else summarySlot.append(aside);
  };
  const summarySlot = document.createElement('div');
  renderSummary();

  layout.append(leftCol, summarySlot);
  page.replaceChildren(layout);
}
if (byId('cart-page')) {
  const [{ createCartItemRow }, { createCartSummary }] = await Promise.all([
    import('./components/cart/CartItem.js'),
    import('./components/cart/CartSummary.js'),
  ]);
  renderCartPage(createCartItemRow, createCartSummary);
}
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
 * Render admin-managed (published) events in the community card layout.
 * Data is emitted by resources/views/events.blade.php as
 * window.__PLANET_SHOES_EVENTS__.
 */
function renderManagedEvents() {
  const container = byId('events-cards');
  const raw = Array.isArray(window.__PLANET_SHOES_EVENTS__) ? window.__PLANET_SHOES_EVENTS__ : [];
  const events = raw.filter(event => event && event.is_active !== false && event.is_published !== false);
  if (!container) return;
  if (!events.length) {
    if (window.__PLANET_SHOES_EVENTS_MANAGED__) {
      const empty = document.createElement('p');
      empty.className = 'empty';
      empty.textContent = 'Belum ada kegiatan yang diterbitkan.';
      container.replaceChildren(empty);
      if (byId('events-note')) byId('events-note').hidden = true;
    }
    return;
  }

  const fragment = document.createDocumentFragment();
  for (const event of events) {
    const card = document.createElement('article');
    card.className = 'event-card';
    const href = '/kegiatan/' + encodeURIComponent(event.slug);
    const poster = document.createElement('a');
    poster.className = 'event-poster-link section-two-event-poster';
    poster.href = href;
    poster.setAttribute('aria-label', 'Lihat detail ' + event.title_id);
    poster.dataset.englishAriaLabel = 'View details for ' + (event.title_en || event.title_id);
    if (event.banner_path) {
      const cover = document.createElement('img');
      cover.src = '/storage/' + event.banner_path.split('/').map(encodeURIComponent).join('/');
      cover.alt = event.title_id || '';
      cover.width = 640;
      cover.height = 360;
      cover.loading = 'lazy';
      cover.decoding = 'async';
      markLoadedOnReady(cover);
      poster.append(cover);
    } else {
      const artwork = document.createElement('div');
      artwork.className = 'event-visual event-visual-fallback';
      const texture = document.createElement('div');
      texture.className = 'event-texture';
      texture.setAttribute('aria-hidden', 'true');
      const textureImg = image('b7915770d5f246e6.png', '', '', { width: 640, height: 854 });
      texture.append(textureImg);
      const kicker = document.createElement('p');
      kicker.className = 'event-kicker';
      kicker.textContent = 'PLANET SHOES / COMMUNITY';
      const title = document.createElement('p');
      title.className = 'event-poster-title';
      title.textContent = event.title_id;
      title.dataset.englishText = event.title_en || event.title_id;
      const footer = document.createElement('div');
      footer.className = 'event-poster-footer';
      const footerLeft = document.createElement('span');
      footerLeft.textContent = 'PLANET SHOES COMMUNITY';
      const footerRight = document.createElement('span');
      footerRight.textContent = 'EVENT RESMI';
      footer.append(footerLeft, footerRight);
      artwork.append(texture, kicker, title, footer);
      poster.append(artwork);
    }

    const body = document.createElement('div');
    body.className = 'event-card-body';

    const status = document.createElement('span');
    status.className = 'event-status';
    status.textContent = event.starts_at ? new Date(event.starts_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : 'Segera hadir';

    const heading = document.createElement('h2');
    heading.textContent = event.title_id || '';
    heading.dataset.englishText = event.title_en || event.title_id || '';

    const description = document.createElement('p');
    const descriptionText = document.createElement('span');
    descriptionText.textContent = event.description_id || event.description_en || '';
    descriptionText.dataset.englishText = event.description_en || event.description_id || '';
    description.append(descriptionText);
    if (event.location) {
      description.append(document.createElement('br'), 'Lokasi: ' + event.location);
    }
    const detail = document.createElement('a');
    detail.className = 'button outline-button';
    detail.href = href;
    detail.textContent = 'Lihat detail event';
    body.append(status, heading, description, detail);
    card.append(poster, body);
    fragment.append(card);
  }

  container.replaceChildren(fragment);
  if (byId('events-note')) byId('events-note').textContent = 'Informasi kegiatan mengikuti event yang telah diterbitkan oleh Planet Shoes.';
}
renderManagedEvents();

initNavigation();
syncActiveNav();
window.addEventListener('hashchange', syncActiveNav);
window.addEventListener('popstate', syncActiveNav);
window.addEventListener('pageshow', () => {
  syncNavigation();
  syncActiveNav();
  if (searchPanel && !searchPanel.hidden) closeSearch(false, true);
  syncModalScrollLock();
});
window.addEventListener('pagehide', () => {
  if (searchPanel && !searchPanel.hidden) closeSearch(false, true);
  syncModalScrollLock();
});
document.addEventListener('navigation:updated', syncActiveNav);
document.addEventListener('storefront:catalog-updated', syncActiveNav);

if (document.querySelector('[data-hero-carousel]')) {
  import('./home-interactions.js').then(({ initHomeInteractions }) => initHomeInteractions());
}
const certificateCarousels = document.querySelectorAll('[data-certificate-carousel]');
if (certificateCarousels.length) {
  import('./home-interactions.js').then(({ initCertificateCarousel }) => {
    for (const el of certificateCarousels) initCertificateCarousel(el);
  });
}
if (document.querySelector('[data-account-form]')) {
  import('./account.js').then(({ initAccountForms }) => initAccountForms());
  import('./password-policy.js').then(({ initPasswordPolicy }) => initPasswordPolicy());
}
if (document.querySelector('[data-password-policy]') && !document.querySelector('[data-account-hub]')) {
  import('./password-policy.js').then(({ initPasswordPolicy }) => initPasswordPolicy());
}
if (document.querySelector('[data-chatbot-widget]')) {
  const loadChatbot = () => import('./chatbot.js').then(({ initChatbot }) => initChatbot());
  if ('requestIdleCallback' in window) requestIdleCallback(loadChatbot, { timeout: 1500 });
  else setTimeout(loadChatbot, 800);
}
if (document.querySelector('[data-verify-resend]')) {
  import('./verify-otp.js').then(({ initVerifyResend }) => initVerifyResend());
}
if (document.querySelector('[data-otp-inputs]')) {
  import('./verify-otp.js').then(({ initOtpInputs }) => initOtpInputs());
}
if (document.querySelector('[data-account-hub]')) {
  import('./account-delete.js').then(({ initAccountDeletion }) => initAccountDeletion());
  import('./account-hub.js').then(({ initAccountHub }) => initAccountHub());
  import('./password-policy.js').then(({ initPasswordPolicy }) => initPasswordPolicy());
}

if (!window.__logoutToastInit) {
  window.__logoutToastInit = true;
  (function initLogoutToast() {
    const toast = document.querySelector('[data-logout-toast]');
    if (!toast) return;
    let countdown = 3;
    const countEl = toast.querySelector('[data-logout-countdown]');
    const countdownId = setInterval(() => {
      countdown -= 1;
      if (countEl) countEl.textContent = countdown;
      if (countdown <= 0) {
        clearInterval(countdownId);
        try { toast.hidden = true; } catch {}
      }
    }, 1000);
    try { toast.hidden = false; } catch {}
  })();
}

function closeHeaderOverlays() {
  if (mobileMenu?.open) mobileMenu.close();
  document.dispatchEvent(new CustomEvent('navigation:close-panels'));
  for (const button of document.querySelectorAll('[data-nav-toggle][aria-expanded="true"]')) {
    button.setAttribute('aria-expanded', 'false');
    const panel = byId(button.getAttribute('aria-controls'));
    if (panel) panel.hidden = true;
  }
  if (searchPanel && !searchPanel.hidden) closeSearch(false, true);
  if (navigation && narrow.matches && navigation.open) navigation.open = false;
}

if (byId('branch-dialog')) {
  setTimeout(() => {
    import('./branch.js').then(({ initBranchSelection }) => initBranchSelection({
      closeOverlays: closeHeaderOverlays,
    }));
  }, 0);
}

if ('requestIdleCallback' in window) {
  requestIdleCallback(() => initMotion(), { timeout: 400 });
} else {
  setTimeout(() => initMotion(), 120);
}

if (document.body.dataset.page === 'checkout') {
  window.__PLANET_SHOES_MAP_PICKER__ = () => import('./map-picker.js');
}

if (document.body.dataset.page === 'about') {
  import('./about-motion.js').then(({ initAboutMotion }) => initAboutMotion());
}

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

function syncMobileLanguage(language) {
  const branchLabel = document.querySelector('[data-mobile-menu-branch-label]');
  if (branchLabel) branchLabel.textContent = language === 'en' ? 'Branches' : 'Cabang';
  const allProducts = document.querySelector('[data-mobile-menu-all-products]');
  if (allProducts) {
    const allProductsLabel = allProducts.querySelector('span') || allProducts;
    allProductsLabel.textContent = language === 'en' ? 'View All Products' : 'Lihat Semua Produk';
  }
  for (const button of document.querySelectorAll('[data-mobile-language]')) {
    button.setAttribute('aria-pressed', String(button.dataset.mobileLanguage === language));
  }
}
initCustomerNotifications();
syncMobileLanguage(initialLang);
document.addEventListener('storefront:language-changed', event => syncMobileLanguage(event.detail.language));
for (const button of document.querySelectorAll('[data-mobile-language]')) {
  button.addEventListener('click', async () => {
    await loadLanguage();
    document.dispatchEvent(new CustomEvent('storefront:language-request', { detail: { language: button.dataset.mobileLanguage } }));
  });
}
