// Admin bulk-selection + reusable confirm modal.
// Replaces native window.confirm() with one accessible <dialog> based modal.

import { initRupiah, setRupiahMode } from './rupiah-input.js';
import { initAdminDatePickers } from './admin-date-picker.js';
import { initProductEditor } from './admin-products.js';
import { initNotifications } from './admin-notifications.js';
import { initBrandLogoUpload } from './brand-logo-upload.js';
import { initAdminNavigation } from './admin-navigation.js';
import '../css/admin-refresh.css';

let activeModal = null;
let activeResolve = null;
let activeReject = null;
let activeOnConfirm = null;

function buildModal() {
  const modal = document.createElement('dialog');
  modal.id = 'admin-confirm-modal';
  modal.className = 'admin-modal';
  modal.setAttribute('aria-modal', 'true');
  modal.setAttribute('role', 'dialog');
  modal.setAttribute('aria-labelledby', 'admin-confirm-title');
  modal.setAttribute('aria-describedby', 'admin-confirm-message');

  modal.innerHTML = `
    <div class="admin-modal-content">
      <div class="admin-modal-header">
        <h3 class="admin-modal-title" id="admin-confirm-title"></h3>
      </div>
      <div class="admin-modal-body">
        <p class="admin-modal-message" id="admin-confirm-message"></p>
      </div>
      <div class="admin-modal-footer">
        <button type="button" class="admin-modal-cancel button" data-action="cancel">Batal</button>
        <button type="button" class="admin-modal-confirm button" data-action="confirm">Ya, Arsipkan</button>
      </div>
    </div>`;

  const cancelBtn = modal.querySelector('[data-action="cancel"]');
  const confirmBtn = modal.querySelector('[data-action="confirm"]');

  cancelBtn.addEventListener('click', () => closeModal(false));
  confirmBtn.addEventListener('click', () => closeModal(true));

  // Close when clicking the backdrop area (outside the content card).
  modal.addEventListener('click', (event) => {
    if (event.target === modal) closeModal(false);
  });

  // Native Escape triggers cancel event on the dialog.
  modal.addEventListener('cancel', (event) => {
    event.preventDefault();
    closeModal(false);
  });

  modal.addEventListener('close', () => {
    const confirmed = Boolean(modal._confirmed);
    const resolve = activeResolve;
    const reject = activeReject;
    activeResolve = null;
    activeReject = null;
    activeModal = null;
    if (confirmed) resolve?.();
    else reject?.(new Error('cancelled'));
  });

  document.body.append(modal);
  return modal;
}

function closeModal(confirmed) {
  if (!activeModal) return;
  activeModal._confirmed = confirmed;
  activeModal.close();
}

/**
 * Open the reusable confirmation modal.
 * @param {{title?: string, message?: string, confirmLabel?: string, cancelLabel?: string, tone?: string}} options
 * @returns {Promise<void>} resolves when confirmed, rejects when cancelled/dismissed
 */
export function openAdminConfirm({
  title = 'Konfirmasi',
  message = '',
  confirmLabel = 'Ya, Arsipkan',
  cancelLabel = 'Batal',
  triggerEl = null,
} = {}) {
  if (activeModal) return Promise.reject(new Error('modal already open'));

  const modal = document.getElementById('admin-confirm-modal') || buildModal();
  modal.querySelector('#admin-confirm-title').textContent = title;
  modal.querySelector('#admin-confirm-message').textContent = message;
  const confirmBtn = modal.querySelector('[data-action="confirm"]');
  const cancelBtn = modal.querySelector('[data-action="cancel"]');
  confirmBtn.textContent = confirmLabel;
  cancelBtn.textContent = cancelLabel;
  modal._confirmed = false;

  activeModal = modal;
  return new Promise((resolve, reject) => {
    activeResolve = resolve;
    activeReject = reject;

    const previousFocus = (triggerEl && triggerEl.isConnected) ? triggerEl : document.activeElement;
    modal.showModal();
    // Focus the safe (cancel) action first so Enter doesn't confirm by accident.
    cancelBtn.focus();

    modal.addEventListener('close', () => {
      if (previousFocus && previousFocus.isConnected && typeof previousFocus.focus === 'function') {
        previousFocus.focus({ preventScroll: true });
      }
    }, { once: true });
  });
}

/**
 * Initialise bulk selection for one or more scopes.
 * Each scope needs:
 *   data-bulk-scope, data-bulk-endpoint, data-bulk-resource,
 *   checkboxes [data-bulk-item], optional [data-bulk-all],
 *   [data-bulk-count] text, [data-bulk-action] button, form.bulk-form
 */
export function initAdminBulk(root) {
  if (!root || root.dataset.bulkReady === '1') return null;
  root.dataset.bulkReady = '1';

  const container = root;
  const form = container.querySelector('form.bulk-form');
  const allCheckbox = container.querySelector('[data-bulk-all]');
  const bulkBar = container.querySelector('[data-bulk-bar]');
  const countEl = container.querySelector('[data-bulk-count]');
  const actionBtn = container.querySelector('[data-bulk-action]');
  const rowCheckboxes = () => Array.from(container.querySelectorAll('[data-bulk-item]'));
  const resource = container.dataset.bulkResource || 'item';
  const endpoint = container.dataset.bulkEndpoint || form?.action || '';

  function syncUI() {
    const boxes = rowCheckboxes();
    const checked = boxes.filter(cb => cb.checked).length;
    if (bulkBar) {
      bulkBar.hidden = checked === 0 && !bulkBar.querySelector('.admin-flash');
    }
    if (countEl) {
      countEl.textContent = `${checked} ${resource} dipilih`;
      countEl.hidden = checked === 0;
    }
    if (allCheckbox) {
      allCheckbox.checked = boxes.length > 0 && checked === boxes.length;
      allCheckbox.indeterminate = checked > 0 && checked < boxes.length;
    }
    if (actionBtn) {
      const active = checked > 0;
      actionBtn.disabled = !active;
      actionBtn.hidden = !active;
    }
  }

  function reset() {
    rowCheckboxes().forEach(cb => { cb.checked = false; });
    if (allCheckbox) { allCheckbox.checked = false; allCheckbox.indeterminate = false; }
    syncUI();
  }

  if (allCheckbox) {
    allCheckbox.addEventListener('change', () => {
      const state = allCheckbox.checked;
      rowCheckboxes().forEach(cb => { cb.checked = state; });
      syncUI();
    });
  }
  container.addEventListener('change', (event) => {
    if (event.target.matches('[data-bulk-item]')) syncUI();
  });

  if (actionBtn) {
    actionBtn.addEventListener('click', async () => {
      const ids = rowCheckboxes().filter(cb => cb.checked).map(cb => cb.value);
      if (ids.length === 0 || actionBtn.disabled) return;

      const title = ids.length === 1
        ? `Arsipkan ${resource} ini?`
        : `Arsipkan ${ids.length} ${resource} terpilih?`;
      const message = ids.length === 1
        ? `${resource} tidak akan tampil lagi di katalog, tetapi histori transaksi tetap disimpan.`
        : `${resource} akan dinonaktifkan dan tidak lagi ditampilkan kepada pelanggan.`;

      const confirmLabel = actionBtn.dataset.bulkLabel || 'Ya, Arsipkan';

      try {
        await openAdminConfirm({ title, message, confirmLabel, cancelLabel: 'Batal', triggerEl: actionBtn });
      } catch {
        return; // cancelled
      }

      if (actionBtn.disabled) return;
      actionBtn.disabled = true; // prevent double submit

      if (form) {
        form.action = form.action || endpoint;
        form.querySelectorAll('input[name="ids[]"]').forEach(inp => inp.remove());
        ids.forEach(id => {
          const input = document.createElement('input');
          input.type = 'hidden';
          input.name = 'ids[]';
          input.value = id;
          form.append(input);
        });
        form.requestSubmit ? form.requestSubmit() : form.submit();
      }
    });
  }

  syncUI();
  return { reset, syncUI };
}

function bindInlineDeleteForms(root) {
  root.querySelectorAll('form[data-confirm]').forEach(form => {
    if (form.dataset.confirmBound) return;
    form.dataset.confirmBound = '1';
    form.addEventListener('submit', async (event) => {
      if (form.dataset.confirmed === '1') return;
      event.preventDefault();
      const title = form.dataset.confirm || 'Konfirmasi';
      const message = form.dataset.confirmMessage || '';
      const confirmLabel = form.dataset.confirmLabel || 'Ya, Arsipkan';
      try {
        await openAdminConfirm({
          title,
          message,
          confirmLabel,
          triggerEl: event.submitter || form.querySelector('button[type="submit"]'),
        });
      } catch {
        return;
      }
      form.dataset.confirmed = '1';
      form.querySelectorAll('button[type="submit"]').forEach(btn => { btn.disabled = true; });
      form.submit();
    });
  });
}

function bindAiSettingsControls(root = document) {
  root.querySelectorAll('[data-ai-toggle-config]').forEach(btn => {
    btn.addEventListener('click', () => {
      const provider = btn.dataset.aiToggleConfig;
      const panel = document.getElementById(`ai-config-${provider}`);
      if (!panel) return;
      panel.open = true;
      panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      const keyInput = panel.querySelector('input[name="api_key"]');
      if (keyInput) setTimeout(() => keyInput.focus({ preventScroll: true }), 120);
    });
  });

  root.querySelectorAll('form[data-admin-confirm]').forEach(form => {
    form.addEventListener('submit', async (event) => {
      if (form.dataset.confirmed === '1') return;
      event.preventDefault();
      try {
        await openAdminConfirm({
          title: form.dataset.confirmTitle || 'Konfirmasi',
          message: form.dataset.confirmMessage || 'Yakin ingin melanjutkan tindakan ini?',
          confirmLabel: form.dataset.confirmLabel || 'Ya, Lanjutkan',
          triggerEl: event.submitter || form.querySelector('button[type="submit"]'),
        });
      } catch {
        return;
      }
      form.dataset.confirmed = '1';
      form.querySelectorAll('button[type="submit"]').forEach(btn => { btn.disabled = true; });
      form.submit();
    });
  });
}

function initDateInputs(root = document) {
  const isWebKit = /AppleWebKit/i.test(navigator.userAgent) && !/Chrome|Chromium|Edg|OPR|Firefox/i.test(navigator.userAgent);
  if (isWebKit) document.documentElement.classList.add('is-webkit');
  root.querySelectorAll('.admin-date-wrap input[type="date"]').forEach(input => {
    const wrap = input.closest('.admin-date-wrap');
    if (!wrap) return;
    const sync = () => { wrap.dataset.empty = input.value ? 'false' : 'true'; };
    sync();
    input.addEventListener('input', sync);
    input.addEventListener('change', sync);
  });
}

function initHeaderMenu(account) {
  document.addEventListener('click', event => {
    if (!account.contains(event.target)) account.open = false;
  });
  account.addEventListener('focusout', event => {
    if (event.relatedTarget && !account.contains(event.relatedTarget)) account.open = false;
  });
  account.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || !account.open) return;
    account.open = false;
    account.querySelector('summary').focus();
  });
}

function initAll() {
  initAdminNavigation();
  document.querySelectorAll('.admin-topbar-actions details').forEach(initHeaderMenu);
  initNotifications();
  document.querySelectorAll('[data-bulk-scope]').forEach(initAdminBulk);
  bindInlineDeleteForms(document);
  bindAiSettingsControls(document);
  initRupiah(document);
  initProductEditor(document);
  initVoucherTypeToggle(document);
  initDateInputs(document);
  initAdminDatePickers(document);
  initBrandLogoUpload(document);
  initInstantMaps(document);
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initAll);
} else {
  initAll();
}

window.openAdminConfirm = openAdminConfirm;
export function adminToast(message) {
  const el = document.getElementById('toast');
  if (!el) return;
  el.textContent = message;
  el.hidden = false;
  clearTimeout(el.timer);
  el.timer = setTimeout(() => { el.hidden = true; }, 3000);
}

// Voucher discount input: a percent voucher shows a "%" suffix, a fixed
// voucher shows an "Rp" prefix. Toggling the type selector swaps the affordance
// instantly so the admin never sees the wrong unit.
export function initVoucherTypeToggle(root = document) {
  const typeSelect = root.querySelector('select[data-voucher-type]');
  const valueWrap = root.querySelector('[data-voucher-value-wrap]');
  if (!typeSelect || !valueWrap) return;

  const prefix = valueWrap.querySelector('[data-voucher-prefix]');
  const suffix = valueWrap.querySelector('[data-voucher-suffix]');
  const valueInput = valueWrap.querySelector('input[data-rupiah]') || valueWrap.querySelector('input:not([type="hidden"])');
  const hint = root.querySelector('[data-voucher-hint]');

  const apply = () => {
    const isPercent = typeSelect.value === 'percent';
    if (prefix) prefix.hidden = isPercent;
    if (suffix) suffix.hidden = !isPercent;
    if (valueInput) {
      valueInput.setAttribute('max', isPercent ? '100' : '999999999');
      valueInput.setAttribute('step', isPercent ? '0.01' : '1');
      valueInput.placeholder = isPercent ? '15' : '25.000';
      setRupiahMode(valueInput, isPercent ? 'percent' : 'rupiah');
    }
    if (hint) {
      hint.textContent = isPercent
        ? 'Diskon persen: isi angka 0–100, contoh 15 untuk 15%.'
        : 'Diskon nominal: isi angka rupiah, contoh 25000 untuk Rp25.000.';
    }
  };

  typeSelect.addEventListener('change', apply);
  apply();
}

async function initInstantMaps(root = document) {
  const boxes = [...root.querySelectorAll('[data-instant-origin-map]')];
  if (!boxes.length) return;

  try {
    const [{ default: L }] = await Promise.all([
      import('leaflet'),
      import('leaflet/dist/leaflet.css'),
    ]);

    for (const box of boxes) {
      const lat = Number(box.dataset.lat);
      const lng = Number(box.dataset.lng);
      if (!Number.isFinite(lat) || !Number.isFinite(lng)) continue;

      const map = L.map(box, { scrollWheelZoom: false }).setView([lat, lng], box.dataset.radiusKm ? 11 : 15);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors',
        maxZoom: 19,
      }).addTo(map);

      const marker = L.circleMarker([lat, lng], {
        radius: 8,
        color: '#141414',
        weight: 2.5,
        fillColor: '#ffea00',
        fillOpacity: 1,
      }).addTo(map);
      if (box.dataset.label) marker.bindPopup(box.dataset.label);

      let circle = null;
      const drawCircle = km => {
        if (circle) circle.remove();
        const r = Math.max(1, Math.min(50, Number(km) || 15));
        circle = L.circle([lat, lng], {
          radius: r * 1000,
          color: '#141414',
          weight: 1.5,
          fillColor: '#ffea00',
          fillOpacity: 0.14,
        }).addTo(map);
      };

      if (box.dataset.radiusKm) {
        drawCircle(box.dataset.radiusKm);
        const radiusInput = document.querySelector('[data-instant-input="radius"]');
        radiusInput?.addEventListener('input', () => drawCircle(radiusInput.value));
      }
    }
  } catch {
    // Keep coordinates and Google Maps link usable if map tiles/library fail to load.
  }
}
