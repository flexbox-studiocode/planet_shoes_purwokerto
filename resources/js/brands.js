import { brandNames, catalogLink, filterBrands } from './taxonomy.js';
import { additionalBrandLogos, croppedBrandLogos } from './brand-logos.js';

// Reuse the verified logo files and the same crop wrappers as the home brand rail.
export function initBrands({ image, brands }) {
  const directory = document.getElementById('brand-directory');
  if (!directory) return;
  const query = document.getElementById('brand-directory-query');
  const selectedParam = new URLSearchParams(location.search).get('brand');
  const selected = brandNames.includes(selectedParam) ? selectedParam : 'Adidas';
  function artwork(name, file) {
    const tile = document.createElement('span');
    tile.className = 'brand-tile brand-' + name.toLowerCase().replaceAll(' ', '-');
    if (file) {
      const logo = image(file, name, additionalBrandLogos[name] ? 'brand-logo' : '');
      if (croppedBrandLogos.includes(name)) {
        const window = document.createElement('span');
        window.className = 'brand-logo-window'; window.append(logo); tile.append(window);
      } else tile.append(logo);
    } else {
      const label = document.createElement('span'); label.className = 'brand-name'; label.textContent = name; tile.append(label);
    }
    return tile;
  }
  document.getElementById('brand-feature-title').textContent = selected;
  if (selected !== 'Adidas') {
    const file = brands.find(([name]) => name === selected)?.[1];
    document.getElementById('brand-feature-mark').replaceChildren(artwork(selected, file));
    document.getElementById('brand-feature-description').textContent = 'Jelajahi koleksi berdasarkan brand.';
  }
  const collection = document.getElementById('brand-feature-link');
  collection.href = catalogLink({ brand: selected });
  collection.textContent = 'Lihat koleksi ' + selected;
  if (selectedParam && brandNames.includes(selectedParam)) {
    document.title = selected + ' — Koleksi Brand di Planet Shoes Purwokerto';
  }
  [...document.getElementById('brand-collection-links').children].forEach((link, index) => {
    link.href = catalogLink({ brand: selected, category: ['', 'Lifestyle', 'Running'][index] });
  });
  function render() {
    const names = filterBrands(query.value);
    directory.replaceChildren(...names.map(name => {
      const link = document.createElement('a'); link.className = 'brand-directory-item';
      link.href = '/brand?brand=' + encodeURIComponent(name);
      if (name === selected) link.setAttribute('aria-current', 'page');
      link.append(artwork(name, brands.find(([brand]) => brand === name)?.[1]));
      const caption = document.createElement('span'); caption.className = 'brand-caption'; caption.textContent = name; link.append(caption);
      return link;
    }));
    document.getElementById('brand-directory-count').textContent = names.length + ' dari ' + brandNames.length + ' merek';
    document.getElementById('brand-directory-empty').hidden = names.length > 0;
  }
  query.addEventListener('input', render);
  render();
}
