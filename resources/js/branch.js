export const BRANCH_STORAGE_KEY = 'planet_shoes_preferred_branch';
export const BRANCH_DISMISS_SESSION_KEY = 'planet_shoes_branch_modal_dismissed';

export const BRANCHES = Object.freeze({
  purwokerto: Object.freeze({
    id: 'purwokerto',
    tag: '01 / BANYUMAS',
    name: 'Planet Shoes Purwokerto',
    area: 'Purwokerto · Jawa Tengah',
    href: '/cabang#purwokerto',
  }),
  purbalingga: Object.freeze({
    id: 'purbalingga',
    tag: '02 / PURBALINGGA',
    name: 'Planet Shoes Purbalingga',
    area: 'Purbalingga · Jawa Tengah',
    href: '/cabang#purbalingga',
  }),
});

export const VALID_BRANCH_IDS = Object.freeze(Object.keys(BRANCHES));

function getDefaultLocalStorage() {
  try {
    return typeof window !== 'undefined' ? window.localStorage : typeof localStorage !== 'undefined' ? localStorage : null;
  } catch {
    return null;
  }
}

function getDefaultSessionStorage() {
  try {
    return typeof window !== 'undefined' ? window.sessionStorage : typeof sessionStorage !== 'undefined' ? sessionStorage : null;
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

export function isModalDismissedInSession(session = getDefaultSessionStorage()) {
  if (!session) return false;
  try {
    return session.getItem(BRANCH_DISMISS_SESSION_KEY) === '1';
  } catch {
    return false;
  }
}

export function markModalDismissedInSession(session = getDefaultSessionStorage()) {
  if (!session) return false;
  try {
    session.setItem(BRANCH_DISMISS_SESSION_KEY, '1');
    return true;
  } catch {
    return false;
  }
}

export function clearModalDismissedInSession(session = getDefaultSessionStorage()) {
  if (!session) return false;
  try {
    session.removeItem(BRANCH_DISMISS_SESSION_KEY);
    return true;
  } catch {
    return false;
  }
}

export function shouldShowFirstVisitModal({ local = getDefaultLocalStorage(), session = getDefaultSessionStorage() } = {}) {
  return !readPreferredBranch(local) && !isModalDismissedInSession(session);
}

export function initBranchSelection({ toast, closeOverlays } = {}) {
  const dialog = document.getElementById('branch-dialog');
  if (!dialog) return;

  let currentBranch = readPreferredBranch();
  let dismissedInMemory = false;
  let lastFocused = null;

  function syncBranchUi(branchId) {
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
      const button = card.querySelector('[data-branch-card-select]');
      if (button) {
        button.setAttribute('aria-pressed', String(active));
        button.textContent = active ? 'Cabang pilihan' : 'Jadikan cabang pilihan';
      }
    }

    document.dispatchEvent(new CustomEvent('storefront:branch-changed', {
      detail: { branch: branchId || null },
    }));
  }

  function applyBranch(branchId, { notify = true, closeModal = false } = {}) {
    const saved = savePreferredBranch(branchId);
    if (!saved.ok) return false;
    currentBranch = saved.branch;
    clearModalDismissedInSession();
    dismissedInMemory = false;
    syncBranchUi(currentBranch);
    if (closeModal && dialog.open) {
      dialog.close('selected');
    }
    if (notify && toast) {
      toast('Cabang pilihan: ' + BRANCHES[currentBranch].name + '.');
    }
    return true;
  }

  function openModal(triggerEl = null) {
    if (dialog.open || typeof dialog.showModal !== 'function') return;
    lastFocused = triggerEl || (document.activeElement !== document.body ? document.activeElement : null);
    closeOverlays?.();
    dialog.returnValue = '';
    document.documentElement.classList.add('has-modal-open');
    dialog.showModal();
    const target = (currentBranch && dialog.querySelector(`[data-branch-select="${currentBranch}"]`))
      || dialog.querySelector('[data-branch-select]');
    target?.focus({ preventScroll: true });
  }

  dialog.addEventListener('click', event => {
    const selectButton = event.target.closest('[data-branch-select]');
    if (selectButton) {
      applyBranch(selectButton.dataset.branchSelect, { notify: true, closeModal: true });
      return;
    }
    if (event.target.closest('[data-branch-dismiss]')) {
      dialog.close('dismissed');
      return;
    }
    if (event.target.closest('[data-branch-info-link]') && !currentBranch) {
      dismissedInMemory = true;
      markModalDismissedInSession();
    }
  });

  dialog.addEventListener('close', () => {
    if (!document.querySelector('dialog[open]')) {
      document.documentElement.classList.remove('has-modal-open');
    }
    if (dialog.returnValue !== 'selected' && !currentBranch) {
      dismissedInMemory = true;
      markModalDismissedInSession();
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

  window.addEventListener('storage', event => {
    if (event.key !== BRANCH_STORAGE_KEY) return;
    currentBranch = readPreferredBranch();
    syncBranchUi(currentBranch);
  });

  window.addEventListener('pageshow', () => {
    if (!document.querySelector('dialog[open]')) {
      document.documentElement.classList.remove('has-modal-open');
    }
    currentBranch = readPreferredBranch();
    syncBranchUi(currentBranch);
  });

  if (currentBranch || document.documentElement.dataset.preferredBranch) {
    syncBranchUi(currentBranch);
  }

  if (!dismissedInMemory && shouldShowFirstVisitModal()) {
    requestAnimationFrame(() => {
      if (!dialog.open && !dismissedInMemory && shouldShowFirstVisitModal()) {
        openModal(null);
      }
    });
  }
}
