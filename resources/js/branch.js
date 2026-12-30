export const BRANCH_STORAGE_KEY = 'planet_shoes_preferred_branch';
export const DEFAULT_BRANCH_ID = 'purwokerto';

export const BRANCHES = Object.freeze({
  purwokerto: Object.freeze({
    id: 'purwokerto',
    tag: '01 / BANYUMAS',
    name: 'Planet Shoes Purwokerto',
    city: 'Purwokerto',
    address: 'Glempang, Purwokerto Lor, Banyumas',
    area: 'Purwokerto · Jawa Tengah',
    href: '/cabang#purwokerto',
    instagramHandle: '@planetshoespwt.id',
    instagramUrl: 'https://www.instagram.com/planetshoespwt.id/',
    mapsUrl: 'https://www.google.com/maps/search/?api=1&query=Planet+Shoes+Purwokerto',
  }),
  purbalingga: Object.freeze({
    id: 'purbalingga',
    tag: '02 / PURBALINGGA',
    name: 'Planet Shoes Purbalingga',
    city: 'Purbalingga',
    address: 'Jl. Jend. Sudirman No. 162, Purbalingga Wetan',
    area: 'Purbalingga · Jawa Tengah',
    href: '/cabang#purbalingga',
    instagramHandle: '@planetshoespurbalingga',
    instagramUrl: 'https://www.instagram.com/planetshoespurbalingga/',
    mapsUrl: 'https://www.google.com/maps/search/?api=1&query=Planet+Shoes+Purbalingga',
  }),
});

export const VALID_BRANCH_IDS = Object.freeze(Object.keys(BRANCHES));

export function getBranch(branchId) {
  return isValidBranchId(branchId) ? BRANCHES[branchId] : BRANCHES[DEFAULT_BRANCH_ID];
}

export function replaceExclusiveBranchText(text, branch) {
  if (typeof text !== 'string' || !text) return text;
  return text
    .replace(/Planet Shoes (?:Purwokerto|Purbalingga)(?!\s*(?:&|dan|and)\s*(?:Purwokerto|Purbalingga))/g, branch.name)
    .replace(/(Komunitas Lari|Events in) (?:Purwokerto|Purbalingga)\b/g, `$1 ${branch.city}`);
}

export function syncBranchContent(branchId, root = typeof document !== 'undefined' ? document : null) {
  const branch = getBranch(branchId);
  if (!root || typeof root.querySelectorAll !== 'function') return branch;

  const isInsideBranchCard = el => Boolean(el?.closest?.('[data-branch-card]'));

  for (const map of root.querySelectorAll('[data-branch-map]')) {
    if (root.documentElement?.dataset.serverBranch === branch.id && map.getAttribute('href') !== '/cabang') continue;
    map.setAttribute('href', branch.mapsUrl);
    map.querySelector('[data-map-branch]').dataset.mapBranch = branch.id;
    map.querySelector('[data-map-name]').textContent = branch.name;
    map.querySelector('[data-map-address]').textContent = branch.address;
  }

  const socialTiles = root.querySelectorAll('.social-wall .social-tile');
  socialTiles.forEach((tile, index) => {
    tile.setAttribute('href', branch.instagramUrl);
    tile.setAttribute('aria-label', `Buka Instagram Planet Shoes (${branch.instagramHandle}) — foto koleksi ${index + 1}`);
  });

  for (const link of root.querySelectorAll('.social-wall .social-link')) {
    link.setAttribute('href', branch.instagramUrl);
    const label = link.querySelector('span:not(.sr-only)');
    if (label) label.textContent = branch.instagramHandle;
  }

  for (const el of root.querySelectorAll('[data-branch-ig-link]')) {
    if (isInsideBranchCard(el)) continue;
    el.setAttribute('href', branch.instagramUrl);
  }

  for (const el of root.querySelectorAll('[data-branch-ig-handle]')) {
    if (isInsideBranchCard(el)) continue;
    el.textContent = branch.instagramHandle;
  }

  for (const el of root.querySelectorAll('[data-branch-ig-desc]')) {
    if (isInsideBranchCard(el)) continue;
    el.textContent = `Informasi produk dan aktivitas ${branch.name}.`;
  }

  for (const el of root.querySelectorAll('[data-branch-name]')) {
    if (isInsideBranchCard(el)) continue;
    el.textContent = branch.name;
  }

  for (const el of root.querySelectorAll('[data-branch-daily-label]')) {
    if (isInsideBranchCard(el)) continue;
    el.textContent = `Buka Setiap Hari di ${branch.city}`;
  }

  for (const el of root.querySelectorAll('[data-branch-location-link]')) {
    if (isInsideBranchCard(el)) continue;
    el.textContent = branch.city;
    el.setAttribute('href', branch.href);
  }

  for (const anchor of root.querySelectorAll('a[href*="instagram.com/planetshoes"]')) {
    if (isInsideBranchCard(anchor)) continue;
    anchor.setAttribute('href', branch.instagramUrl);
    if (!anchor.children?.length) {
      const text = anchor.textContent.trim();
      if (/^Instagram\s+@planetshoes(?:pwt\.id|purbalingga)$/i.test(text)) {
        anchor.textContent = `Instagram ${branch.instagramHandle}`;
      } else if (/^@planetshoes(?:pwt\.id|purbalingga)$/i.test(text)) {
        anchor.textContent = branch.instagramHandle;
      }
    }
  }

  const catDesc = root.querySelector?.('#catalog-description');
  if (catDesc && /^(?:Temukan sepatu dan perlengkapan olahraga untuk aktivitasmu di|Find footwear and sports equipment for your activities at) Planet Shoes (?:Purwokerto|Purbalingga)\.$/i.test(catDesc.textContent.trim())) {
    catDesc.textContent = `Temukan sepatu dan perlengkapan olahraga untuk aktivitasmu di ${branch.name}.`;
  }

  if (typeof root.title === 'string' && root.title) {
    const nextTitle = replaceExclusiveBranchText(root.title, branch);
    if (nextTitle !== root.title) root.title = nextTitle;
  }

  return branch;
}

function getDefaultLocalStorage() {
  try {
    return typeof window !== 'undefined' ? window.localStorage : typeof localStorage !== 'undefined' ? localStorage : null;
  } catch {
    return null;
  }
}

export function isValidBranchId(value) {
  return typeof value === 'string' && Object.hasOwn(BRANCHES, value);
}

export function readPreferredBranch(storage = getDefaultLocalStorage()) {
  if (!storage) return null;
  let stored = null;
  try {
    stored = storage.getItem(BRANCH_STORAGE_KEY);
  } catch {
    return null;
  }
  if (stored === null || stored === '') return null;
  if (isValidBranchId(stored)) return stored;
  try {
    storage.removeItem(BRANCH_STORAGE_KEY);
  } catch {
    /* Storage may be read-only or restricted. */
  }
  return null;
}

export function savePreferredBranch(branchId, storage = getDefaultLocalStorage()) {
  if (!isValidBranchId(branchId)) {
    return { ok: false, persisted: false, branch: null };
  }
  if (!storage) {
    return { ok: true, persisted: false, branch: branchId };
  }
  try {
    storage.setItem(BRANCH_STORAGE_KEY, branchId);
    return { ok: true, persisted: true, branch: branchId };
  } catch {
    return { ok: true, persisted: false, branch: branchId };
  }
}

export function shouldShowFirstVisitModal({ local = getDefaultLocalStorage() } = {}) {
  return !readPreferredBranch(local);
}

export function initBranchSelection({ toast, closeOverlays } = {}) {
  const dialog = document.getElementById('branch-dialog');
  if (!dialog) return;

  const serverBranch = document.documentElement.dataset.serverBranch;
  const preferred = readPreferredBranch();
  let currentBranch = preferred && isValidBranchId(serverBranch) ? serverBranch : preferred;
  if (currentBranch && currentBranch !== preferred) savePreferredBranch(currentBranch);
  let lastFocused = null;

  function replayAnimClass(el, className) {
    if (!el) return;
    el.classList.remove(className);
    void el.offsetWidth;
    el.classList.add(className);
    el.addEventListener('animationend', () => el.classList.remove(className), { once: true });
  }

  function syncBranchUi(branchId, { animate = false, previousBranch = null } = {}) {
    if (isValidBranchId(branchId)) {
      document.documentElement.dataset.preferredBranch = branchId;
    } else {
      delete document.documentElement.dataset.preferredBranch;
    }

    for (const option of dialog.querySelectorAll('[data-branch-select]')) {
      const active = option.dataset.branchSelect === branchId;
      option.setAttribute('aria-pressed', String(active));
      const badge = option.querySelector('.branch-option-badge');
      if (badge) badge.hidden = !active;
    }

    for (const link of document.querySelectorAll('[data-branch-link]')) {
      const active = link.dataset.branchLink === branchId;
      link.toggleAttribute('data-branch-active', active);
      const badge = link.querySelector('.branch-nav-badge');
      if (badge) badge.hidden = !active;
    }

    for (const card of document.querySelectorAll('[data-branch-card]')) {
      const active = card.dataset.branchCard === branchId;
      card.classList.toggle('is-preferred-branch', active);
      const activePill = card.querySelector('[data-branch-active-pill]');
      if (activePill) activePill.hidden = !active;
      const button = card.querySelector('[data-branch-card-select]');
      if (button) {
        button.setAttribute('aria-pressed', String(active));
        button.textContent = active ? '✓ Cabang aktif' : 'Pindah ke cabang ini →';
      }
    }

    const hasBranch = isValidBranchId(branchId);
    const city = hasBranch ? BRANCHES[branchId].city : '';
    for (const el of document.querySelectorAll('.branch-nav-dropdown')) {
      el.classList.toggle('has-branch', hasBranch);
    }
    for (const el of document.querySelectorAll('[data-branch-nav-city]')) {
      if (hasBranch) el.textContent = city;
    }
    for (const el of document.querySelectorAll('[data-branch-nav-pill], [data-mobile-header-branch]')) {
      el.hidden = !hasBranch;
    }
    for (const trigger of document.querySelectorAll('.nav-branch-trigger')) {
      trigger.setAttribute(
        'aria-label',
        hasBranch ? `Cabang aktif: ${BRANCHES[branchId].name}. Buka daftar cabang` : 'Buka daftar cabang',
      );
    }
    for (const pill of document.querySelectorAll('.nav-branch-trigger [data-branch-nav-pill]')) {
      const cityEl = pill.querySelector('.nav-branch-city');
      if (!hasBranch) {
        pill.classList.remove('is-morph-entering', 'is-pulsing');
        cityEl?.classList.remove('is-ticker-swapping');
      } else if (animate) {
        if (!isValidBranchId(previousBranch)) {
          replayAnimClass(pill, 'is-morph-entering');
          replayAnimClass(pill, 'is-pulsing');
        } else if (previousBranch !== branchId) {
          replayAnimClass(cityEl, 'is-ticker-swapping');
          replayAnimClass(pill, 'is-pulsing');
        }
      }
    }
    const mobileHeaderBtn = document.querySelector('[data-mobile-header-branch] button');
    if (mobileHeaderBtn) {
      mobileHeaderBtn.setAttribute(
        'aria-label',
        hasBranch ? `Cabang aktif: ${BRANCHES[branchId].name}. Ganti cabang` : 'Ganti cabang aktif',
      );
    }

    syncBranchContent(branchId, document);

    document.dispatchEvent(new CustomEvent('storefront:branch-changed', {
      detail: { branch: branchId || null },
    }));
  }

  function applyBranch(branchId, { notify = true, closeModal = false } = {}) {
    const saved = savePreferredBranch(branchId);
    if (!saved.ok) return false;
    const previousBranch = currentBranch;
    currentBranch = saved.branch;
    syncBranchUi(currentBranch, { animate: true, previousBranch });
    if (closeModal && dialog.open) {
      dialog.close('selected');
    }
    if (notify && toast) {
      toast('Cabang pilihan: ' + BRANCHES[currentBranch].name + '.');
    }

    // The browser preference is only a convenience. The server is the source
    // of truth for the active branch: submit the validated switch form so the
    // session (and the cart/branch scoping) follow the choice.
    submitServerBranchSwitch(currentBranch);

    return true;
  }

  function submitServerBranchSwitch(branchId) {
    const form = document.getElementById('branch-switch-form');
    if (!form || !isValidBranchId(branchId) || !serverBranch) return;
    const input = form.querySelector('input[name="branch"]');
    if (input) input.value = branchId;
    if (typeof form.requestSubmit === 'function') {
      form.requestSubmit();
    } else {
      form.submit();
    }
  }

  function openModal(triggerEl = null) {
    if (dialog.open || typeof dialog.showModal !== 'function') return;
    lastFocused = triggerEl || (document.activeElement !== document.body ? document.activeElement : null);
    closeOverlays?.();
    dialog.returnValue = '';
    document.documentElement.classList.add('has-modal-open');
    dialog.showModal();
    const target = (currentBranch && dialog.querySelector(`[data-branch-select="${currentBranch}"]`))
      || dialog.querySelector('#branch-dialog-title');
    target?.focus({ preventScroll: true });
  }

  dialog.addEventListener('click', event => {
    const selectButton = event.target.closest('[data-branch-select]');
    if (selectButton) {
      applyBranch(selectButton.dataset.branchSelect, { notify: true, closeModal: true });
    }
  });

  // Selection is mandatory: Escape and platform close requests must keep the dialog open.
  dialog.addEventListener('cancel', event => event.preventDefault());

  dialog.addEventListener('close', () => {
    if (!currentBranch) {
      openModal();
      return;
    }
    if (!document.querySelector('dialog[open]')) {
      document.documentElement.classList.remove('has-modal-open');
    }
    const dropdownToggle = lastFocused?.closest('.nav-dropdown')?.querySelector('[data-nav-toggle]');
    const mobileSummary = lastFocused?.closest('.navigation')?.querySelector('summary');
    const restoreTarget = (lastFocused && lastFocused.isConnected && lastFocused.offsetParent !== null && lastFocused)
      || (dropdownToggle && dropdownToggle.isConnected && dropdownToggle.offsetParent !== null && dropdownToggle)
      || (mobileSummary && mobileSummary.isConnected && mobileSummary.offsetParent !== null && mobileSummary)
      || null;
    lastFocused = null;
    if (restoreTarget && typeof restoreTarget.focus === 'function') {
      restoreTarget.focus({ preventScroll: true });
    }
  });

  document.addEventListener('click', event => {
    const navLink = event.target.closest('[data-branch-link]');
    if (navLink) {
      if (serverBranch) event.preventDefault();
      applyBranch(navLink.dataset.branchLink, { notify: false, closeModal: false });
      return;
    }
    const cardButton = event.target.closest('[data-branch-card-select]');
    if (cardButton) {
      applyBranch(cardButton.dataset.branchCardSelect, { notify: true, closeModal: false });
      return;
    }
    const openTrigger = event.target.closest('[data-branch-open]');
    if (openTrigger) {
      openModal(openTrigger);
    }
  });

  function requireBranch() {
    if (!currentBranch && !dialog.open) {
      requestAnimationFrame(() => {
        if (!currentBranch && !dialog.open) openModal();
      });
    }
  }

  window.addEventListener('storage', event => {
    if (event.key !== null && event.key !== BRANCH_STORAGE_KEY) return;
    const previousBranch = currentBranch;
    currentBranch = readPreferredBranch();
    if (currentBranch && serverBranch && currentBranch !== serverBranch) {
      location.reload();
      return;
    }
    syncBranchUi(currentBranch, { animate: true, previousBranch });
    requireBranch();
  });

  window.addEventListener('pageshow', event => {
    if (!event.persisted) return;
    if (!document.querySelector('dialog[open]')) {
      document.documentElement.classList.remove('has-modal-open');
    }
    currentBranch = readPreferredBranch();
    if (currentBranch && serverBranch && currentBranch !== serverBranch) {
      location.reload();
      return;
    }
    syncBranchUi(currentBranch);
    requireBranch();
  });

  if (currentBranch || document.documentElement.dataset.preferredBranch) {
    syncBranchUi(currentBranch);
  }

  if (shouldShowFirstVisitModal()) requireBranch();
}
