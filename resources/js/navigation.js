import { brandNames, categoryGroups, filterBrands, catalogLink } from './taxonomy.js';

function categoryGroup(group, brand = '', collapsible = false) {
  const section = document.createElement(collapsible ? 'details' : 'div');
  section.className = 'menu-category-group';
  const title = document.createElement(collapsible ? 'summary' : 'h3');
  title.textContent = group.name;
  if (collapsible) {
    const count = document.createElement('span');
    count.className = 'category-group-count';
    count.textContent = group.categories.length;
    title.append(count);
  }
  const links = document.createElement('div');
  links.className = 'menu-category-links';
  for (const category of group.categories) {
    const link = document.createElement('a');
    link.href = catalogLink({ brand, category: category.value });
    link.textContent = category.label;
    links.append(link);
  }
  section.append(title, links);
  return section;
}

function initTaxonomyMenus() {
  const categoryMenu = document.getElementById('category-menu-groups');
  const brandMenu = document.getElementById('brand-menu-list');
  if (!categoryMenu || !brandMenu) return;
  categoryMenu.replaceChildren(...categoryGroups.map(group => categoryGroup(group, '', true)));
  const desktop = matchMedia('(min-width: 941px)');
  const syncGroups = () => {
    [...categoryMenu.children].forEach((group, index) => {
      group.open = desktop.matches || index === 0;
    });
  };
  desktop.addEventListener('change', syncGroups);
  syncGroups();
  const search = document.getElementById('brand-menu-query');
  const detail = document.getElementById('brand-menu-categories');
  const title = document.getElementById('brand-menu-title');
  const hint = document.getElementById('brand-menu-hint');
  const all = document.getElementById('brand-menu-all');
  let selected = '';
  function select(name) {
    selected = name;
    for (const button of brandMenu.querySelectorAll('button')) button.setAttribute('aria-pressed', String(button.dataset.brand === name));
    title.textContent = name || 'Mulai dari merekmu.';
    detail.hidden = !name;
    hint.hidden = !!name;
    all.hidden = !name;
    if (name) {
      all.href = '/brand?brand=' + encodeURIComponent(name);
      all.firstChild.textContent = 'Lihat semua ' + name + ' ';
      detail.replaceChildren(...categoryGroups.map(group => categoryGroup(group, name)));
      document.dispatchEvent(new CustomEvent('navigation:updated'));
    } else detail.replaceChildren();
  }
  function render() {
    const names = filterBrands(search.value);
    if (!names.includes(selected)) select('');
    brandMenu.replaceChildren(...names.map(name => {
      const item = document.createElement('li');
      const button = document.createElement('button');
      button.type = 'button';
      button.dataset.brand = name;
      button.setAttribute('aria-pressed', String(selected === name));
      button.setAttribute('aria-controls', 'brand-menu-categories');
      const label = document.createElement('span');
      label.textContent = name;
      const arrow = document.createElement('span');
      arrow.className = 'brand-menu-arrow';
      arrow.setAttribute('aria-hidden', 'true');
      arrow.textContent = '›';
      button.append(label, arrow);
      button.addEventListener('click', () => select(name));
      button.addEventListener('focus', () => select(name));
      button.addEventListener('pointerenter', event => { if (event.pointerType === 'mouse') select(name); });
      button.addEventListener('keydown', event => {
        const buttons = [...brandMenu.querySelectorAll('button')];
        const index = buttons.indexOf(button);
        let next;
        if (event.key === 'ArrowDown') next = (index + 1) % buttons.length;
        else if (event.key === 'ArrowUp') next = (index + buttons.length - 1) % buttons.length;
        else if (event.key === 'Home') next = 0;
        else if (event.key === 'End') next = buttons.length - 1;
        else if (event.key === 'ArrowRight') { event.preventDefault(); select(name); detail.querySelector('a')?.focus(); return; }
        else return;
        event.preventDefault(); buttons[next].focus();
      });
      item.append(button);
      return item;
    }));
    document.getElementById('brand-menu-count').textContent = names.length + ' dari ' + brandNames.length + ' merek';
    document.getElementById('brand-menu-empty').hidden = names.length > 0;
  }
  search.addEventListener('input', render);
  search.addEventListener('keydown', event => { if (event.key === 'ArrowDown') { event.preventDefault(); brandMenu.querySelector('button')?.focus(); } });
  detail.addEventListener('keydown', event => {
    if (event.key === 'ArrowLeft') { event.preventDefault(); brandMenu.querySelector('[aria-pressed="true"]')?.focus(); }
  });
  render();
}

export function initNavigation() {
  initTaxonomyMenus();
  const triggers = [...document.querySelectorAll('[data-nav-toggle]')];
  const hoverMenus = matchMedia('(min-width: 941px) and (hover: hover) and (pointer: fine)');
  const hoverOpened = new Set();
  let hoverTimer;
  function close(except) {
    clearTimeout(hoverTimer);
    for (const button of triggers) {
      if (button === except) continue;
      hoverOpened.delete(button);
      button.setAttribute('aria-expanded', 'false');
      document.getElementById(button.getAttribute('aria-controls')).hidden = true;
    }
  }
  for (const button of triggers) {
    const panel = document.getElementById(button.getAttribute('aria-controls'));
    const dropdown = button.closest('.nav-dropdown');
    dropdown.addEventListener('pointerenter', event => {
      if (!hoverMenus.matches || event.pointerType !== 'mouse') return;
      clearTimeout(hoverTimer);
      if (button.getAttribute('aria-expanded') === 'true') return;
      hoverTimer = setTimeout(() => {
        close(button);
        hoverOpened.add(button);
        button.setAttribute('aria-expanded', 'true');
        panel.hidden = false;
      }, 110);
    });
    dropdown.addEventListener('pointerleave', event => {
      if (!hoverMenus.matches || event.pointerType !== 'mouse') return;
      clearTimeout(hoverTimer);
      if (!hoverOpened.has(button)) return;
      hoverTimer = setTimeout(() => {
        if (hoverOpened.has(button) && !dropdown.contains(document.activeElement)) close();
      }, 220);
    });
    button.addEventListener('click', () => {
      clearTimeout(hoverTimer);
      if (hoverOpened.has(button) && button.getAttribute('aria-expanded') === 'true') {
        hoverOpened.delete(button);
        return;
      }
      const open = button.getAttribute('aria-expanded') !== 'true';
      close();
      button.setAttribute('aria-expanded', String(open));
      panel.hidden = !open;
    });
    button.addEventListener('keydown', event => {
      if (event.key !== 'ArrowDown') return;
      event.preventDefault(); close(button); hoverOpened.delete(button); button.setAttribute('aria-expanded', 'true'); panel.hidden = false;
      panel.querySelector('[data-autofocus],a,button')?.focus();
    });
    panel.addEventListener('click', event => {
      const link = event.target.closest('a[href]');
      if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
      setTimeout(() => close(), 0);
    });
  }
  hoverMenus.addEventListener('change', () => close());
  document.addEventListener('click', event => { if (!event.target.closest('.nav-dropdown')) close(); });
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    const open = triggers.find(button => button.getAttribute('aria-expanded') === 'true');
    close(); open?.focus();
  });
  document.querySelector('.navigation')?.addEventListener('toggle', event => { if (!event.target.open) close(); });
  document.addEventListener('focusin', event => { if (!event.target.closest('.nav-dropdown')) close(); });
  addEventListener('pagehide', () => close());
  addEventListener('pageshow', event => { if (event.persisted) close(); });
}

export function initBrandRail(rail) {
  if (!rail) return;
  rail.tabIndex = 0;
  rail.setAttribute('aria-label', 'Daftar brand. Geser atau gunakan tombol panah untuk melihat brand lainnya.');
  let drag;
  let dragged = false;
  rail.addEventListener('pointerdown', event => {
    if (event.pointerType !== 'mouse' || event.button !== 0) return;
    const bounds = rail.getBoundingClientRect();
    if (event.clientY >= bounds.top + rail.clientHeight) return;
    drag = { id: event.pointerId, x: event.clientX, scroll: rail.scrollLeft };
    dragged = false;
  });
  rail.addEventListener('pointermove', event => {
    if (!drag || event.pointerId !== drag.id) return;
    const distance = event.clientX - drag.x;
    if (!dragged && Math.abs(distance) < 5) return;
    dragged = true;
    rail.setPointerCapture(event.pointerId);
    rail.classList.add('is-dragging');
    rail.scrollLeft = drag.scroll - distance;
  });
  const release = () => { drag = undefined; rail.classList.remove('is-dragging'); };
  rail.addEventListener('pointerup', release);
  rail.addEventListener('pointercancel', release);
  rail.addEventListener('lostpointercapture', release);
  addEventListener('pointerup', release);
  rail.addEventListener('dragstart', event => event.preventDefault());
  rail.addEventListener('click', event => {
    if (!dragged) return;
    event.preventDefault(); event.stopPropagation(); dragged = false;
  }, true);
  rail.addEventListener('keydown', event => {
    if (event.ctrlKey || event.metaKey || event.altKey || event.target !== rail || !['ArrowLeft','ArrowRight','Home','End'].includes(event.key)) return;
    event.preventDefault();
    const behavior = matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
    if (event.key === 'Home' || event.key === 'End') rail.scrollTo({ left: event.key === 'Home' ? 0 : rail.scrollWidth, behavior });
    else rail.scrollBy({ left: event.key === 'ArrowRight' ? 220 : -220, behavior });
  });
}
