/**
 * Reusable Product Quantity Selector (- / input / +).
 */
export function createProductQuantitySelector(options = {}) {
  const {
    initial = 1,
    min = 1,
    max = 99,
    disabled = false,
    inputId = 'detail-quantity',
    onChange = null,
  } = options;

  let currentMax = Math.max(min, Number(max) || 99);
  let isDisabled = Boolean(disabled);

  const wrapper = document.createElement('div');
  wrapper.className = 'detail-quantity';

  const decBtn = document.createElement('button');
  decBtn.type = 'button';
  decBtn.dataset.quantityStep = '-1';
  decBtn.setAttribute('aria-label', 'Kurangi jumlah');
  decBtn.textContent = '−';

  const label = document.createElement('label');
  label.className = 'sr-only';
  label.setAttribute('for', inputId);
  label.textContent = 'Jumlah';

  const input = document.createElement('input');
  input.id = inputId;
  input.type = 'number';
  input.min = String(min);
  input.max = String(currentMax);
  input.step = '1';
  input.required = true;
  input.value = String(Math.min(currentMax, Math.max(min, Math.floor(Number(initial) || min))));

  const incBtn = document.createElement('button');
  incBtn.type = 'button';
  incBtn.dataset.quantityStep = '1';
  incBtn.setAttribute('aria-label', 'Tambah jumlah');
  incBtn.textContent = '+';

  function clamp(val) {
    const parsed = Math.floor(Number(val) || min);
    return Math.min(currentMax, Math.max(min, parsed));
  }

  function syncUi() {
    const val = clamp(input.value);
    input.value = String(val);
    input.max = String(currentMax);
    input.disabled = isDisabled;
    decBtn.disabled = isDisabled || val <= min;
    incBtn.disabled = isDisabled || val >= currentMax;
  }

  decBtn.addEventListener('click', () => {
    if (isDisabled) return;
    input.value = String(clamp(Number(input.value) - 1));
    syncUi();
    onChange?.(Number(input.value));
  });

  incBtn.addEventListener('click', () => {
    if (isDisabled) return;
    input.value = String(clamp(Number(input.value) + 1));
    syncUi();
    onChange?.(Number(input.value));
  });

  input.addEventListener('change', () => {
    syncUi();
    onChange?.(Number(input.value));
  });

  syncUi();
  wrapper.append(decBtn, label, input, incBtn);

  return {
    element: wrapper,
    getValue() {
      return clamp(input.value);
    },
    setMax(nextMax) {
      currentMax = Math.max(min, Math.floor(Number(nextMax) || 99));
      syncUi();
    },
    setDisabled(nextDisabled) {
      isDisabled = Boolean(nextDisabled);
      syncUi();
    },
  };
}
