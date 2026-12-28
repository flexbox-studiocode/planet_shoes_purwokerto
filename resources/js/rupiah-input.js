// Rupiah input mask for admin price fields.
//
// Any <input data-rupiah> is displayed with the Indonesian thousands separator
// ("Rp150.000") while a hidden companion input carries the clean numeric value
// that is actually submitted to the backend. No "Rp" symbol and no separators
// ever reach the server, so integer-cents math on the backend stays exact.

const SEPARATOR = '.';

function formatDigits(digits) {
  const cleaned = String(digits).replace(/[^0-9]/g, '');
  if (cleaned === '') return '';
  return cleaned.replace(/\B(?=(\d{3})+(?!\d))/g, SEPARATOR);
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

  const hidden = document.createElement('input');
  hidden.type = 'hidden';
  hidden.name = rawName;
  hidden.value = normalizeInitial(input.value);
  input.removeAttribute('name');
  input.dataset.rupiahDisplay = rawName;
  input.inputMode = 'numeric';
  input.autocomplete = 'off';

  input.insertAdjacentElement('afterend', hidden);

  // Show the formatted value on screen.
  const initialDigits = hidden.value.replace(/[^0-9]/g, '');
  input.value = formatDigits(initialDigits);

  const sync = () => {
    const digits = input.value.replace(/[^0-9]/g, '');
    hidden.value = digits;
    input.value = formatDigits(digits);
  };

  input.addEventListener('input', () => {
    const caretFromEnd = input.value.length - input.selectionStart;
    sync();
    const position = Math.max(0, input.value.length - caretFromEnd);
    try { input.setSelectionRange(position, position); } catch { /* noop */ }
  });
  input.addEventListener('blur', sync);
  input.addEventListener('focus', () => {
    // Keep formatting while editing so the admin always sees rupiah grouping.
    input.value = formatDigits(input.value);
  });

  // Prefix "Rp" is rendered by CSS via the wrapper; we add the wrapper class.
  input.closest('.rupiah-field')?.classList.add('is-ready');
}

function normalizeInitial(value) {
  if (!value) return '';
  // Values arrive either already clean ("150000") or with grouping.
  return String(value).replace(/[^0-9]/g, '');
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
