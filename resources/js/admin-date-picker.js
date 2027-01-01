// Admin date-only picker: displays and accepts dd/mm/yyyy, stores ISO Y-m-d
// in a hidden input. No time component is ever shown or submitted.

const MONTHS_ID = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];
const WEEKDAYS_ID = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

function pad2(value) {
  return String(value).padStart(2, '0');
}

export function parseIsoDate(value) {
  if (typeof value !== 'string') return null;
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value.trim());
  if (!match) return null;
  const year = Number(match[1]);
  const month = Number(match[2]);
  const day = Number(match[3]);
  if (month < 1 || month > 12 || day < 1 || day > 31) return null;
  const check = new Date(Date.UTC(year, month - 1, day));
  if (check.getUTCFullYear() !== year || check.getUTCMonth() !== month - 1 || check.getUTCDate() !== day) return null;
  return { year, month, day };
}

export function parseDdMmYyyy(value) {
  if (typeof value !== 'string') return null;
  const match = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(value.trim());
  if (!match) return null;
  return parseIsoDate(`${match[3]}-${pad2(Number(match[2]))}-${pad2(Number(match[1]))}`);
}

export function toIsoDate({ year, month, day }) {
  return `${String(year).padStart(4, '0')}-${pad2(month)}-${pad2(day)}`;
}

export function formatDdMmYyyy(value) {
  const parsed = typeof value === 'string' ? parseIsoDate(value) : value;
  if (!parsed) return '';
  return `${pad2(parsed.day)}/${pad2(parsed.month)}/${parsed.year}`;
}

function daysInMonth(year, month) {
  return new Date(Date.UTC(year, month, 0)).getUTCDate();
}

function getDialog() {
  let dialog = document.getElementById('admin-date-picker-dialog');
  if (dialog) return dialog;

  dialog = document.createElement('dialog');
  dialog.id = 'admin-date-picker-dialog';
  dialog.className = 'admin-date-dialog';
  dialog.setAttribute('aria-modal', 'true');
  dialog.setAttribute('aria-labelledby', 'admin-date-dialog-title');
  dialog.innerHTML = `
    <div class="admin-date-dialog-shell">
      <header class="admin-date-dialog-head">
        <h2 id="admin-date-dialog-title">Pilih tanggal</h2>
        <button type="button" class="admin-date-icon-btn" data-adp-cancel aria-label="Tutup pemilih tanggal">✕</button>
      </header>
      <div class="admin-date-controls">
        <button type="button" class="admin-date-nav-btn" data-adp-prev aria-label="Bulan sebelumnya">‹</button>
        <div class="admin-date-selects">
          <select class="admin-date-select" data-adp-month aria-label="Pilih bulan"></select>
          <select class="admin-date-select" data-adp-year aria-label="Pilih tahun"></select>
        </div>
        <button type="button" class="admin-date-nav-btn" data-adp-next aria-label="Bulan berikutnya">›</button>
      </div>
      <div class="admin-date-weekdays" aria-hidden="true">${WEEKDAYS_ID.map(day => `<span>${day}</span>`).join('')}</div>
      <div class="admin-date-grid" role="grid" aria-label="Kalender tanggal" data-adp-grid></div>
      <p class="admin-date-preview" data-adp-preview aria-live="polite"></p>
      <footer class="admin-date-footer">
        <button type="button" class="button" data-adp-clear>Kosongkan</button>
        <div class="admin-date-footer-actions">
          <button type="button" class="button" data-adp-cancel>Batal</button>
          <button type="button" class="button primary" data-adp-apply>Pilih tanggal</button>
        </div>
      </footer>
    </div>`;
  document.body.appendChild(dialog);
  return dialog;
}

function bindSharedDialog(dialog) {
  if (dialog.dataset.adpBound === '1') return;
  dialog.dataset.adpBound = '1';

  dialog.addEventListener('click', event => {
    const active = dialog.__activeController;
    if (!active) return;
    if (event.target === dialog || event.target.closest('[data-adp-cancel]')) {
      active.onCancel();
      return;
    }
    if (event.target.closest('[data-adp-prev]')) return active.onPrev();
    if (event.target.closest('[data-adp-next]')) return active.onNext();
    if (event.target.closest('[data-adp-clear]')) return active.onClear();
    if (event.target.closest('[data-adp-apply]')) return active.onApply();
    const dayBtn = event.target.closest('.admin-date-day');
    if (dayBtn) active.onDayClick(dayBtn);
  });
  dialog.addEventListener('dblclick', event => {
    const active = dialog.__activeController;
    if (!active) return;
    const dayBtn = event.target.closest('.admin-date-day');
    if (dayBtn) {
      active.onDayClick(dayBtn);
      active.onApply();
    }
  });
  dialog.querySelector('[data-adp-month]')?.addEventListener('change', () => dialog.__activeController?.onMonthChange());
  dialog.querySelector('[data-adp-year]')?.addEventListener('change', () => dialog.__activeController?.onYearChange());
  dialog.addEventListener('cancel', event => {
    event.preventDefault();
    dialog.__activeController?.onCancel();
  });
}

/**
 * @param {HTMLElement} container
 */
function setupPicker(container) {
  if (container.dataset.adminDatePickerReady === '1') return;
  const hiddenInput = container.querySelector('[data-admin-date-value]');
  const displayInput = container.querySelector('[data-admin-date-display]');
  const openBtn = container.querySelector('[data-admin-date-open]');
  const clearBtn = container.querySelector('[data-admin-date-clear]');
  if (!hiddenInput || !displayInput) return;
  container.dataset.adminDatePickerReady = '1';

  const minDate = parseIsoDate(hiddenInput.dataset.min || '2000-01-01') || { year: 2000, month: 1, day: 1 };
  const maxDate = parseIsoDate(hiddenInput.dataset.max || '2100-12-31') || { year: 2100, month: 12, day: 31 };
  const nullable = hiddenInput.dataset.nullable !== 'false';

  const dialog = getDialog();
  bindSharedDialog(dialog);
  const monthSelect = dialog.querySelector('[data-adp-month]');
  const yearSelect = dialog.querySelector('[data-adp-year]');
  const prevBtn = dialog.querySelector('[data-adp-prev]');
  const nextBtn = dialog.querySelector('[data-adp-next]');
  const gridEl = dialog.querySelector('[data-adp-grid]');
  const previewEl = dialog.querySelector('[data-adp-preview]');

  let viewYear = 2027;
  let viewMonth = 1;
  let draftDate = null;
  let activeTrigger = null;

  function compare(a, b) {
    if (a.year !== b.year) return a.year - b.year;
    if (a.month !== b.month) return a.month - b.month;
    return a.day - b.day;
  }

  function clampView(year, month) {
    let y = year;
    let m = month;
    while (m < 1) { m += 12; y -= 1; }
    while (m > 12) { m -= 12; y += 1; }
    if (y < minDate.year || (y === minDate.year && m < minDate.month)) return { year: minDate.year, month: minDate.month };
    if (y > maxDate.year || (y === maxDate.year && m > maxDate.month)) return { year: maxDate.year, month: maxDate.month };
    return { year: y, month: m };
  }

  function isDisabled(parts) {
    return compare(parts, minDate) < 0 || compare(parts, maxDate) > 0;
  }

  function syncDisplay() {
    const parsed = parseIsoDate(hiddenInput.value);
    displayInput.value = parsed ? formatDdMmYyyy(parsed) : '';
    container.dataset.empty = parsed ? 'false' : 'true';
    if (clearBtn) clearBtn.hidden = !parsed || !nullable;
  }

  function commit(iso) {
    hiddenInput.value = iso || '';
    syncDisplay();
    hiddenInput.dispatchEvent(new Event('input', { bubbles: true }));
    hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
    displayInput.dispatchEvent(new Event('input', { bubbles: true }));
    displayInput.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function populateSelects() {
    monthSelect.innerHTML = MONTHS_ID.map((name, idx) => {
      const month = idx + 1;
      const disabled = (viewYear === minDate.year && month < minDate.month)
        || (viewYear === maxDate.year && month > maxDate.month);
      return `<option value="${month}" ${month === viewMonth ? 'selected' : ''} ${disabled ? 'disabled' : ''}>${name}</option>`;
    }).join('');

    if (yearSelect.options.length === 0) {
      const options = [];
      for (let year = maxDate.year; year >= minDate.year; year -= 1) {
        options.push(`<option value="${year}">${year}</option>`);
      }
      yearSelect.innerHTML = options.join('');
    }
    yearSelect.value = String(viewYear);
  }

  function renderGrid() {
    populateSelects();
    prevBtn.disabled = viewYear === minDate.year && viewMonth === minDate.month;
    nextBtn.disabled = viewYear === maxDate.year && viewMonth === maxDate.month;

    const firstDay = new Date(Date.UTC(viewYear, viewMonth - 1, 1)).getUTCDay();
    const offset = (firstDay + 6) % 7;
    const totalDays = daysInMonth(viewYear, viewMonth);

    const cells = [];
    for (let i = 0; i < offset; i += 1) cells.push('<span class="admin-date-spacer" aria-hidden="true"></span>');
    for (let day = 1; day <= totalDays; day += 1) {
      const parts = { year: viewYear, month: viewMonth, day };
      const iso = toIsoDate(parts);
      const disabled = isDisabled(parts);
      const selected = Boolean(draftDate && compare(draftDate, parts) === 0);
      cells.push(
        `<button type="button" class="admin-date-day${selected ? ' is-selected' : ''}" data-adp-iso="${iso}" aria-label="${day} ${MONTHS_ID[viewMonth - 1]} ${viewYear}" aria-pressed="${selected ? 'true' : 'false'}" ${disabled ? 'disabled' : ''}>${day}</button>`,
      );
    }
    gridEl.innerHTML = cells.join('');
    previewEl.textContent = draftDate ? `Dipilih: ${formatDdMmYyyy(draftDate)}` : 'Belum ada tanggal dipilih';
    dialog.querySelector('[data-adp-clear]').hidden = !nullable;
  }

  function closeDialog() {
    if (dialog.open) dialog.close();
    if (activeTrigger && typeof activeTrigger.focus === 'function') {
      activeTrigger.focus({ preventScroll: true });
    }
    activeTrigger = null;
  }

  function openDialog(trigger) {
    activeTrigger = trigger || displayInput;
    const current = parseIsoDate(hiddenInput.value);
    draftDate = current ? { ...current } : null;
    const anchor = current || { year: 2027, month: 1, day: 1 };
    const clamped = clampView(anchor.year, anchor.month);
    viewYear = clamped.year;
    viewMonth = clamped.month;
    renderGrid();
    dialog.__activeController = controller;
    if (typeof dialog.showModal === 'function') {
      if (!dialog.open) dialog.showModal();
    } else {
      dialog.setAttribute('open', '');
    }
  }

  const controller = {
    onPrev() {
      const next = clampView(viewYear, viewMonth - 1);
      viewYear = next.year;
      viewMonth = next.month;
      renderGrid();
    },
    onNext() {
      const next = clampView(viewYear, viewMonth + 1);
      viewYear = next.year;
      viewMonth = next.month;
      renderGrid();
    },
    onMonthChange() {
      const next = clampView(viewYear, Number(monthSelect.value));
      viewYear = next.year;
      viewMonth = next.month;
      renderGrid();
    },
    onYearChange() {
      const next = clampView(Number(yearSelect.value), viewMonth);
      viewYear = next.year;
      viewMonth = next.month;
      renderGrid();
    },
    onDayClick(btn) {
      const parsed = parseIsoDate(btn.dataset.adpIso || '');
      if (!parsed || isDisabled(parsed)) return;
      draftDate = parsed;
      renderGrid();
    },
    onClear() {
      commit('');
      closeDialog();
    },
    onApply() {
      if (draftDate) commit(toIsoDate(draftDate));
      else if (nullable) commit('');
      closeDialog();
    },
    onCancel() {
      closeDialog();
    },
  };

  displayInput.addEventListener('click', () => openDialog(displayInput));
  displayInput.addEventListener('keydown', event => {
    if (event.key === 'Enter' || event.key === ' ' || event.key === 'ArrowDown') {
      event.preventDefault();
      openDialog(displayInput);
    } else if ((event.key === 'Backspace' || event.key === 'Delete') && nullable) {
      event.preventDefault();
      commit('');
    }
  });
  displayInput.addEventListener('input', () => {
    const trimmed = displayInput.value.trim();
    if (trimmed === '') {
      hiddenInput.value = '';
      container.dataset.empty = 'true';
      return;
    }
    const parsed = parseDdMmYyyy(trimmed);
    if (parsed) {
      hiddenInput.value = toIsoDate(parsed);
      container.dataset.empty = 'false';
    }
  });
  displayInput.addEventListener('blur', () => {
    if (displayInput.value.trim() === '') {
      commit('');
      return;
    }
    const parsed = parseDdMmYyyy(displayInput.value);
    if (parsed) commit(toIsoDate(parsed));
  });
  openBtn?.addEventListener('click', () => openDialog(openBtn));
  clearBtn?.addEventListener('click', () => {
    if (!nullable) return;
    commit('');
    displayInput.focus();
  });

  syncDisplay();
  return { sync: syncDisplay, setValue: iso => { hiddenInput.value = iso || ''; syncDisplay(); } };
}

export function initAdminDatePickers(root = document) {
  root.querySelectorAll('[data-admin-date-picker]').forEach(setupPicker);
}

export { setupPicker };
