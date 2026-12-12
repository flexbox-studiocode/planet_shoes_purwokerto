import { categoryGroups, catalogLink } from './taxonomy.js';
import { initBrandRail } from './navigation.js';

export function initCategoryRail() {
  const rail = document.getElementById('category-grid');
  if (!rail) return;
  initBrandRail(rail);
  rail.setAttribute('aria-label', 'Pilihan kategori, geser ke samping');
  const carousel = rail.closest('[data-category-carousel]');
  if (!carousel) return;
  const previous = carousel.querySelector('[data-category-prev]');
  const next = carousel.querySelector('[data-category-next]');
  const update = () => {
    previous.disabled = rail.scrollLeft <= 2;
    next.disabled = rail.scrollLeft >= rail.scrollWidth - rail.clientWidth - 2;
  };
  const move = direction => {
    const card = rail.firstElementChild;
    const step = card ? card.getBoundingClientRect().width + (parseFloat(getComputedStyle(rail).columnGap) || 0) : rail.clientWidth;
    if (step <= 0) return;
    rail.scrollBy({ left: direction * step * Math.max(1, Math.floor(rail.clientWidth / step)), behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
  };
  previous.addEventListener('click', () => move(-1));
  next.addEventListener('click', () => move(1));
  rail.addEventListener('scroll', update, { passive: true });
  new ResizeObserver(update).observe(rail);
  update();
}

export function initCategoryDirectory() {
  const target = document.getElementById('category-directory-groups');
  if (!target) return;
  target.replaceChildren(...categoryGroups.map(group => {
    const section = document.createElement('section');
    section.className = 'category-directory-group';
    const heading = document.createElement('h3');
    heading.textContent = group.name;
    const links = document.createElement('div');
    links.className = 'menu-category-links';
    for (const category of group.categories) {
      const link = document.createElement('a');
      link.href = catalogLink({ category: category.value });
      link.textContent = category.label;
      links.append(link);
    }
    section.append(heading, links);
    return section;
  }));
}
