export const BRANCH_STORAGE_KEY = 'planet_shoes_preferred_branch';
export const BRANCH_SWITCH_NOTICE_KEY = 'planet_shoes_branch_switched_notice';
export const DEFAULT_BRANCH_ID = 'purwokerto';
export const BRANCH_TRANSITION_MAX_MS = 7000;
export const BRANCH_TRANSITION_DEFAULT_MS = 4800;

export const BRANCH_SPORT_SCENES = Object.freeze([
  Object.freeze({
    id: 'jogging',
    label: 'Jogging',
    svg: '<svg viewBox="0 0 120 96" width="120" height="96" fill="none" aria-hidden="true"><circle cx="72" cy="20" r="9" fill="#ffea00"/><path d="M52 38l16-6 12 12 14-4M64 36l-8 22 18 14-6 16M56 58l-18 12-12-4" stroke="#ffffff" stroke-width="5.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M14 82h92" stroke="#ffea00" stroke-width="3" stroke-linecap="round" stroke-dasharray="10 8"/></svg>',
  }),
  Object.freeze({
    id: 'sepak-bola',
    label: 'Sepak Bola',
    svg: '<svg viewBox="0 0 120 96" width="120" height="96" fill="none" aria-hidden="true"><circle cx="62" cy="48" r="24" fill="#ffffff" stroke="#ffea00" stroke-width="4"/><polygon points="62,36 72,43 68,55 56,55 52,43" fill="#111111"/><path d="M16 64c12-14 20-20 30-22M16 48c10-6 18-8 26-8" stroke="#ffea00" stroke-width="3.5" stroke-linecap="round"/></svg>',
  }),
  Object.freeze({
    id: 'basket',
    label: 'Basket',
    svg: '<svg viewBox="0 0 120 96" width="120" height="96" fill="none" aria-hidden="true"><circle cx="60" cy="44" r="23" fill="#ffea00" stroke="#ffffff" stroke-width="3.5"/><path d="M37 44h46M60 21v46M44 27c10 10 10 24 0 34M76 27c-10 10-10 24 0 34" stroke="#111111" stroke-width="2.6" stroke-linecap="round"/><ellipse cx="60" cy="80" rx="22" ry="5" fill="#ffffff" opacity="0.28"/></svg>',
  }),
  Object.freeze({
    id: 'badminton',
    label: 'Badminton',
    svg: '<svg viewBox="0 0 120 96" width="120" height="96" fill="none" aria-hidden="true"><path d="M38 22l34 26-14 14-34-26Z" fill="#ffffff" stroke="#ffea00" stroke-width="3" stroke-linejoin="round"/><path d="M30 28l34 26M42 20l26 36" stroke="#111111" stroke-width="2"/><circle cx="72" cy="62" r="9" fill="#ffea00"/><path d="M22 76c22-4 44-4 76 0" stroke="#ffffff" stroke-width="3" stroke-linecap="round" stroke-dasharray="8 8"/></svg>',
  }),
]);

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

  function ensureTransitionOverlay() {
    let overlay = document.getElementById('branch-transition-overlay');
    if (overlay) return overlay;
    overlay = document.createElement('div');
    overlay.id = 'branch-transition-overlay';
    overlay.className = 'branch-transition-overlay';
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.setAttribute('aria-labelledby', 'branch-transition-heading');
    overlay.hidden = true;
    overlay.innerHTML = `
      <div class="branch-transition-card">
        <img class="branch-transition-logo" src="/assets/551d40425f15fd56.webp" alt="Planet Shoes" width="136" height="102" decoding="async">
        <div class="branch-transition-stage" data-branch-sport-stage aria-live="off">
          ${BRANCH_SPORT_SCENES.map((scene, idx) => `
            <div class="branch-sport-slide${idx === 0 ? ' is-active' : ''}" data-sport-slide="${idx}">
              ${scene.svg}
              <span class="branch-sport-pill">${scene.label}</span>
            </div>
          `).join('')}
        </div>
        <p class="branch-transition-eyebrow">Berpindah cabang</p>
        <h2 id="branch-transition-heading" class="branch-transition-target" data-branch-transition-target>Planet Shoes</h2>
        <p class="branch-transition-sub" data-branch-transition-sub>Menyesuaikan katalog, stok, ongkir, dan keranjang cabang tujuan…</p>
        <div class="branch-transition-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-branch-progress>
          <div class="branch-transition-progress-fill" data-branch-progress-fill></div>
        </div>
        <div class="branch-transition-actions">
          <button type="button" class="branch-transition-skip" data-branch-transition-skip>Lewati</button>
        </div>
      </div>
    `;
    document.body.appendChild(overlay);
    return overlay;
  }

  function applyBranch(branchId, { notify = true, closeModal = false } = {}) {
    if (!isValidBranchId(branchId)) return false;
    const previousBranch = currentBranch;
    if (closeModal && dialog.open) {
      dialog.close('selected');
    }

    // When backed by Laravel (serverBranch is present), always validate with
    // backend first via POST /pilih-cabang while displaying the <=7s sport
    // transition overlay with an always-available "Lewati" skip button.
    const form = document.getElementById('branch-switch-form');
    if (form && serverBranch) {
      runServerBranchTransition(branchId, form, { previousBranch });
      return true;
    }

    // Static preview mode (no Laravel backend)
    const saved = savePreferredBranch(branchId);
    if (!saved.ok) return false;
    currentBranch = saved.branch;
    syncBranchUi(currentBranch, { animate: true, previousBranch });
    if (notify && toast) {
      toast('Cabang pilihan: ' + BRANCHES[currentBranch].name + '.');
    }
    return true;
  }

  function runServerBranchTransition(branchId, form, { previousBranch = null } = {}) {
    const targetBranch = getBranch(branchId);
    const overlay = ensureTransitionOverlay();
    const targetEl = overlay.querySelector('[data-branch-transition-target]');
    const subEl = overlay.querySelector('[data-branch-transition-sub]');
    const progressEl = overlay.querySelector('[data-branch-progress]');
    const progressFill = overlay.querySelector('[data-branch-progress-fill]');
    const skipBtn = overlay.querySelector('[data-branch-transition-skip]');
    const slides = [...overlay.querySelectorAll('[data-sport-slide]')];

    if (targetEl) targetEl.textContent = targetBranch.name;
    if (subEl) subEl.textContent = 'Menyesuaikan katalog, stok, ongkir, dan keranjang cabang tujuan…';

    const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    const durationMs = reducedMotion ? 350 : Math.min(BRANCH_TRANSITION_MAX_MS, BRANCH_TRANSITION_DEFAULT_MS);
    const startedAt = performance.now();

    overlay.hidden = false;
    document.documentElement.classList.add('has-modal-open');
    skipBtn?.focus({ preventScroll: true });

    let serverDone = false;
    let serverResult = null;
    let serverError = null;
    let wantsFinish = false;
    let finished = false;
    let rafId = 0;
    let slideTimer = 0;
    let slideIdx = 0;

    function cleanup() {
      if (rafId) cancelAnimationFrame(rafId);
      if (slideTimer) clearInterval(slideTimer);
      overlay.hidden = true;
      document.documentElement.classList.remove('has-modal-open');
      skipBtn?.removeEventListener('click', onSkip);
      window.removeEventListener('keydown', onKeydown);
    }

    function completeNavigation() {
      if (finished) return;
      finished = true;
      cleanup();

      if (serverError) {
        if (toast) toast(serverError);
        return;
      }

      savePreferredBranch(branchId);
      try {
        sessionStorage.setItem(BRANCH_SWITCH_NOTICE_KEY, JSON.stringify({
          slug: branchId,
          name: targetBranch.name,
          message: serverResult?.message || `Berhasil berpindah ke ${targetBranch.name}.`,
        }));
      } catch { /* ignore storage errors */ }

      const destination = serverResult?.redirect_url || (() => {
        const nextUrl = new URL(window.location.href);
        nextUrl.searchParams.set('cabang', branchId);
        return nextUrl.pathname + nextUrl.search;
      })();

      window.location.assign(destination);
    }

    function tryFinish() {
      if (serverDone && wantsFinish) {
        completeNavigation();
      }
    }

    function onSkip() {
      wantsFinish = true;
      if (skipBtn) {
        skipBtn.disabled = true;
        skipBtn.textContent = serverDone ? 'Membuka…' : 'Menyimpan…';
      }
      tryFinish();
    }

    function onKeydown(event) {
      if (event.key === 'Escape') {
        event.preventDefault();
        onSkip();
      }
    }

    skipBtn.disabled = false;
    skipBtn.textContent = 'Lewati';
    skipBtn?.addEventListener('click', onSkip);
    window.addEventListener('keydown', onKeydown);

    if (!reducedMotion && slides.length > 1) {
      slides.forEach((s, i) => s.classList.toggle('is-active', i === 0));
      slideTimer = setInterval(() => {
        slideIdx = (slideIdx + 1) % slides.length;
        slides.forEach((s, i) => s.classList.toggle('is-active', i === slideIdx));
      }, 1150);
    }

    const tick = now => {
      if (finished) return;
      const elapsed = now - startedAt;
      const pct = Math.min(100, Math.round((elapsed / durationMs) * 100));
      if (progressFill) progressFill.style.width = `${pct}%`;
      if (progressEl) progressEl.setAttribute('aria-valuenow', String(pct));
      if (elapsed >= durationMs) {
        wantsFinish = true;
        tryFinish();
        return;
      }
      rafId = requestAnimationFrame(tick);
    };
    rafId = requestAnimationFrame(tick);

    // Hard safety cap so transition can never exceed 7 seconds even if rAF throttles.
    setTimeout(() => {
      wantsFinish = true;
      tryFinish();
    }, BRANCH_TRANSITION_MAX_MS);

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
      || form.querySelector('input[name="_token"]')?.value
      || '';

    fetch(form.action, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrfToken,
      },
      body: JSON.stringify({
        branch: branchId,
        redirect_to: window.location.pathname + window.location.search,
      }),
    })
      .then(async response => {
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
          throw new Error(data?.message || 'Gagal berpindah cabang.');
        }
        serverResult = data;
        currentBranch = branchId;
        syncBranchUi(currentBranch, { animate: true, previousBranch });
      })
      .catch(error => {
        serverError = error?.message || 'Gagal berpindah cabang. Silakan coba lagi.';
        wantsFinish = true;
      })
      .finally(() => {
        serverDone = true;
        tryFinish();
      });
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

  // Show one-shot confirmation toast after completing a server-validated branch transition.
  try {
    const rawNotice = sessionStorage.getItem(BRANCH_SWITCH_NOTICE_KEY);
    if (rawNotice) {
      sessionStorage.removeItem(BRANCH_SWITCH_NOTICE_KEY);
      const parsed = JSON.parse(rawNotice);
      if (parsed?.message && toast) {
        toast(`${parsed.message} Keranjang per cabang tersimpan terpisah.`);
      }
    }
  } catch { /* ignore storage errors */ }

  if (shouldShowFirstVisitModal()) requireBranch();
}
