import { showBranchNotice } from './branch-notice.js';

export const BRANCH_STORAGE_KEY = 'planet_shoes_preferred_branch';
export const BRANCH_SWITCH_NOTICE_KEY = 'planet_shoes_branch_switched_notice';
const BRANCH_SWITCH_SYNC_KEY = 'planet_shoes_branch_switch_sync';
export const DEFAULT_BRANCH_ID = 'purwokerto';
export const BRANCH_REQUEST_TIMEOUT_MS = 15000;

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

export function initBranchSelection({ closeOverlays } = {}) {
  const dialog = document.getElementById('branch-dialog');
  if (!dialog) return;

  const serverBranch = document.documentElement.dataset.serverBranch;
  const branchParams = new URLSearchParams(location.search);
  const hasBranchQuery = branchParams.has('cabang') || branchParams.has('branch');
  const preferred = readPreferredBranch();
  // Rendering a branch must not broadcast a new preference to other tabs.
  let currentBranch = preferred && isValidBranchId(serverBranch) ? serverBranch : preferred;
  let lastFocused = null;
  let switching = false;

  function followBranchSwitch(branchId) {
    const destination = new URL(location.href);
    destination.searchParams.set('cabang', branchId);
    location.replace(destination.href);
  }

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

  function ensureTransitionOverlay() {
    let overlay = document.getElementById('branch-transition-overlay');
    if (overlay) return overlay;
    overlay = document.createElement('dialog');
    overlay.id = 'branch-transition-overlay';
    overlay.className = 'branch-transition-overlay';
    overlay.setAttribute('aria-labelledby', 'branch-transition-heading');
    overlay.setAttribute('aria-describedby', 'branch-transition-subtitle');
    overlay.tabIndex = -1;
    overlay.innerHTML = `
      <div class="branch-journey">
        <div class="branch-journey-head">
          <img class="branch-transition-logo" src="/assets/551d40425f15fd56.webp" alt="Planet Shoes" width="136" height="102" decoding="async">
          <span>Berpindah cabang</span>
        </div>
        <div class="branch-track" aria-hidden="true">
          <svg viewBox="0 0 1000 300" fill="none">
            <defs>
              <path id="branch-lane" d="M0 208H324C478 208 471 92 629 92H1000"/>
              <path id="branch-route" d="M90 208H324C478 208 471 92 629 92H910" pathLength="1"/>
            </defs>
            <g stroke="#484847" stroke-width="2">
              <use href="#branch-lane" y="-54"/><use href="#branch-lane" y="-27"/>
              <use href="#branch-lane"/><use href="#branch-lane" y="27"/><use href="#branch-lane" y="54"/>
            </g>
            <g stroke="currentColor" stroke-width="6">
              <use href="#branch-route" opacity=".32"/>
              <use href="#branch-route" class="branch-trail"/>
              <circle cx="90" cy="208" r="9" fill="#101010"/>
              <circle cx="910" cy="92" r="9" fill="#101010"/>
              <path d="M942 38v108M951 51.5v94.5" stroke-width="9" stroke-dasharray="13.5"/>
            </g>
            <g class="branch-marker">
              <circle r="21" fill="currentColor" stroke="#101010" stroke-width="5"/>
              <path d="M-3 -7L4 0 -3 7" stroke="#101010" stroke-width="4"/>
            </g>
          </svg>
          <span class="branch-west">${BRANCHES.purwokerto.city}</span>
          <span class="branch-east">${BRANCHES.purbalingga.city}</span>
        </div>
        <div class="branch-destination">
          <span>Menuju</span>
          <h2 id="branch-transition-heading" data-branch-transition-target></h2>
        </div>
        <div class="branch-journey-foot">
          <p id="branch-transition-subtitle" role="status" data-branch-transition-sub></p>
          <button type="button" class="branch-transition-skip" data-branch-transition-skip>Lewati</button>
        </div>
      </div>

    `;
    document.body.appendChild(overlay);
    return overlay;
  }

  function applyBranch(branchId, { notify = true, closeModal = false, trigger } = {}) {
    if (!isValidBranchId(branchId) || switching) return;
    const form = document.getElementById('branch-switch-form');
    const serverSwitch = Boolean(form && serverBranch && branchId !== currentBranch);
    switching = serverSwitch;
    const previousBranch = currentBranch;
    const restoreFocus = lastFocused || trigger?.closest('.nav-dropdown')?.querySelector('[data-nav-toggle]')
      || trigger;
    if (closeModal && dialog.open) {
      dialog.close('selected');
    }

    if (serverSwitch) {
      closeOverlays?.();
      document.getElementById('mobile-nav-dialog')?.close();
      runServerBranchTransition(branchId, form, restoreFocus);
      return;
    }
    if (form && serverBranch) return;

    // Static preview mode (no Laravel backend)
    const saved = savePreferredBranch(branchId);
    if (!saved.ok) return;
    currentBranch = saved.branch;
    syncBranchUi(currentBranch, { animate: true, previousBranch });
    if (notify) showBranchNotice('Cabang pilihan: ' + BRANCHES[currentBranch].name + '.');
  }

  async function runServerBranchTransition(branchId, form, restoreFocus) {
    const targetBranch = getBranch(branchId);
    const overlay = ensureTransitionOverlay();
    const subtitle = overlay.querySelector('[data-branch-transition-sub]');
    const skip = overlay.querySelector('[data-branch-transition-skip]');
    const controller = new AbortController();
    let timedOut = false;
    const motion = matchMedia('(prefers-reduced-motion: reduce)');

    function skipAnimation() {
      overlay.dataset.motion = 'off';
      if (document.activeElement === skip) overlay.focus({ preventScroll: true });
      skip.hidden = true;
    }

    const heading = overlay.querySelector('[data-branch-transition-target]');
    const reverse = branchId === 'purwokerto';
    overlay.dataset.destination = branchId;
    heading.setAttribute('aria-label', 'Menuju ' + targetBranch.name);
    heading.replaceChildren(...Array.from(targetBranch.city, (letter, index) => {
      const span = document.createElement('span');
      span.textContent = letter;
      span.style.setProperty('--order', reverse ? targetBranch.city.length - index - 1 : index);
      return span;
    }));
    subtitle.textContent = 'Menyiapkan katalog dan keranjang…';
    delete overlay.dataset.motion;
    skip.hidden = false;
    if (motion.matches) skipAnimation();
    const events = new AbortController();
    const { signal } = events;
    skip.addEventListener('click', skipAnimation, { signal });
    motion.addEventListener('change', skipAnimation, { signal, once: true });
    overlay.addEventListener('cancel', event => {
      event.preventDefault();
      skipAnimation();
    }, { signal });
    window.addEventListener('pagehide', () => {
      controller.abort();
    }, { signal, once: true });
    overlay.showModal();
    (skip.hidden ? overlay : skip).focus({ preventScroll: true });

    const deadline = setTimeout(() => {
      timedOut = true;
      controller.abort();
    }, BRANCH_REQUEST_TIMEOUT_MS);
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content
      || form.querySelector('input[name="_token"]')?.value || '';

    function navigate(destination, message) {
      destination.hash = location.hash;
      const saved = savePreferredBranch(branchId);
      if (saved.persisted) {
        try {
          // An explicit switch can target the value already saved in the browser.
          localStorage.setItem(BRANCH_SWITCH_SYNC_KEY, String(Date.now()));
        } catch { /* Storage is optional. */ }
      }
      try {
        sessionStorage.setItem(BRANCH_SWITCH_NOTICE_KEY, JSON.stringify({
          slug: branchId,
          message: message || `Berhasil berpindah ke ${targetBranch.name}.`,
        }));
      } catch { /* Storage is optional. */ }
      document.dispatchEvent(new CustomEvent('storefront:branch-navigation', { detail: { destination: destination.href } }));
      subtitle.textContent = 'Membuka cabang tujuan…';
      if (!skip.hidden) overlay.dataset.motion = 'arrived';
      location.assign(destination);
    }

    async function recoverBranch() {
      subtitle.textContent = 'Memeriksa cabang aktif…';
      const response = await fetch(form.dataset.statusUrl, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        signal: AbortSignal.timeout(4000),
      });
      if (!response.ok || (await response.json()).branch !== branchId) return false;
      const destination = new URL(location.href);
      destination.searchParams.set('cabang', branchId);
      navigate(destination);
      return true;
    }

    try {
      const response = await fetch(form.action, {
        method: 'POST',
        credentials: 'same-origin',
        signal: controller.signal,
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrfToken,
        },
        body: JSON.stringify({
          branch: branchId,
          redirect_to: location.pathname + location.search,
        }),
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.message || 'Gagal berpindah cabang.');

      const destination = new URL(result.redirect_url || location.href, location.origin);
      if (result.branch?.slug !== branchId || destination.origin !== location.origin
        || destination.searchParams.get('cabang') !== branchId) {
        throw new Error('Cabang tujuan belum terkonfirmasi. Silakan coba lagi.');
      }
      navigate(destination, result.message);
    } catch (error) {
      if (controller.signal.aborted && !timedOut) return;
      if (timedOut || error instanceof TypeError || error instanceof SyntaxError) {
        if (await recoverBranch().catch(() => false)) return;
      }
      overlay.close();
      switching = false;
      document.documentElement.classList.toggle('has-modal-open', Boolean(document.querySelector('dialog[open]')));
      const message = timedOut
        ? 'Perpindahan cabang belum terkonfirmasi. Silakan coba lagi.'
        : (error instanceof SyntaxError || error instanceof TypeError)
          ? 'Koneksi bermasalah. Gagal mengonfirmasi perpindahan cabang.'
          : error.message;
      if (currentBranch) {
        showBranchNotice(message);
        if (restoreFocus?.getClientRects().length) restoreFocus.focus({ preventScroll: true });
      } else {
        openModal(restoreFocus);
        const feedback = dialog.querySelector('[data-branch-feedback]');
        if (feedback) {
          feedback.textContent = message;
          feedback.hidden = false;
        }
      }
    } finally {
      clearTimeout(deadline);
      events.abort();
    }
  }

  function openModal(triggerEl = null) {
    if (switching || dialog.open || typeof dialog.showModal !== 'function') return;
    lastFocused = triggerEl || (document.activeElement !== document.body ? document.activeElement : null);
    closeOverlays?.();
    dialog.returnValue = '';
    const feedback = dialog.querySelector('[data-branch-feedback]');
    if (feedback) feedback.hidden = true;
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
    if (switching) return;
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
      applyBranch(navLink.dataset.branchLink, { notify: false, trigger: navLink });
      return;
    }
    const cardButton = event.target.closest('[data-branch-card-select]');
    if (cardButton) {
      applyBranch(cardButton.dataset.branchCardSelect, { notify: true, trigger: cardButton });
      return;
    }
    const openTrigger = event.target.closest('[data-branch-open]');
    if (openTrigger) {
      openModal(openTrigger);
    }
  });

  function requireBranch() {
    if (!switching && !currentBranch && !dialog.open) {
      requestAnimationFrame(() => {
        if (!switching && !currentBranch && !dialog.open) openModal();
      });
    }
  }

  window.addEventListener('storage', event => {
    const preferenceKey = serverBranch ? BRANCH_SWITCH_SYNC_KEY : BRANCH_STORAGE_KEY;
    if (switching || (event.key !== null && event.key !== preferenceKey)) return;
    if (serverBranch && event.key === preferenceKey && event.newValue === null) return;
    const previousBranch = currentBranch;
    currentBranch = readPreferredBranch();
    if (currentBranch && serverBranch && currentBranch !== serverBranch) {
      followBranchSwitch(currentBranch);
      return;
    }
    syncBranchUi(currentBranch, { animate: true, previousBranch });
    requireBranch();
  });

  window.addEventListener('pageshow', event => {
    if (!event.persisted) return;
    const wasSwitching = switching;
    switching = false;
    document.getElementById('branch-transition-overlay')?.close();
    if (!document.querySelector('dialog[open]')) {
      document.documentElement.classList.remove('has-modal-open');
    }
    const stored = readPreferredBranch();
    if (serverBranch && stored && stored !== serverBranch && (wasSwitching || !hasBranchQuery)) {
      followBranchSwitch(stored);
      return;
    }
    if (serverBranch && wasSwitching) {
      location.reload();
      return;
    }
    currentBranch = stored && isValidBranchId(serverBranch) ? serverBranch : stored;
    syncBranchUi(currentBranch);
    requireBranch();
  });

  if (currentBranch || document.documentElement.dataset.preferredBranch) {
    syncBranchUi(currentBranch);
  }

  // Show one-shot confirmation toast after completing a server-validated branch transition.
  try {
    const rawNotice = sessionStorage.getItem(BRANCH_SWITCH_NOTICE_KEY);
    if (rawNotice) {
      sessionStorage.removeItem(BRANCH_SWITCH_NOTICE_KEY);
      const parsed = JSON.parse(rawNotice);
      if (parsed?.message && parsed.slug === currentBranch) {
        showBranchNotice(`${parsed.message} Keranjang tiap cabang tetap tersimpan.`);
      }
    }
  } catch { /* ignore storage errors */ }

  if (shouldShowFirstVisitModal()) requireBranch();
}
