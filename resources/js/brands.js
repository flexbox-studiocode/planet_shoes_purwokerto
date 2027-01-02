import { brandNames } from './taxonomy.js';
import { additionalBrandLogos, brandLogoDimensions, croppedBrandLogos, createBrandWordmark } from './brand-logos.js';
import { readBrandLogoMap, isManagedLogo, brandInitials } from './brand-logo-map.js';
import { filterProducts } from './catalog.js';
import { renderProductGrid } from './components/product/ProductGrid.js';
import { renderPagination } from './components/product/Pagination.js';

// Reuse the verified logo files and the same crop wrappers as the home brand rail.
export function initBrands({ image, brands, catalog = [], createProductImage, formatPrice, onQuickView }) {
  const directory = document.getElementById('brand-directory');
  if (!directory) return;
  const query = document.getElementById('brand-directory-query');
  const params = new URLSearchParams(location.search);
  const selectedParam = params.get('brand');
  const logoMap = readBrandLogoMap();
  const names = [...new Set([...brandNames, ...catalog.map(product => product.brand).filter(Boolean), ...Object.keys(logoMap)])];
  const selected = names.includes(selectedParam) ? selectedParam : 'Adidas';
  const listing = catalog.filter(product => product.brand === selected);
  const collectionLink = category => '/katalog?' + new URLSearchParams({ brand: selected, ...(category ? { category } : {}) });
  function artwork(name, file) {
    const tile = document.createElement('span');
    tile.className = 'brand-tile brand-' + name.toLowerCase().replaceAll(' ', '-');
    const managed = logoMap[name];
    if (managed) {
      // CMS-uploaded logo: uniform square box, contained, no crop requirement.
      const logo = document.createElement('img');
      logo.src = managed;
      logo.alt = name;
      logo.className = 'brand-logo brand-logo--managed';
      logo.loading = 'lazy';
      logo.decoding = 'async';
      const box = document.createElement('span');
      box.className = 'brand-logo-box';
      box.append(logo);
      tile.append(box);
    } else if (file) {
      const dims = brandLogoDimensions[name];
      const logo = image(file, name, additionalBrandLogos[name] ? 'brand-logo' : '', dims ? { width: dims[0], height: dims[1] } : {});
      if (croppedBrandLogos.includes(name)) {
        const window = document.createElement('span');
        window.className = 'brand-logo-window'; window.append(logo); tile.append(window);
      } else tile.append(logo);
    } else {
      tile.append(createBrandWordmark(name));
    }
    return tile;
  }
  document.getElementById('brand-feature-title').textContent = selected;
  if (selected !== 'Adidas') {
    const file = brands.find(([name]) => name === selected)?.[1];
    document.getElementById('brand-feature-mark').replaceChildren(artwork(selected, file));
    document.getElementById('brand-feature-description').textContent = `Koleksi sepatu, apparel, dan perlengkapan olahraga pilihan dari ${selected} yang tersedia di Planet Shoes Purwokerto & Purbalingga.`;
  }
  const collection = document.getElementById('brand-feature-link');
  collection.href = collectionLink('');
  collection.textContent = 'Lihat koleksi ' + selected;
  const isPurbalingga = document.documentElement.dataset.preferredBranch === 'purbalingga' || (() => {
    try { return localStorage.getItem('planet_shoes_preferred_branch') === 'purbalingga'; } catch { return false; }
  })();
  const branchName = isPurbalingga ? 'Planet Shoes Purbalingga' : 'Planet Shoes Purwokerto';
  if (!document.querySelector('link[rel="canonical"]') && selectedParam && names.includes(selectedParam)) document.title = selected + ' — Koleksi Brand di ' + branchName;
  document.getElementById('brand-products').hidden = false;
  document.querySelector('.brand-directory-section').hidden = Boolean(selectedParam && names.includes(selectedParam));
  document.querySelector('.brand-products-toolbar > .text-link').hidden = !selectedParam;
  const tabs = document.getElementById('brand-collection-links');
  const categories = ['', ...new Set(listing.map(product => product.category).filter(Boolean))];
  const selectedCategory = categories.includes(params.get('category')) ? params.get('category') : '';
  tabs.replaceChildren(...categories.map(category => {
    const link = document.createElement('a');
    link.textContent = category || 'Semua';
    link.href = '/brand?' + new URLSearchParams({ brand: selected, ...(category ? { category } : {}) });
    if (category === selectedCategory) link.setAttribute('aria-current', 'page');
    return link;
  }));
  const sort = document.getElementById('brand-sort');
  if ([...sort.options].some(option => option.value === params.get('sort'))) sort.value = params.get('sort');
  const BRAND_PER_PAGE = 24;
  let brandPage = Math.max(1, parseInt(params.get('page') || '1', 10) || 1);
  function renderCollection({ scrollToGrid = false } = {}) {
    const found = filterProducts({ category: selectedCategory, sort: sort.value }, listing);
    const totalPages = Math.max(1, Math.ceil(found.length / BRAND_PER_PAGE));
    if (brandPage > totalPages) brandPage = totalPages;
    const startIdx = (brandPage - 1) * BRAND_PER_PAGE;
    const pageItems = found.slice(startIdx, startIdx + BRAND_PER_PAGE);
    const grid = document.getElementById('brand-product-grid');
    renderProductGrid(grid, pageItems, { createImage: createProductImage, formatPrice, detailed: true, onQuickView });
    renderPagination(document.getElementById('brand-pagination'), {
      page: brandPage,
      totalPages,
      totalItems: found.length,
      perPage: BRAND_PER_PAGE,
      onPageChange: nextPage => {
        brandPage = nextPage;
        const next = new URLSearchParams(location.search);
        if (brandPage <= 1) next.delete('page'); else next.set('page', String(brandPage));
        history.replaceState(null, '', '/brand' + (next.size ? '?' + next : ''));
        renderCollection({ scrollToGrid: true });
      },
    });
    document.getElementById('brand-products-empty').hidden = found.length > 0;
    if (scrollToGrid) grid?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    document.dispatchEvent(new Event('storefront:products-rendered'));
  }
  sort.addEventListener('change', () => {
    brandPage = 1;
    const next = new URLSearchParams(location.search);
    if (sort.value === 'featured') next.delete('sort'); else next.set('sort', sort.value);
    next.delete('page');
    history.replaceState(null, '', '/brand' + (next.size ? '?' + next : ''));
    renderCollection();
  });
  renderCollection();
  function render() {
    const matches = names.filter(name => name.toLocaleLowerCase('id').includes(query.value.trim().toLocaleLowerCase('id')));
    directory.replaceChildren(...matches.map(name => {
      const link = document.createElement('a'); link.className = 'brand-directory-item';
      link.href = '/brand?brand=' + encodeURIComponent(name);
      if (name === selected) link.setAttribute('aria-current', 'page');
      link.append(artwork(name, brands.find(([brand]) => brand === name)?.[1]));
      const caption = document.createElement('span'); caption.className = 'brand-caption'; caption.textContent = name; link.append(caption);
      return link;
    }));
    document.getElementById('brand-directory-count').textContent = matches.length + ' dari ' + names.length + ' merek';
    document.getElementById('brand-directory-empty').hidden = matches.length > 0;
  }
  query.addEventListener('input', render);
  render();
}
