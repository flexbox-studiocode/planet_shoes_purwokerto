/**
 * Reusable storefront success modal with two variants:
 *  - 'cart'     : confirmation after "Tambah Keranjang"
 *  - 'buy-now'  : confirmation after "Beli Sekarang"
 *
 * Single implementation: one timer, one open modal at a time, ESC to close,
 * focus management, scroll lock (shared with the storefront dialog helpers).
 */
const AUTO_CLOSE_MS = 5000;

let activeDialog = null;
let activeTimer = null;

function formatMoney(value) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(value);
}

function syncScrollLock() {
  document.documentElement.classList.toggle('has-modal-open', Boolean(document.querySelector('dialog[open]')));
}

function dialogEl(type) {
  return document.getElementById(type === 'buy-now' ? 'buy-now-dialog' : 'cart-success-dialog');
}

function renderProductInfo(container, info) {
  if (!container) return;
  container.replaceChildren();

  if (!info || !info.name) return;

  const name = document.createElement('strong');
  name.className = 'cart-success-name';
  name.textContent = info.name;
  container.append(name);

  const meta = [info.size ? `Ukuran ${info.size}` : '', info.color || '', info.quantity ? `${info.quantity} item` : '']
    .filter(Boolean)
    .join(' · ');
  if (meta) {
    const metaEl = document.createElement('p');
    metaEl.className = 'cart-success-meta muted';
    metaEl.textContent = meta;
    container.append(metaEl);
  }

  if (typeof info.price === 'number' && Number.isFinite(info.price) && info.price > 0) {
    const priceEl = document.createElement('p');
    priceEl.className = 'cart-success-price';
    priceEl.textContent = formatMoney(info.price * (info.quantity || 1));
    container.append(priceEl);
  }
}

export function closeSuccessModal() {
  if (activeTimer) {
    clearTimeout(activeTimer);
    activeTimer = null;
  }
  if (activeDialog) {
    const dialog = activeDialog;
    activeDialog = null;
    if (dialog.open) dialog.close();
  }
}

export function openSuccessModal(type, info = {}) {
  const dialog = dialogEl(type);
  if (!dialog) return false;

  // Never stack modals: close whatever is open first.
  if (activeDialog && activeDialog !== dialog) closeSuccessModal();
  if (activeTimer) {
    clearTimeout(activeTimer);
    activeTimer = null;
  }

  renderProductInfo(dialog.querySelector('[data-success-product]'), info);

  // Update navigation targets.
  if (type === 'cart') {
    const cartLink = dialog.querySelector('[data-success-cart-link]');
    if (cartLink) cartLink.href = '/keranjang';
    const continueLink = dialog.querySelector('[data-success-continue]');
    if (continueLink) continueLink.href = '/katalog';
  } else {
    const checkoutLink = dialog.querySelector('[data-success-checkout-link]');
    if (checkoutLink) checkoutLink.href = info.checkoutUrl || '/checkout';
  }

  if (!dialog.open) {
    if (typeof dialog.showModal === 'function') {
      dialog.showModal();
    } else {
      dialog.setAttribute('open', '');
    }
  }
  document.documentElement.classList.add('has-modal-open');
  activeDialog = dialog;

  // Reset the auto-close timer so repeated opens never stack timers.
  activeTimer = setTimeout(() => {
    if (activeDialog === dialog) closeSuccessModal();
  }, AUTO_CLOSE_MS);

  return true;
}

// Global listeners (registered once).
for (const type of ['cart', 'buy-now']) {
  const dialog = dialogEl(type);
  if (!dialog) continue;

  dialog.addEventListener('close', () => {
    if (activeDialog === dialog) {
      if (activeTimer) {
        clearTimeout(activeTimer);
        activeTimer = null;
      }
      activeDialog = null;
    }
    syncScrollLock();
  });

  // Click on the backdrop closes the modal.
  dialog.addEventListener('click', event => {
    const rect = dialog.getBoundingClientRect();
    if (event.target === dialog && (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom)) {
      closeSuccessModal();
    }
  });

  // "Batal" on the buy-now modal closes it without navigating.
  const cancel = dialog.querySelector('[data-success-cancel]');
  if (cancel) cancel.addEventListener('click', () => closeSuccessModal());

  // Navigating from the modal closes it immediately.
  dialog.querySelectorAll('a[href]').forEach(link => {
    link.addEventListener('click', () => closeSuccessModal());
  });
}

document.addEventListener('keydown', event => {
  if (event.key === 'Escape' && activeDialog) closeSuccessModal();
});
