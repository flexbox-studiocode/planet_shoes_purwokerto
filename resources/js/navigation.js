import { brandNames, categoryGroups, shoppingCategoryGroups, filterBrands, catalogLink } from './taxonomy.js';

function categoryIcon(kind) {
  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  for (const [name, value] of Object.entries({ viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '1.6', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' })) svg.setAttribute(name, value);
  const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
  path.setAttribute('d', {
    shoe: 'M3 14V7l5 3 4-1 3 5 5 2a2 2 0 0 1 1 2v2H3v-6Zm0 3h18M10 12l2-1m0 3 2-1',
    shirt: 'm8 3-6 4 3 5 3-2v11h8V10l3 2 3-5-6-4a4 4 0 0 1-8 0Z',
    bag: 'M5 8h14l1 13H4L5 8Zm3 0V6a4 4 0 0 1 8 0v2',
  }[kind] || 'M5 8h14v13H5Z');
  svg.append(path);
  return svg;
}

function categoryGroup(group, brand = '', collapsible = false) {
  const section = document.createElement(collapsible ? 'details' : 'div');
  section.className = 'menu-category-group';
  const title = document.createElement(collapsible ? 'summary' : 'h3');
  title.textContent = group.name;
  if (collapsible && group.description) {
    section.classList.add('shopping-category-card');
    const icon = document.createElement('span');
    icon.className = 'shopping-category-icon';
    icon.append(categoryIcon(group.icon));
    const copy = document.createElement('span');
    copy.className = 'shopping-category-copy';
    const name = document.createElement('span');
    name.className = 'shopping-category-name';
    name.textContent = group.name;
    const description = document.createElement('span');
    description.className = 'shopping-category-description';
    description.textContent = group.description;
    copy.append(name, description);
    title.replaceChildren(icon, copy);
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

function createCategoryMenuInitializer() {
  const categoryMenu = document.getElementById('category-menu-groups');
  if (!categoryMenu) return () => {};
  let built = false;
  const desktop = matchMedia('(min-width: 941px)');
  return () => {
    if (built) return;
    built = true;
    categoryMenu.replaceChildren(...shoppingCategoryGroups().map(group => categoryGroup(group, '', true)));
    const syncGroups = () => {
      [...categoryMenu.children].forEach((group, index) => {
        group.open = desktop.matches || index === 0;
        const summary = group.querySelector('summary');
        if (summary) summary.tabIndex = desktop.matches ? -1 : 0;
      });
    };
    categoryMenu.addEventListener('click', event => {
      if (desktop.matches && event.target.closest('summary')) event.preventDefault();
    });
    categoryMenu.addEventListener('keydown', event => {
      if (desktop.matches && (event.key === 'Enter' || event.key === ' ') && event.target.closest('summary')) event.preventDefault();
    });
    desktop.addEventListener('change', syncGroups);
    syncGroups();
    document.dispatchEvent(new CustomEvent('navigation:updated'));
  };
}

function createBrandMenuInitializer() {
  const brandMenu = document.getElementById('brand-menu-list');
  if (!brandMenu) return () => {};
  let built = false;
  return () => {
    if (built) return;
    built = true;
    const search = document.getElementById('brand-menu-query');
    const detail = document.getElementById('brand-menu-categories');
    const title = document.getElementById('brand-menu-title');
    const hint = document.getElementById('brand-menu-hint');
    const all = document.getElementById('brand-menu-all');
    let selected = '';
    function select(name) {
      if (selected === name) return;
      selected = name;
      for (const button of brandMenu.querySelectorAll('button')) {
        button.setAttribute('aria-pressed', String(button.dataset.brand === name));
      }
      title.textContent = name || 'Mulai dari merekmu.';
      detail.hidden = !name;
      hint.hidden = !!name;
      all.hidden = !name;
      if (name) {
        all.href = '/brand?brand=' + encodeURIComponent(name);
        all.firstChild.textContent = 'Lihat semua ' + name + ' ';
        detail.replaceChildren(...categoryGroups.map(group => categoryGroup(group, name)));
        document.dispatchEvent(new CustomEvent('navigation:updated'));
      } else {
        detail.replaceChildren();
      }
    }
    function render() {
      const names = filterBrands(search.value);
      if (selected && !names.includes(selected)) select('');
      const fragment = document.createDocumentFragment();
      for (const name of names) {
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
        item.append(button);
        fragment.append(item);
      }
      brandMenu.replaceChildren(fragment);
      document.getElementById('brand-menu-count').textContent = names.length + ' dari ' + brandNames.length + ' merek';
      document.getElementById('brand-menu-empty').hidden = names.length > 0;
    }
    brandMenu.addEventListener('click', event => {
      const button = event.target.closest('button[data-brand]');
      if (button) select(button.dataset.brand);
    });
    brandMenu.addEventListener('focusin', event => {
      const button = event.target.closest('button[data-brand]');
      if (button) select(button.dataset.brand);
    });
    brandMenu.addEventListener('pointerover', event => {
      if (event.pointerType !== 'mouse') return;
      const button = event.target.closest('button[data-brand]');
      if (button) select(button.dataset.brand);
    });
    brandMenu.addEventListener('keydown', event => {
      const button = event.target.closest('button[data-brand]');
      if (!button) return;
      const buttons = [...brandMenu.querySelectorAll('button[data-brand]')];
      const index = buttons.indexOf(button);
      let next;
      if (event.key === 'ArrowDown') next = (index + 1) % buttons.length;
      else if (event.key === 'ArrowUp') next = (index + buttons.length - 1) % buttons.length;
      else if (event.key === 'Home') next = 0;
      else if (event.key === 'End') next = buttons.length - 1;
      else if (event.key === 'ArrowRight') { event.preventDefault(); select(button.dataset.brand); detail.querySelector('a')?.focus(); return; }
      else return;
      event.preventDefault();
      buttons[next].focus();
    });
    search.addEventListener('input', render);
    search.addEventListener('keydown', event => {
      if (event.key === 'ArrowDown') { event.preventDefault(); brandMenu.querySelector('button[data-brand]')?.focus(); }
    });
    detail.addEventListener('keydown', event => {
      if (event.key === 'ArrowLeft') { event.preventDefault(); brandMenu.querySelector('[aria-pressed="true"]')?.focus(); }
    });
    render();
    document.dispatchEvent(new CustomEvent('navigation:updated'));
  };
}

export function initNavigation() {
  const mobileCategories = document.getElementById('mobile-shopping-categories');
  if (mobileCategories) {
    const groups = shoppingCategoryGroups().map(group => categoryGroup(group, '', true));
    groups.forEach(group => group.setAttribute('name', 'mobile-shopping-category'));
    mobileCategories.replaceChildren(...groups);
  }
  const ensureCategoryMenu = createCategoryMenuInitializer();
  const ensureBrandMenu = createBrandMenuInitializer();
  const ensureForPanel = panelId => {
    if (panelId === 'nav-categories') ensureCategoryMenu();
    else if (panelId === 'nav-brands') ensureBrandMenu();
  };

  const triggers = [...document.querySelectorAll('[data-nav-toggle]')];
  const accountTrigger = document.querySelector('[data-account-toggle]');
  const accountPanel = accountTrigger ? document.getElementById(accountTrigger.getAttribute('aria-controls')) : null;
  const accountDropdown = accountTrigger?.closest('[data-account-dropdown]') || null;
  const hoverMenus = matchMedia('(min-width: 941px) and (hover: hover) and (pointer: fine)');
  const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const hoverOpened = new Set();
  let hoverTimer;
  let accountCloseTimer;
  let accountPositionFrame = 0;
  const ACCOUNT_GAP = 12;

  // Keep the popover right-aligned to the trigger, clamped inside the viewport
  // so it never causes horizontal scrolling or gets cut off on small screens.
  function positionAccountPanel() {
    if (!accountTrigger || !accountPanel || accountPanel.hidden) return;
    const viewportWidth = document.documentElement.clientWidth;
    const triggerRect = accountTrigger.getBoundingClientRect();
    const anchorRect = (accountDropdown || accountTrigger).getBoundingClientRect();
    const panelWidth = accountPanel.offsetWidth;
    // Prefer right-aligning to the trigger; when that would overflow the left
    // edge, shift the panel to hug the viewport's right margin instead.
    let leftEdge = triggerRect.right - panelWidth;
    if (leftEdge < ACCOUNT_GAP) leftEdge = viewportWidth - panelWidth - ACCOUNT_GAP;
    leftEdge = Math.max(ACCOUNT_GAP, leftEdge);
    accountPanel.style.left = `${Math.round(leftEdge - anchorRect.left)}px`;
    accountPanel.style.right = 'auto';
    const availableHeight = window.innerHeight - triggerRect.bottom - 2 * ACCOUNT_GAP;
    accountPanel.style.maxHeight = `${Math.round(Math.max(120, Math.min(480, availableHeight)))}px`;
  }
  function scheduleAccountPosition() {
    if (accountPositionFrame) return;
    accountPositionFrame = requestAnimationFrame(() => {
      accountPositionFrame = 0;
      positionAccountPanel();
    });
  }
  function hideAccountPanelNow() {
    if (!accountPanel) return;
    clearTimeout(accountCloseTimer);
    accountPanel.classList.remove('is-closing');
    accountPanel.hidden = true;
  }
  function closeAccount() {
    if (!accountTrigger || !accountPanel) return;
    accountTrigger.setAttribute('aria-expanded', 'false');
    clearTimeout(accountCloseTimer);
    if (accountPanel.hidden) return;
    if (reduceMotion.matches) {
      hideAccountPanelNow();
      return;
    }
    accountPanel.classList.remove('is-open');
    accountPanel.classList.add('is-closing');
    accountCloseTimer = setTimeout(hideAccountPanelNow, 170);
  }
  function openAccount() {
    if (!accountTrigger || !accountPanel) return;
    clearTimeout(accountCloseTimer);
    accountPanel.classList.remove('is-closing');
    accountPanel.hidden = false;
    accountPanel.classList.add('is-open');
    accountTrigger.setAttribute('aria-expanded', 'true');
    positionAccountPanel();
    document.dispatchEvent(new CustomEvent('navigation:panel-opened'));
  }
  function close(except) {
    clearTimeout(hoverTimer);
    closeAccount();
    for (const button of triggers) {
      if (button === except) continue;
      hoverOpened.delete(button);
      button.setAttribute('aria-expanded', 'false');
      document.getElementById(button.getAttribute('aria-controls')).hidden = true;
    }
  }
  if (accountTrigger && accountPanel) {
    accountTrigger.addEventListener('click', () => {
      const open = accountTrigger.getAttribute('aria-expanded') !== 'true';
      close();
      if (open) openAccount();
    });
    accountTrigger.addEventListener('keydown', event => {
      if (event.key !== 'ArrowDown') return;
      event.preventDefault();
      close();
      openAccount();
      accountPanel.querySelector('[role="menuitem"]')?.focus();
    });
    accountPanel.addEventListener('keydown', event => {
      const items = [...accountPanel.querySelectorAll('[role="menuitem"]')];
      if (!items.length) return;
      const index = items.indexOf(document.activeElement);
      let next;
      if (event.key === 'ArrowDown') next = (index + 1) % items.length;
      else if (event.key === 'ArrowUp') next = (index + items.length - 1) % items.length;
      else if (event.key === 'Home') next = 0;
      else if (event.key === 'End') next = items.length - 1;
      else return;
      event.preventDefault();
      items[next].focus();
    });
    accountPanel.addEventListener('click', event => {
      const link = event.target.closest('a[href]');
      if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
      setTimeout(() => closeAccount(), 0);
    });
    addEventListener('resize', scheduleAccountPosition, { passive: true });
    addEventListener('scroll', scheduleAccountPosition, { passive: true });
  }
  for (const button of triggers) {
    const panelId = button.getAttribute('aria-controls');
    const panel = document.getElementById(panelId);
    const dropdown = button.closest('.nav-dropdown');
    dropdown.addEventListener('pointerenter', event => {
      if (!hoverMenus.matches || event.pointerType !== 'mouse') return;
      clearTimeout(hoverTimer);
      if (button.getAttribute('aria-expanded') === 'true') return;
      hoverTimer = setTimeout(() => {
        ensureForPanel(panelId);
        close(button);
        hoverOpened.add(button);
        button.setAttribute('aria-expanded', 'true');
        panel.hidden = false;
        document.dispatchEvent(new CustomEvent('navigation:panel-opened'));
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
      if (open) ensureForPanel(panelId);
      close();
      button.setAttribute('aria-expanded', String(open));
      panel.hidden = !open;
      if (open) document.dispatchEvent(new CustomEvent('navigation:panel-opened'));
    });
    button.addEventListener('keydown', event => {
      if (event.key !== 'ArrowDown') return;
      event.preventDefault();
      ensureForPanel(panelId);
      close(button);
      hoverOpened.delete(button);
      button.setAttribute('aria-expanded', 'true');
      panel.hidden = false;
      document.dispatchEvent(new CustomEvent('navigation:panel-opened'));
      panel.querySelector('[data-autofocus],a,button')?.focus();
    });
    panel.addEventListener('click', event => {
      const link = event.target.closest('a[href]');
      if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
      setTimeout(() => close(), 0);
    });
  }
  hoverMenus.addEventListener('change', () => close());
  document.addEventListener('click', event => {
    if (!event.target.closest('.nav-dropdown')) {
      for (const button of triggers) {
        hoverOpened.delete(button);
        button.setAttribute('aria-expanded', 'false');
        document.getElementById(button.getAttribute('aria-controls')).hidden = true;
      }
    }
    if (accountDropdown && !accountDropdown.contains(event.target)) closeAccount();
  });
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    if (accountTrigger?.getAttribute('aria-expanded') === 'true') {
      closeAccount();
      accountTrigger.focus();
      return;
    }
    const open = triggers.find(button => button.getAttribute('aria-expanded') === 'true');
    close();
    open?.focus();
  });
  document.querySelector('.navigation')?.addEventListener('toggle', event => { if (!event.target.open) close(); });
  document.addEventListener('focusin', event => {
    if (!event.target.closest('.nav-dropdown')) {
      for (const button of triggers) {
        hoverOpened.delete(button);
        button.setAttribute('aria-expanded', 'false');
        document.getElementById(button.getAttribute('aria-controls')).hidden = true;
      }
    }
    if (accountDropdown && !accountDropdown.contains(event.target)) closeAccount();
  });
  document.addEventListener('navigation:close-panels', () => close());
  addEventListener('pagehide', () => close());
  addEventListener('pageshow', event => { if (event.persisted) close(); });
}

export function initBrandRail(rail) {
  if (!rail) return;
  rail.tabIndex = 0;
  rail.setAttribute('aria-label', 'Daftar brand. Geser atau gunakan tombol panah untuk melihat brand lainnya.');
  let drag;
  let dragged = false;
  let lastX = 0;
  let lastTime = 0;
  let vx = 0;
  let inertiaFrame = 0;
  const stopInertia = () => {
    if (inertiaFrame) {
      cancelAnimationFrame(inertiaFrame);
      inertiaFrame = 0;
    }
    rail.classList.remove('is-scrubbing');
  };
  const startInertia = initialVx => {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches || Math.abs(initialVx) <= 0.18) return;
    stopInertia();
    let velocity = initialVx * 16;
    let prev = performance.now();
    rail.classList.add('is-scrubbing');
    const step = now => {
      const dt = Math.min(48, Math.max(8, now - prev));
      prev = now;
      const before = rail.scrollLeft;
      rail.scrollLeft = before - velocity * (dt / 16);
      const moved = rail.scrollLeft !== before;
      velocity *= Math.pow(0.92, dt / 16);
      if (!moved || Math.abs(velocity) < 0.35) {
        inertiaFrame = 0;
        rail.classList.remove('is-scrubbing');
        return;
      }
      inertiaFrame = requestAnimationFrame(step);
    };
    inertiaFrame = requestAnimationFrame(step);
  };
  const release = () => {
    const wasDragged = dragged;
    const releaseVx = vx;
    drag = undefined;
    vx = 0;
    rail.classList.remove('is-dragging');
    removeEventListener('pointerup', release);
    if (wasDragged) startInertia(releaseVx);
  };
  rail.addEventListener('pointerdown', event => {
    if (event.pointerType !== 'mouse' || event.button !== 0) return;
    stopInertia();
    const bounds = rail.getBoundingClientRect();
    if (event.clientY >= bounds.top + rail.clientHeight) return;
    drag = { id: event.pointerId, x: event.clientX, scroll: rail.scrollLeft };
    lastX = event.clientX;
    lastTime = performance.now();
    vx = 0;
    dragged = false;
    addEventListener('pointerup', release);
  });
  rail.addEventListener('pointermove', event => {
    if (!drag || event.pointerId !== drag.id) return;
    const distance = event.clientX - drag.x;
    if (!dragged && Math.abs(distance) < 5) return;
    const now = performance.now();
    const dt = Math.max(1, now - lastTime);
    const instantVx = (event.clientX - lastX) / dt;
    vx = vx * 0.45 + instantVx * 0.55;
    lastX = event.clientX;
    lastTime = now;
    dragged = true;
    rail.setPointerCapture(event.pointerId);
    rail.classList.add('is-dragging');
    rail.scrollLeft = drag.scroll - distance;
  });
  rail.addEventListener('pointerup', release);
  rail.addEventListener('pointercancel', release);
  rail.addEventListener('lostpointercapture', release);
  rail.addEventListener('wheel', stopInertia, { passive: true });
  rail.addEventListener('dragstart', event => event.preventDefault());
  rail.addEventListener('click', event => {
    if (!dragged) return;
    event.preventDefault();
    event.stopPropagation();
    dragged = false;
  }, true);
  rail.addEventListener('keydown', event => {
    if (event.ctrlKey || event.metaKey || event.altKey || event.target !== rail || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
    event.preventDefault();
    stopInertia();
    const behavior = matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
    if (event.key === 'Home' || event.key === 'End') rail.scrollTo({ left: event.key === 'Home' ? 0 : rail.scrollWidth, behavior });
    else rail.scrollBy({ left: event.key === 'ArrowRight' ? 220 : -220, behavior });
  });
  addEventListener('pagehide', stopInertia);
}

export function initRailScrollbar(rail, scrollbar) {
  if (!rail || !scrollbar) return;
  rail.classList.add('has-rail-scrollbar');
  const bar = scrollbar.closest?.('[data-rail-scrollbar-bar]') || null;
  const prevBtn = bar?.querySelector?.('[data-rail-prev]') || null;
  const nextBtn = bar?.querySelector?.('[data-rail-next]') || null;
  let pointerDown = false;
  let scrubbing = false;
  let startX = 0;
  let scrubFrame = 0;
  let scrubTarget = 0;
  const scrollLimit = () => Math.max(0, rail.scrollWidth - rail.clientWidth);
  const stopScrub = () => {
    if (scrubFrame) {
      cancelAnimationFrame(scrubFrame);
      scrubFrame = 0;
    }
    if (!scrubbing) rail.classList.remove('is-scrubbing');
  };
  const animateScrub = () => {
    const diff = scrubTarget - rail.scrollLeft;
    if (Math.abs(diff) < 0.6) {
      rail.scrollLeft = scrubTarget;
      scrubFrame = 0;
      if (!scrubbing) rail.classList.remove('is-scrubbing');
      return;
    }
    rail.scrollLeft += diff * 0.28;
    scrubFrame = requestAnimationFrame(animateScrub);
  };
  function sync() {
    const limit = scrollLimit();
    const isHidden = limit < 2;
    if (bar) bar.hidden = isHidden;
    scrollbar.hidden = isHidden;
    if (!pointerDown) scrollbar.value = limit ? String(Math.round(rail.scrollLeft / limit * 1000)) : '0';
    if (!isHidden) {
      const thumb = Math.min(scrollbar.clientWidth, Math.max(24, scrollbar.clientWidth * rail.clientWidth / rail.scrollWidth));
      scrollbar.style.setProperty('--rail-thumb', thumb + 'px');
      if (prevBtn) prevBtn.disabled = rail.scrollLeft <= 1;
      if (nextBtn) nextBtn.disabled = rail.scrollLeft >= limit - 1;
    } else {
      if (prevBtn) prevBtn.disabled = true;
      if (nextBtn) nextBtn.disabled = true;
    }
  }
  const scrollByArrow = direction => {
    const limit = scrollLimit();
    if (limit < 2) return;
    stopScrub();
    rail.classList.remove('is-scrubbing');
    const step = Math.max(220, Math.round(rail.clientWidth * 0.65));
    let target = rail.scrollLeft + direction * step;
    if (target <= 32) target = 0;
    else if (limit - target <= 32) target = limit;
    else target = Math.max(0, Math.min(limit, target));
    const behavior = matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
    rail.scrollTo({ left: target, behavior });
  };
  prevBtn?.addEventListener('click', () => scrollByArrow(-1));
  nextBtn?.addEventListener('click', () => scrollByArrow(1));
  const endPointer = () => {
    pointerDown = false;
    scrubbing = false;
    if (!scrubFrame) rail.classList.remove('is-scrubbing');
    removeEventListener('pointerup', endPointer);
    removeEventListener('pointercancel', endPointer);
  };
  scrollbar.addEventListener('pointerdown', event => {
    pointerDown = true;
    scrubbing = false;
    startX = event.clientX;
    addEventListener('pointerup', endPointer);
    addEventListener('pointercancel', endPointer);
  });
  scrollbar.addEventListener('pointermove', event => {
    if (!pointerDown || scrubbing || Math.abs(event.clientX - startX) < 4) return;
    scrubbing = true;
    rail.classList.add('is-scrubbing');
  });
  scrollbar.addEventListener('input', () => {
    const target = Number(scrollbar.value) / 1000 * scrollLimit();
    const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduce) {
      stopScrub();
      rail.classList.remove('is-scrubbing');
      rail.scrollTo({ left: target, behavior: 'instant' });
      return;
    }
    if (scrubbing) {
      scrubTarget = target;
      rail.classList.add('is-scrubbing');
      if (!scrubFrame) scrubFrame = requestAnimationFrame(animateScrub);
      return;
    }
    stopScrub();
    rail.classList.remove('is-scrubbing');
    rail.scrollTo({ left: target, behavior: 'smooth' });
  });
  rail.addEventListener('wheel', () => { stopScrub(); rail.classList.remove('is-scrubbing'); }, { passive: true });
  rail.addEventListener('pointerdown', () => { stopScrub(); rail.classList.remove('is-scrubbing'); });
  rail.addEventListener('keydown', () => { stopScrub(); rail.classList.remove('is-scrubbing'); });
  rail.addEventListener('scroll', sync, { passive: true });
  addEventListener('pagehide', () => {
    pointerDown = false;
    scrubbing = false;
    stopScrub();
    rail.classList.remove('is-scrubbing');
  });
  const observer = new ResizeObserver(sync);
  observer.observe(rail);
  sync();
}
