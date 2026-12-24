import { categoryGroups, catalogLink } from './taxonomy.js';
import { initBrandRail, initRailScrollbar } from './navigation.js';

export function initCategoryRail() {
  const rail = document.getElementById('category-grid');
  if (!rail) return;
  initBrandRail(rail);
  initRailScrollbar(rail, document.getElementById('category-scrollbar'));
  const mobile = matchMedia('(max-width: 760px)');
  const sync = () => {
    const isGrid = mobile.matches && document.body.dataset.page === 'home';
    rail.setAttribute('aria-label', isGrid ? 'Pilihan kategori' : 'Pilihan kategori, geser ke samping');
    rail.tabIndex = isGrid ? -1 : 0;
  };
  sync();
  mobile.addEventListener('change', sync);
}

export function initCategoryDirectory() {
  const target = document.getElementById('category-directory-groups');
  if (!target || target.querySelector('.category-directory-group')) return;
  target.replaceChildren(...categoryGroups.map(group => {
    const section = document.createElement('section');
    section.className = 'category-directory-group';
    const head = document.createElement('div');
    head.className = 'category-directory-head';
    const heading = document.createElement('h3');
    heading.textContent = group.name;
    const count = document.createElement('span');
    count.className = 'category-directory-count';
    count.textContent = group.categories.length + ' kategori';
    head.append(heading, count);
    const links = document.createElement('div');
    links.className = 'menu-category-links';
    for (const category of group.categories) {
      const link = document.createElement('a');
      link.href = catalogLink({ category: category.value });
      link.textContent = category.label;
      links.append(link);
    }
    section.append(head, links);
    return section;
  }));
}
