// Rupiah input mask for admin money fields.
//
// Any <input data-rupiah> is displayed with Indonesian thousands separators
// ("150.000") while a hidden companion input carries the clean numeric value
// that is actually submitted to the backend. No "Rp" symbol and no separators
// ever reach the server, so integer-cents math on the backend stays exact.
//
// The same component supports a "percent" mode for voucher discount values:
// percentages are not grouped ("15" or "10.5"), while fixed rupiah amounts are.

const SEPARATOR = '.';

function formatDigits(digits) {
  const cleaned = String(digits).replace(/[^0-9]/g, '');
  if (cleaned === '') return '';
  return cleaned.replace(/\B(?=(\d{3})+(?!\d))/g, SEPARATOR);
}

function digitsBeforeCaret(value, caret) {
  return String(value).slice(0, Math.max(0, caret)).replace(/[^0-9]/g, '').length;
}

function caretForDigitIndex(formatted, digitIndex) {
  if (digitIndex <= 0) return 0;
  let seen = 0;
  for (let i = 0; i < formatted.length; i += 1) {
    if (/[0-9]/.test(formatted[i])) seen += 1;
    if (seen >= digitIndex) return i + 1;
  }
  return formatted.length;
}

export function normalizePercent(value) {
  if (value === null || value === undefined) return '';
  let clean = String(value).replace(/%/g, '').replace(',', '.').replace(/[^0-9.]/g, '');
  const parts = clean.split('.');
  clean = parts.length > 1 ? `${parts[0]}.${parts.slice(1).join('')}` : parts[0];
  if (clean.startsWith('.')) clean = `0${clean}`;
  if (clean === '' || clean === '.') return '';
  return clean;
}

function normalizeRupiah(value) {
  if (value === null || value === undefined) return '';
  // Stored decimal amounts may arrive as "150000.00"; integer amounts are clean.
  const text = String(value).trim();
  const hasDecimalStored = /^\d+\.\d{1,2}$/.test(text);
  if (hasDecimalStored) {
    // Treat a decimal stored value as rupiah whole units (drop cents).
    return text.split('.')[0].replace(/[^0-9]/g, '');
  }
  return text.replace(/[^0-9]/g, '');
}

/**
 * Update an enhanced rupiah input's formatting mode.
 * @param {HTMLInputElement} input visible input
 * @param {'rupiah'|'percent'} mode
 */
export function setRupiahMode(input, mode) {
  if (!input || !input.dataset.rupiahReady) return;
  const hidden = input.__rupiahHidden || input.parentElement?.querySelector('input[type="hidden"][data-rupiah-value]');
  const nextMode = mode === 'percent' ? 'percent' : 'rupiah';
  input.dataset.rupiahMode = nextMode;
  const current = hidden ? hidden.value : input.value;
  const normalized = nextMode === 'percent' ? normalizePercent(current) : normalizeRupiah(current);
  if (hidden) hidden.value = normalized;
  input.value = nextMode === 'percent' ? normalized : formatDigits(normalized);
}

/**
 * @param {HTMLInputElement} input
 */
function enhance(input) {
  if (input.dataset.rupiahReady === '1') return;
  input.dataset.rupiahReady = '1';

  // The visible input is the formatted one; the submitted field is hidden and
  // keeps the raw numeric value. We re-purpose the original name so the server
  // receives the clean number.
  const rawName = input.getAttribute('name');
  if (!rawName) return;

  const mode = input.dataset.rupiahMode === 'percent' ? 'percent' : 'rupiah';

  const hidden = document.createElement('input');
  hidden.type = 'hidden';
  hidden.name = rawName;
  hidden.dataset.rupiahValue = '1';
  hidden.value = mode === 'percent' ? normalizePercent(input.value) : normalizeRupiah(input.value);
  input.removeAttribute('name');
  input.dataset.rupiahDisplay = rawName;
  input.dataset.rupiahMode = mode;
  input.inputMode = mode === 'percent' ? 'decimal' : 'numeric';
  input.autocomplete = 'off';
  input.__rupiahHidden = hidden;

  input.insertAdjacentElement('afterend', hidden);

  // Show the formatted value on screen.
  input.value = mode === 'percent' ? hidden.value : formatDigits(hidden.value);

  const sync = ({ preserveCaret = false } = {}) => {
    const nextMode = input.dataset.rupiahMode === 'percent' ? 'percent' : 'rupiah';
    const raw = nextMode === 'percent' ? normalizePercent(input.value) : input.value.replace(/[^0-9]/g, '');
    hidden.value = raw;
    const formatted = nextMode === 'percent' ? raw : formatDigits(raw);
    if (formatted !== input.value) {
      if (preserveCaret && typeof input.selectionStart === 'number') {
        const digitIndex = digitsBeforeCaret(input.value, input.selectionStart);
        input.value = formatted;
        const position = nextMode === 'percent'
          ? Math.min(formatted.length, Math.max(0, input.selectionStart))
          : caretForDigitIndex(formatted, digitIndex);
        try { input.setSelectionRange(position, position); } catch { /* noop */ }
      } else {
        input.value = formatted;
      }
    }
  };

  input.addEventListener('input', () => sync({ preserveCaret: true }));
  input.addEventListener('paste', () => {
    // The input event fires after paste in modern browsers; queue a microtask
    // fallback for browsers that only expose the pasted text synchronously.
    queueMicrotask(() => sync({ preserveCaret: true }));
  });
  input.addEventListener('blur', () => sync());
  input.addEventListener('focus', () => {
    const nextMode = input.dataset.rupiahMode === 'percent' ? 'percent' : 'rupiah';
    input.value = nextMode === 'percent' ? normalizePercent(input.value) : formatDigits(input.value);
  });

  // Prefix "Rp" is rendered by CSS via the wrapper; we add the wrapper class.
  input.closest('.rupiah-field')?.classList.add('is-ready');
}

function initRupiah(root = document) {
  root.querySelectorAll('input[data-rupiah]').forEach(enhance);
}

if (typeof document !== 'undefined' && document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', () => initRupiah());
} else if (typeof document !== 'undefined') {
  initRupiah();
}

// Re-scan after dynamic inserts (e.g. new variant rows).
export { initRupiah, formatDigits };
