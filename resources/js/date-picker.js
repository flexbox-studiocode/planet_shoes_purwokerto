const MONTHS_ID = [
  'Januari',
  'Februari',
  'Maret',
  'April',
  'Mei',
  'Juni',
  'Juli',
  'Agustus',
  'September',
  'Oktober',
  'November',
  'Desember',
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
  if (check.getUTCFullYear() !== year || check.getUTCMonth() !== month - 1 || check.getUTCDate() !== day) {
    return null;
  }
  return { year, month, day };
}

export function toIsoDate({ year, month, day }) {
  return `${String(year).padStart(4, '0')}-${pad2(month)}-${pad2(day)}`;
}

export function formatIndonesianDate(value) {
  const parsed = typeof value === 'string' ? parseIsoDate(value) : value;
  if (!parsed) return '';
  const monthName = MONTHS_ID[parsed.month - 1];
  return monthName ? `${parsed.day} ${monthName} ${parsed.year}` : '';
}

function compareDates(a, b) {
  if (!a || !b) return 0;
  if (a.year !== b.year) return a.year - b.year;
  if (a.month !== b.month) return a.month - b.month;
  return a.day - b.day;
}

function daysInMonth(year, month) {
  return new Date(Date.UTC(year, month, 0)).getUTCDate();
}

function todayParts() {
  const now = new Date();
  return {
    year: now.getFullYear(),
    month: now.getMonth() + 1,
    day: now.getDate(),
  };
}

function addDays(parts, delta) {
  const dt = new Date(Date.UTC(parts.year, parts.month - 1, parts.day + delta));
  return {
    year: dt.getUTCFullYear(),
    month: dt.getUTCMonth() + 1,
    day: dt.getUTCDate(),
  };
}

/**
 * Accessible custom date picker for Planet Shoes customer profile.
 * Stores canonical ISO YYYY-MM-DD in the hidden input and renders
 * human-readable Indonesian dates in the trigger field.
 */
export function initDatePicker(container) {
  if (!container || container.dataset.psDatePickerReady === 'true') return null;

  const hiddenInput = container.querySelector('[data-date-picker-value]');
  const displayInput = container.querySelector('[data-date-picker-display]');
  const openBtn = container.querySelector('[data-date-picker-open]');
  const clearBtn = container.querySelector('[data-date-picker-clear]');

  if (!hiddenInput || !displayInput) return null;
  container.dataset.psDatePickerReady = 'true';

  const minDate = parseIsoDate(hiddenInput.dataset.min || '1900-01-01') || { year: 1900, month: 1, day: 1 };
  const maxDate = parseIsoDate(hiddenInput.dataset.max || toIsoDate(todayParts())) || todayParts();
  const isNullable = hiddenInput.dataset.nullable !== 'false';

  let dialog = document.getElementById('ps-date-picker-dialog');
  if (!dialog) {
    dialog = document.createElement('dialog');
    dialog.id = 'ps-date-picker-dialog';
    dialog.className = 'ps-date-dialog';
    dialog.setAttribute('aria-modal', 'true');
    dialog.setAttribute('aria-labelledby', 'ps-date-dialog-title');
    dialog.innerHTML = `
      <div class="ps-date-dialog-shell">
        <header class="ps-date-dialog-head">
          <h2 id="ps-date-dialog-title">Pilih tanggal lahir</h2>
          <button type="button" class="ps-date-icon-btn" data-dp-cancel aria-label="Tutup pemilih tanggal">
            <svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M3.5 3.5l9 9M12.5 3.5l-9 9"/></svg>
          </button>
        </header>
        <div class="ps-date-controls">
          <button type="button" class="ps-date-nav-btn" data-dp-prev aria-label="Bulan sebelumnya">‹</button>
          <div class="ps-date-selects">
            <label class="sr-only" for="ps-dp-month">Bulan</label>
            <select id="ps-dp-month" class="ps-date-select" data-dp-month aria-label="Pilih bulan"></select>
            <label class="sr-only" for="ps-dp-year">Tahun</label>
            <select id="ps-dp-year" class="ps-date-select" data-dp-year aria-label="Pilih tahun"></select>
          </div>
          <button type="button" class="ps-date-nav-btn" data-dp-next aria-label="Bulan berikutnya">›</button>
        </div>
        <div class="ps-date-weekdays" aria-hidden="true">
          ${WEEKDAYS_ID.map(d => `<span>${d}</span>`).join('')}
        </div>
        <div class="ps-date-grid" role="grid" aria-label="Kalender tanggal" data-dp-grid></div>
        <p class="ps-date-preview" data-dp-preview aria-live="polite"></p>
        <footer class="ps-date-footer">
          <div class="ps-date-footer-left">
            <button type="button" class="account-btn account-btn-outline account-btn-sm" data-dp-today>Hari ini</button>
            <button type="button" class="account-btn account-btn-outline account-btn-sm" data-dp-clear>Kosongkan</button>
          </div>
          <div class="ps-date-footer-right">
            <button type="button" class="account-btn account-btn-outline account-btn-sm" data-dp-cancel>Batal</button>
            <button type="button" class="account-btn account-btn-primary account-btn-sm" data-dp-apply>Pilih tanggal</button>
          </div>
        </footer>
      </div>
    `;
    document.body.appendChild(dialog);
  }

  let viewYear = maxDate.year;
  let viewMonth = maxDate.month;
  let draftDate = null;
  let activeTrigger = null;

  const monthSelect = dialog.querySelector('[data-dp-month]');
  const yearSelect = dialog.querySelector('[data-dp-year]');
  const prevBtn = dialog.querySelector('[data-dp-prev]');
  const nextBtn = dialog.querySelector('[data-dp-next]');
  const gridEl = dialog.querySelector('[data-dp-grid]');
  const previewEl = dialog.querySelector('[data-dp-preview]');
  const todayBtn = dialog.querySelector('[data-dp-today]');
  const dialogClearBtn = dialog.querySelector('[data-dp-clear]');
  const applyBtn = dialog.querySelector('[data-dp-apply]');

  function syncDisplay() {
    const parsed = parseIsoDate(hiddenInput.value);
    const formatted = parsed ? formatIndonesianDate(parsed) : '';
    displayInput.value = formatted;
    container.dataset.empty = parsed ? 'false' : 'true';
    if (clearBtn) clearBtn.hidden = !parsed || !isNullable;
  }

  function isDisabled(parts) {
    return compareDates(parts, minDate) < 0 || compareDates(parts, maxDate) > 0;
  }

  function clampView(year, month) {
    let y = year;
    let m = month;
    while (m < 1) { m += 12; y -= 1; }
    while (m > 12) { m -= 12; y += 1; }
    if (y < minDate.year || (y === minDate.year && m < minDate.month)) {
      return { year: minDate.year, month: minDate.month };
    }
    if (y > maxDate.year || (y === maxDate.year && m > maxDate.month)) {
      return { year: maxDate.year, month: maxDate.month };
    }
    return { year: y, month: m };
  }

  function populateSelects() {
    monthSelect.innerHTML = MONTHS_ID.map((name, idx) => {
      const m = idx + 1;
      const disabled = (viewYear === minDate.year && m < minDate.month)
        || (viewYear === maxDate.year && m > maxDate.month);
      return `<option value="${m}" ${m === viewMonth ? 'selected' : ''} ${disabled ? 'disabled' : ''}>${name}</option>`;
    }).join('');

    if (yearSelect.options.length === 0) {
      const options = [];
      for (let y = maxDate.year; y >= minDate.year; y -= 1) {
        options.push(`<option value="${y}">${y}</option>`);
      }
      yearSelect.innerHTML = options.join('');
    }
    yearSelect.value = String(viewYear);
  }

  function renderGrid({ focusDay = false } = {}) {
    populateSelects();

    const atMinMonth = viewYear === minDate.year && viewMonth === minDate.month;
    const atMaxMonth = viewYear === maxDate.year && viewMonth === maxDate.month;
    prevBtn.disabled = atMinMonth;
    nextBtn.disabled = atMaxMonth;

    const firstDayUtc = new Date(Date.UTC(viewYear, viewMonth - 1, 1)).getUTCDay();
    // Monday-first offset: Sun (0) -> 6, Mon (1) -> 0
    const offset = (firstDayUtc + 6) % 7;
    const totalDays = daysInMonth(viewYear, viewMonth);
    const today = todayParts();

    const cells = [];
    for (let i = 0; i < offset; i += 1) {
      cells.push('<span class="ps-date-spacer" aria-hidden="true"></span>');
    }

    const activeDay = draftDate && draftDate.year === viewYear && draftDate.month === viewMonth
      ? draftDate.day
      : (today.year === viewYear && today.month === viewMonth ? today.day : 1);

    for (let day = 1; day <= totalDays; day += 1) {
      const parts = { year: viewYear, month: viewMonth, day };
      const iso = toIsoDate(parts);
      const disabled = isDisabled(parts);
      const isSelected = Boolean(draftDate && compareDates(draftDate, parts) === 0);
      const isToday = compareDates(today, parts) === 0;
      const tabIndex = !disabled && day === activeDay ? '0' : '-1';
      const label = `${day} ${MONTHS_ID[viewMonth - 1]} ${viewYear}`;
      cells.push(
        `<button type="button" class="ps-date-day${isSelected ? ' is-selected' : ''}${isToday ? ' is-today' : ''}" data-dp-iso="${iso}" aria-label="${label}" aria-selected="${isSelected ? 'true' : 'false'}" ${disabled ? 'disabled' : ''} tabindex="${tabIndex}">${day}</button>`,
      );
    }

    gridEl.innerHTML = cells.join('');

    // Ensure at least one enabled button is tabbable
    if (!gridEl.querySelector('.ps-date-day[tabindex="0"]:not(:disabled)')) {
      const firstEnabled = gridEl.querySelector('.ps-date-day:not(:disabled)');
      if (firstEnabled) firstEnabled.setAttribute('tabindex', '0');
    }

    if (previewEl) {
      previewEl.textContent = draftDate
        ? `Dipilih: ${formatIndonesianDate(draftDate)}`
        : 'Belum ada tanggal dipilih';
    }
    if (dialogClearBtn) dialogClearBtn.hidden = !isNullable;
    if (todayBtn) todayBtn.disabled = isDisabled(today);

    if (focusDay) {
      const target = gridEl.querySelector('.ps-date-day.is-selected:not(:disabled)')
        || gridEl.querySelector('.ps-date-day[tabindex="0"]:not(:disabled)');
      target?.focus();
    }
  }

  function closeDialog() {
    if (dialog.open) dialog.close();
    displayInput.setAttribute('aria-expanded', 'false');
    if (activeTrigger && typeof activeTrigger.focus === 'function') {
      activeTrigger.focus({ preventScroll: true });
    }
    activeTrigger = null;
  }

  function commitValue(iso) {
    hiddenInput.value = iso || '';
    syncDisplay();
    hiddenInput.dispatchEvent(new Event('input', { bubbles: true }));
    hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function openDialog(trigger) {
    activeTrigger = trigger || displayInput;
    const current = parseIsoDate(hiddenInput.value);
    draftDate = current ? { ...current } : null;
    const focusAnchor = current || { year: Math.min(maxDate.year, 2000), month: 1, day: 1 };
    const clamped = clampView(focusAnchor.year, focusAnchor.month);
    viewYear = clamped.year;
    viewMonth = clamped.month;

    renderGrid({ focusDay: false });
    displayInput.setAttribute('aria-expanded', 'true');
    if (typeof dialog.showModal === 'function') {
      if (!dialog.open) dialog.showModal();
    } else {
      dialog.setAttribute('open', '');
    }
    renderGrid({ focusDay: true });
  }

  // Bind dialog events once per picker instance cleanly using AbortController on open?
  // Because dialog is shared, attach handlers on dialog referencing current controller via dataset/property.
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
      const parsed = parseIsoDate(btn.dataset.dpIso || '');
      if (!parsed || isDisabled(parsed)) return;
      draftDate = parsed;
      renderGrid({ focusDay: true });
    },
    onGridKeydown(event) {
      const currentBtn = event.target.closest('.ps-date-day');
      if (!currentBtn) return;
      const parsed = parseIsoDate(currentBtn.dataset.dpIso || '');
      if (!parsed) return;
      let delta = 0;
      if (event.key === 'ArrowRight') delta = 1;
      else if (event.key === 'ArrowLeft') delta = -1;
      else if (event.key === 'ArrowDown') delta = 7;
      else if (event.key === 'ArrowUp') delta = -7;
      else if (event.key === 'Home') delta = -(parsed.day - 1);
      else if (event.key === 'End') delta = daysInMonth(parsed.year, parsed.month) - parsed.day;
      else if (event.key === 'PageUp') {
        event.preventDefault();
        const next = clampView(viewYear, viewMonth - 1);
        viewYear = next.year;
        viewMonth = next.month;
        draftDate = { year: viewYear, month: viewMonth, day: Math.min(parsed.day, daysInMonth(viewYear, viewMonth)) };
        if (isDisabled(draftDate)) draftDate = { ...minDate };
        renderGrid({ focusDay: true });
        return;
      } else if (event.key === 'PageDown') {
        event.preventDefault();
        const next = clampView(viewYear, viewMonth + 1);
        viewYear = next.year;
        viewMonth = next.month;
        draftDate = { year: viewYear, month: viewMonth, day: Math.min(parsed.day, daysInMonth(viewYear, viewMonth)) };
        if (isDisabled(draftDate)) draftDate = { ...maxDate };
        renderGrid({ focusDay: true });
        return;
      } else {
        return;
      }
      event.preventDefault();
      const target = addDays(parsed, delta);
      if (isDisabled(target)) return;
      draftDate = target;
      viewYear = target.year;
      viewMonth = target.month;
      renderGrid({ focusDay: true });
    },
    onToday() {
      const today = todayParts();
      if (isDisabled(today)) return;
      draftDate = today;
      viewYear = today.year;
      viewMonth = today.month;
      renderGrid({ focusDay: true });
    },
    onClear() {
      draftDate = null;
      commitValue('');
      closeDialog();
    },
    onApply() {
      if (draftDate) {
        commitValue(toIsoDate(draftDate));
      } else if (isNullable) {
        commitValue('');
      }
      closeDialog();
    },
    onCancel() {
      closeDialog();
    },
  };

  if (!dialog.dataset.psDateBound) {
    dialog.dataset.psDateBound = 'true';
    dialog.addEventListener('click', event => {
      const active = dialog.__activeController;
      if (!active) return;
      if (event.target === dialog) {
        active.onCancel();
        return;
      }
      if (event.target.closest('[data-dp-cancel]')) {
        active.onCancel();
        return;
      }
      if (event.target.closest('[data-dp-prev]')) {
        active.onPrev();
        return;
      }
      if (event.target.closest('[data-dp-next]')) {
        active.onNext();
        return;
      }
      if (event.target.closest('[data-dp-today]')) {
        active.onToday();
        return;
      }
      if (event.target.closest('[data-dp-clear]')) {
        active.onClear();
        return;
      }
      if (event.target.closest('[data-dp-apply]')) {
        active.onApply();
        return;
      }
      const dayBtn = event.target.closest('.ps-date-day');
      if (dayBtn) active.onDayClick(dayBtn);
    });
    dialog.addEventListener('dblclick', event => {
      const active = dialog.__activeController;
      if (!active) return;
      const dayBtn = event.target.closest('.ps-date-day:not(:disabled)');
      if (dayBtn) {
        active.onDayClick(dayBtn);
        active.onApply();
      }
    });
    monthSelect.addEventListener('change', () => dialog.__activeController?.onMonthChange());
    yearSelect.addEventListener('change', () => dialog.__activeController?.onYearChange());
    gridEl.addEventListener('keydown', event => dialog.__activeController?.onGridKeydown(event));
    dialog.addEventListener('cancel', event => {
      event.preventDefault();
      dialog.__activeController?.onCancel();
    });
  }

  const triggerOpen = trigger => {
    dialog.__activeController = controller;
    openDialog(trigger);
  };

  displayInput.addEventListener('click', () => triggerOpen(displayInput));
  displayInput.addEventListener('keydown', event => {
    if (event.key === 'Enter' || event.key === ' ' || event.key === 'ArrowDown') {
      event.preventDefault();
      triggerOpen(displayInput);
    } else if ((event.key === 'Backspace' || event.key === 'Delete') && isNullable) {
      event.preventDefault();
      commitValue('');
    }
  });
  openBtn?.addEventListener('click', () => triggerOpen(openBtn));
  clearBtn?.addEventListener('click', () => {
    if (!isNullable) return;
    commitValue('');
    displayInput.focus();
  });

  syncDisplay();

  return {
    sync: syncDisplay,
    setValue(iso) {
      hiddenInput.value = iso || '';
      syncDisplay();
    },
  };
}
