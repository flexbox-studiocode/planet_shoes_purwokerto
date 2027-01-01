import { initProductGallery } from './admin-product-gallery.js';
import { initProductColors } from './admin-product-colors.js';
import { draftFields, productDraftStore } from './admin-product-drafts.js';
import { formatDigits } from './rupiah-input.js';

export function parseSizes(value) { return [...new Map(value.split(/[,;\n]+/).map(size => size.trim()).filter(Boolean).map(size => [size.toLowerCase(), size])).values()]; }
export function sameCombination(a, b) { return ['color', 'size'].every(key => (a[key] || '').trim().toLowerCase() === (b[key] || '').trim().toLowerCase()); }

const fields = ['size', 'color', 'compare_at_price', 'price', 'quantity', 'sku'];
export function parseVariantPrice(value) {
  const amount = value.trim().replace(/^rp\s*/i, '').replace(/(?:,00|\.00)$/, '');
  if (amount === '') return '';
  if (!/^(?:\d+|\d{1,3}(?:\.\d{3})+)$/.test(amount)) return null;
  const digits = amount.replaceAll('.', '');
  return digits.length <= 9 ? digits : null;
}

function formatPriceInput(input) {
  input.addEventListener('input', event => {
    const typing = (event.inputType === 'insertText' && /^\d$/.test(event.data)) || event.inputType?.startsWith('delete');
    const amount = typing && /^[\d.]*$/.test(input.value) ? input.value.replaceAll('.', '') : input.value;
    const digits = parseVariantPrice(amount);
    if (digits === null) {
      input.setCustomValidity('Masukkan harga Rp0–Rp999.999.999 tanpa pecahan.');
      return;
    }
    const before = input.value.slice(0, input.selectionStart);
    const position = formatDigits(before).length;
    input.value = formatDigits(digits);
    input.setSelectionRange(position, position);
    input.setCustomValidity('');
  });
}

function getDisplayField(raw) {
  if (raw?.type !== 'hidden') return raw;
  if (raw.previousElementSibling?.classList.contains('seller-amount')) {
    return raw.previousElementSibling.querySelector('[data-price-display]') || raw;
  }
  return raw.previousElementSibling || raw;
}

function getRawField(field) {
  if (!field?.hasAttribute('data-price-display')) return field;
  const container = field.closest('.seller-amount');
  return container ? container.nextElementSibling : field.nextElementSibling;
}

function displayRupiah(raw) {
  if (raw.value && !Number.isInteger(Number(raw.value))) return;
  const wrap = document.createElement('span');
  wrap.className = 'seller-amount';
  const prefix = document.createElement('span');
  prefix.setAttribute('aria-hidden', 'true');
  prefix.textContent = 'Rp';
  const input = document.createElement('input');
  input.type = 'text';
  input.inputMode = 'numeric';
  input.required = raw.required;
  input.setAttribute('form', 'product-form');
  input.setAttribute('aria-label', raw.getAttribute('aria-label'));
  input.className = raw.className;
  input.placeholder = raw.placeholder;
  input.dataset.priceDisplay = '';
  wrap.append(prefix, input);
  raw.type = 'hidden';
  raw.removeAttribute('aria-label');
  raw.before(wrap);
  input.value = raw.value === '' ? '' : formatDigits(Number(raw.value));
  formatPriceInput(input);
  input.addEventListener('input', () => {
    raw.value = input.validity.customError ? '' : input.value.replaceAll('.', '');
    raw.dispatchEvent(new Event('input'));
  });
}

function initBulkValues(editor, syncPreview) {
  const panel = editor.querySelector('[data-bulk-variants]');
  if (!panel) return;
  const price = panel.querySelector('[data-bulk-price]');
  const normal = panel.querySelector('[data-bulk-normal]');
  const stock = panel.querySelector('[data-bulk-stock]');
  const message = panel.querySelector('[data-bulk-message]');
  const undo = panel.querySelector('[data-undo-variants]');
  const help = message.textContent;
  let changes = [];
  formatPriceInput(price);
  formatPriceInput(normal);
  const pending = () => normal.value !== '' || price.value !== '' || Boolean(stock?.value || stock?.validity.badInput);
  const applyButton = panel.querySelector('[data-apply-variants]');
  const checkPending = () => {
    message.textContent = 'Klik Terapkan ke semua dulu, atau kosongkan isian ini.';
    applyButton.focus();
  };
  const preventPendingSave = event => {
    if (panel.hidden || !pending()) return;
    event.preventDefault();
    checkPending();
  };
  editor.querySelector('#product-form').addEventListener('submit', preventPendingSave);
  editor.querySelector('[data-save-product]').addEventListener('click', preventPendingSave);

  const reset = () => {
    changes = [];
    undo.hidden = true;
    message.textContent = help;
  };
  const markChanges = () => {
    editor.querySelectorAll('.seller-bulk-change').forEach(field => field.classList.remove('seller-bulk-change'));
    for (const { input } of changes) {
      const field = getDisplayField(input);
      field.classList.add('seller-bulk-change');
    }
  };
  const apply = (input, value) => {
    input.value = value;
    input.dispatchEvent(new Event('input'));
    const display = getDisplayField(input);
    if (display && display !== input) {
      display.value = value === '' ? '' : formatDigits(Number(value));
      display.setCustomValidity('');
    }
  };
  editor.addEventListener('input', event => {
    const field = event.target;
    if (!changes.length || !field.closest('#product-variants') || panel.contains(field)) return;
    const raw = getRawField(field);
    if (!changes.some(change => change.input === raw)) return;
    changes = changes.filter(change => change.input !== raw);
    markChanges();
    if (!changes.length) reset();
    else message.textContent = 'Urungkan hanya mengembalikan nilai yang diisi sekaligus.';
  });
  panel.addEventListener('keydown', event => {
    if (event.key === 'Enter' && event.target.matches('input')) {
      event.preventDefault();
      applyButton.click();
    }
  });
  applyButton.addEventListener('click', () => {
    if (!normal.reportValidity() || !price.reportValidity() || (stock && !stock.reportValidity())) return;
    const values = { compare_at_price: normal.value.replaceAll('.', ''), price: price.value.replaceAll('.', ''), quantity: stock?.value ?? '' };
    const keys = Object.keys(values).filter(key => values[key] !== '');
    if (!keys.length) {
      message.textContent = 'Isi harga atau stok terlebih dahulu.';
      price.focus();
      return;
    }
    const rows = editor.querySelectorAll('[data-initial-variants] tr[data-initial-row], [data-active-variant]');
    const next = [];
    for (const row of rows) {
      for (const key of keys) {
        const input = row.querySelector(`[data-variant-update="${key}"], input[name$="[${key}]"]`);
        if (!input || (input.value !== '' && Number(input.value) === Number(values[key]))) continue;
        next.push({ input, previous: input.value });
        apply(input, values[key]);
      }
    }
    if (!next.length) {
      message.textContent = 'Semua variasi sudah memakai nilai ini.';
      price.value = '';
      normal.value = '';
      if (stock) stock.value = '';
      return;
    }
    changes = next;
    markChanges();
    syncPreview();
    undo.hidden = false;
    const label = keys.includes('quantity') ? (keys.length > 1 ? 'Harga dan stok' : 'Stok') : 'Harga';
    const changedRows = new Set(changes.map(({ input }) => input.closest('tr'))).size;
    message.textContent = `${label} diubah pada ${changedRows} variasi.`;
    price.value = '';
    normal.value = '';
    if (stock) stock.value = '';
  });
  undo.addEventListener('click', () => {
    for (const { input, previous } of changes) {
      apply(input, previous);
    }
    reset();
    markChanges();
    syncPreview();
    message.textContent = 'Nilai sebelumnya dikembalikan.';
  });
  return reset;
}

function syncVariantTotals(editor) {
  const rows = [...editor.querySelectorAll('[data-initial-variants] tr[data-initial-row], [data-active-variant]')];
  const panel = editor.querySelector('[data-bulk-variants]');
  if (panel) {
    panel.hidden = rows.length < 2;
    if (panel.hidden) {
      for (const field of panel.querySelectorAll('input')) {
        field.value = '';
        field.setCustomValidity('');
      }
    }
    const scope = panel.querySelector('[data-bulk-scope-label]');
    const active = editor.querySelector('[data-initial-variants]') ? '' : ' aktif';
    scope.textContent = `${rows.length} variasi${active}`;
  }
  const prices = [];
  let lowest = Infinity;
  let discount = '';
  let total = 0;
  for (const row of rows) {
    const price = row.querySelector('[data-variant-update="price"], input[name$="[price]"]');
    const stock = row.querySelector('[data-variant-update="quantity"], input[name$="[quantity]"]');
    const normal = row.querySelector('[data-variant-update="compare_at_price"], input[name$="[compare_at_price]"]');
    const badge = row.querySelector('[data-discount]');
    const sale = Number(price?.value);
    const retail = Number(normal?.value);
    const percent = retail > sale && price?.value !== '' ? Math.floor((retail - sale) * 100 / retail) : 0;
    if (badge) {
      badge.textContent = percent ? 'Diskon ' + percent + '%' :
        normal?.value && price?.value && retail <= sale ? 'Tanpa diskon' : '';
    }
    if (price?.value && Number.isFinite(sale)) {
      prices.push(sale);
      if (sale < lowest) {
        lowest = sale;
        discount = percent ? 'Rp' + retail.toLocaleString('id-ID') + ' · Diskon ' + percent + '%' : '';
      }
    }
    total += Number(stock?.value ?? row.querySelector('[data-stock-value]')?.dataset.stockValue ?? 0);
  }
  const format = number => number.toLocaleString('id-ID');
  const low = Math.min(...prices);
  const high = Math.max(...prices);
  const range = prices.length ? `Rp${format(low)}` : '—';
  editor.querySelector('[data-price-range]').textContent = low === high || !prices.length
    ? range : `${range} – Rp${format(high)}`;
  editor.querySelector('[data-stock-total]').textContent = `${format(total)} pcs`;
  editor.querySelector('[data-preview-discount]').textContent = discount;
  return prices;
}

export function initProductEditor(root = document) {
  const editor = root.querySelector('[data-product-editor]');
  if (!editor || editor.dataset.productReady) return;
  editor.dataset.productReady = '1';
  const links = [...editor.querySelectorAll('.seller-section-nav a')];
  const sections = links.map(link => editor.querySelector(link.hash));
  const publication = sections.at(-1);
  const highlightSection = () => {
    const onSide = publication.getBoundingClientRect().left > sections[0].getBoundingClientRect().left;
    const threshold = Math.min(window.innerHeight * 0.35, 260);
    const current = sections.filter(section => section !== publication || !onSide)
      .filter(section => section.getBoundingClientRect().top < threshold).at(-1);
    const active = onSide && publication.contains(document.activeElement)
      ? links.at(-1) : links[sections.indexOf(current)] || links[0];
    for (const link of links) {
      if (link === active && !link.hasAttribute('aria-current')) link.setAttribute('aria-current', 'location');
      if (link !== active) link.removeAttribute('aria-current');
    }
  };
  window.addEventListener('scroll', highlightSection, { passive: true });
  window.addEventListener('resize', highlightSection);
  window.addEventListener('pageshow', highlightSection);
  editor.addEventListener('focusin', highlightSection);
  links.at(-1).addEventListener('click', () => {
    requestAnimationFrame(() => publication.querySelector('select').focus({ preventScroll: true }));
  });
  highlightSection();
  const name = editor.querySelector('[data-product-name]');
  const count = editor.querySelector('[data-product-name-count]');
  const previewName = editor.querySelector('[data-preview-name]');
  const previewPrice = editor.querySelector('[data-preview-price]');
  const previewOptions = editor.querySelector('[data-preview-options]');
  const previewImage = editor.querySelector('[data-preview-image]');
  const previewEmpty = editor.querySelector('[data-preview-image-empty]');
  const status = editor.querySelector('[data-product-status]');
  const save = editor.querySelector('[data-save-product]');
  const hint = editor.querySelector('[data-publication-hint]');
  const saveSummary = editor.querySelector('[data-save-summary]');
  const syncPublication = () => {
    const messages = {
      draft: ['Simpan draft', 'Hanya admin yang bisa melihat draft.'],
      active: ['Simpan & tampilkan', 'Produk terlihat di katalog toko.'],
      inactive: ['Simpan ke arsip', 'Produk disembunyikan dari katalog.'],
    };
    const [label, description] = messages[status?.value] || messages.draft;
    editor.dataset.status = status.value;
    if (save) save.textContent = label;
    if (hint) hint.textContent = description;
  };
  const form = editor.querySelector('#product-form');
  let trackChanges;
  const syncChanges = event => trackChanges?.(event === true);
  editor.addEventListener('input', syncChanges);
  editor.addEventListener('change', syncChanges);
  status?.addEventListener('change', syncPublication);
  syncPublication();
  const syncPreview = () => {
    if (previewName) previewName.textContent = name.value.trim() || 'Nama produk';
    const prices = syncVariantTotals(editor);
    if (previewPrice) previewPrice.textContent = prices.length ? 'Rp' + Math.min(...prices).toLocaleString('id-ID') : 'Harga belum diisi';
    const sizeInputs = [...editor.querySelectorAll('[data-initial-variants] input[name$="[size]"]')];
    const variants = sizeInputs.length ? sizeInputs.filter(input => input.value.trim()).length : editor.querySelectorAll('[data-active-variant]').length;
    if (previewOptions) previewOptions.textContent = variants ? `${variants} variasi produk` : 'Belum ada variasi';
  };
  const showPreviewImage = source => {
    if (!previewImage) return;
    if (source) previewImage.src = source;
    else previewImage.removeAttribute('src');
    previewImage.hidden = !source;
    if (previewEmpty) previewEmpty.hidden = !!source;
  };
  editor.addEventListener('input', syncPreview);
  if (name && count) {
    const sync = () => { count.textContent = `${name.value.length} / 255 karakter`; };
    name.addEventListener('input', sync); sync();
  }
  editor.querySelectorAll('[data-variant-update="price"], [data-variant-update="compare_at_price"]').forEach(displayRupiah);
  editor.querySelectorAll('[data-variant-update]').forEach(input => {
    const sync = () => {
      const changed = input.value === '' || input.dataset.original === ''
        ? input.value !== input.dataset.original : Number(input.value) !== Number(input.dataset.original);
      const prefix = `variant_updates[${input.dataset.variantId}]`;
      if (changed) input.name = `${prefix}[${input.dataset.variantUpdate}]`;
      else input.removeAttribute('name');
      if (input.dataset.variantUpdate === 'quantity') {
        const original = input.parentElement.querySelector('[data-original-stock]');
        if (changed) original.name = `${prefix}[original_quantity]`;
        else original.removeAttribute('name');
      }
    };
    input.addEventListener('input', sync); sync();
  });
  const body = editor.querySelector('[data-initial-variants]');
  let renderRows;
  const attachColor = initProductColors(editor);
  editor.querySelectorAll('input[name="color"], [data-size-builder-color]').forEach(input => attachColor(input));
  const colorGroups = [...editor.querySelectorAll('.seller-edit-variants .seller-color-heading')].map((header, index) => {
    const button = header.querySelector('[data-toggle-color]');
    const rows = [];
    for (let row = header.nextElementSibling; row && !row.classList.contains('seller-color-heading'); row = row.nextElementSibling) rows.push(row);
    const toggle = open => { button.setAttribute('aria-expanded', String(open)); rows.forEach(row => { row.hidden = !open; }); };
    button.addEventListener('click', () => toggle(button.getAttribute('aria-expanded') !== 'true'));
    toggle(index === 0);
    return { rows, toggle };
  });
  const revealGroup = input => colorGroups.find(group => group.rows.includes(input.closest('.seller-existing-variant')))?.toggle(true);
  editor.addEventListener('invalid', event => revealGroup(event.target), true);
  const feedback = editor.querySelector('[data-variant-feedback]');
  const resetBulk = initBulkValues(editor, () => {
    syncPreview();
    syncChanges();
  });
  if (body) {
    const editableRows = () => [...body.querySelectorAll('tr[data-initial-row]')];
    const read = () => editableRows().map(row => Object.fromEntries(fields.map(key => [key, row.querySelector(`input[name$="[${key}]"]`).value])));
    editor.querySelectorAll('button[form="product-form"][type="submit"]').forEach(button => {
      button.addEventListener('click', () => {
        const draft = button.value === 'draft' || (button.name !== 'status' && editor.querySelector('select[name="status"]').value === 'draft');
        const rows = read();
        editableRows().forEach((row, index) => {
          const value = rows[index];
          const empty = ['color','size','price','compare_at_price','sku'].every(key => !value[key].trim()) && ['', '0'].includes(value.quantity);
          for (const key of ['size','price','quantity']) {
            const field = row.querySelector(`input[name$="[${key}]"]`);
            getDisplayField(field).required = !(draft && empty);
          }
        });
      });
    });
    const render = rows => {
      resetBulk();
      rows = [...rows].sort((a, b) => (a.color || '').localeCompare(b.color || '', 'id') || (a.size || '').localeCompare(b.size || '', 'id', { numeric: true }));
      body.replaceChildren(...rows.map((row, index) => {
        const tr = document.createElement('tr');
        tr.dataset.initialRow = '';
        for (const key of fields) {
          const td = document.createElement('td'), input = document.createElement('input');
          td.dataset.label = { color:'Warna', size:'Ukuran *', compare_at_price:'Harga normal', price:'Harga jual (Rp) *', quantity:'Stok (pcs) *', sku:'Kode varian (opsional)' }[key];
          input.setAttribute('form', 'product-form');
          input.name = `variants[${index}][${key}]`;
          input.value = row[key] ?? '';
          input.setAttribute('aria-label', `${{ color:'Warna', size:'Ukuran', compare_at_price:'Harga normal', price:'Harga jual', quantity:'Stok', sku:'Kode' }[key]} variasi ${index + 1}`);
          input.required = ['size', 'price', 'quantity'].includes(key);
          if (['price', 'compare_at_price', 'quantity'].includes(key)) { input.type = 'number'; input.min = '0'; input.max = key === 'quantity' ? '1000000' : '999999999'; input.step = '1'; }
          else input.maxLength = key === 'sku' ? 100 : 32;
          if (key === 'sku') input.placeholder = 'Otomatis';
          if (key === 'size') input.placeholder = '40 / One Size';
          td.append(input);
          if (key === 'color') { input.type = 'hidden'; td.className = 'seller-hidden-color'; }
          if (key === 'compare_at_price') input.placeholder = 'Opsional';
          if (key === 'price' || key === 'compare_at_price') displayRupiah(input);
          if (key === 'price') {
            const badge = document.createElement('small');
            badge.dataset.discount = '';
            td.append(badge);
          }
          tr.append(td);
        }
        const td = document.createElement('td'), remove = document.createElement('button');
        remove.type = 'button'; remove.className = 'text-button'; remove.dataset.removeVariant = '';
        remove.setAttribute('aria-label', `Hapus baris variasi ${index + 1}`); remove.textContent = 'Hapus';
        td.append(remove); tr.append(td); return tr;
      }));
      let lastColor;
      for (const row of editableRows()) {
        const color = row.querySelector('input[name$="[color]"]').value;
        if (color === lastColor) continue;
        lastColor = color;
        const heading = document.createElement('tr');
        heading.className = 'seller-color-heading';
        const cell = document.createElement('th'); cell.colSpan = 7;
        const label = document.createElement('strong'); label.textContent = color || 'Tanpa warna';
        cell.append(label); heading.append(cell); row.before(heading);
      }
      editor.querySelector('[data-pending-sizes]').hidden = rows.length === 0;
      feedback.textContent = '';
      syncPreview();
      syncChanges();
    };
    renderRows = render;
    const builder = editor.querySelector('.seller-size-builder');
    const builderColor = builder.querySelector('[data-size-builder-color]');
    const sizesInput = builder.querySelector('[data-size-builder-sizes]');
    const priceInput = builder.querySelector('[data-size-builder-price]');
    const stockInput = builder.querySelector('[data-size-builder-stock]');
    const builderPreview = builder.querySelector('[data-size-builder-preview]');
    const addGroup = builder.querySelector('[data-add-size-group]');
    formatPriceInput(priceInput);
    const updateBuilder = () => {
      const sizes = parseSizes(sizesInput.value);
      for (const button of builder.querySelectorAll('[data-size-preset]')) button.setAttribute('aria-pressed', String(sizes.includes(button.dataset.sizePreset)));
      builderPreview.textContent = sizes.length ? (builderColor.value || 'Tanpa warna') + ' · ' + sizes.join(', ') + ' · ' + sizes.length + ' ukuran' : 'Pilih ukuran di atas atau ketik ukuran lainnya.';
      addGroup.textContent = sizes.length ? 'Tambahkan ' + sizes.length + ' ukuran ke daftar' : 'Tambahkan ukuran ke daftar';
    };
    builder.addEventListener('input', updateBuilder);
    builder.addEventListener('keydown', event => { if (event.key === 'Enter' && event.target.matches('input')) { event.preventDefault(); addGroup.click(); } });
    builder.querySelectorAll('[data-size-preset]').forEach(button => button.addEventListener('click', () => {
      const sizes = parseSizes(sizesInput.value);
      sizesInput.value = sizes.includes(button.dataset.sizePreset) ? sizes.filter(size => size !== button.dataset.sizePreset).join(', ') : [...sizes, button.dataset.sizePreset].join(', ');
      sizesInput.dispatchEvent(new Event('input', { bubbles: true }));
    }));
    addGroup.addEventListener('click', () => {
      const sizes = parseSizes(sizesInput.value);
      const price = parseVariantPrice(priceInput.value);
      if (!sizes.length || sizes.some(size => size.length > 32)) { feedback.textContent = 'Isi ukuran, misalnya 40, 41, 42. Maksimal 32 karakter per ukuran.'; sizesInput.focus(); return; }
      if (price === null || price === '') { feedback.textContent = 'Isi harga jual untuk ukuran baru.'; priceInput.focus(); return; }
      if (stockInput.value === '' || !stockInput.reportValidity()) { feedback.textContent = 'Isi stok awal berupa angka 0–1.000.000.'; stockInput.focus(); return; }
      const rows = read();
      const existing = [...editor.querySelectorAll('.seller-existing-variant')].map(row => ({color: row.querySelector('[data-variant-color]').dataset.variantColor, size: row.querySelector('.seller-size').textContent}));
      const color = builderColor.value.trim();
      const duplicate = sizes.find(size => [...existing, ...rows].some(row => sameCombination(row, {color, size})));
      if (duplicate) { feedback.textContent = 'Ukuran ' + duplicate + ' untuk ' + (color || 'Tanpa warna') + ' sudah ada. Ubah baris yang tersedia.'; sizesInput.focus(); return; }
      if (existing.length + rows.length + sizes.length > 100) { feedback.textContent = 'Maksimal 100 kombinasi warna dan ukuran per produk.'; return; }
      render([...rows, ...sizes.map(size => ({color, size, price, quantity: stockInput.value, sku: ''}))]);
      sizesInput.value = ''; updateBuilder(); syncChanges();
      feedback.textContent = sizes.length + ' ukuran ' + (color || 'Tanpa warna') + ' ditambahkan ke daftar. Klik simpan produk untuk menyimpan.';
    });
    editor.querySelectorAll('[data-add-to-color]').forEach(button => button.addEventListener('click', () => {
      builder.open = true; builderColor.value = button.dataset.addToColor; builderColor.dispatchEvent(new Event('input', { bubbles: true }));
      sizesInput.focus(); builder.scrollIntoView({block:'center', behavior:'smooth'});
    }));
    form.addEventListener('submit', event => {
      if (!sizesInput.value.trim()) return;
      event.preventDefault(); builder.open = true; feedback.textContent = 'Klik Tambahkan ukuran ke daftar dulu, atau kosongkan isian Ukuran.'; addGroup.focus();
    });
    updateBuilder();
    body.addEventListener('click', event => {
      const remove = event.target.closest('[data-remove-variant]');
      if (!remove) return;
      const index = editableRows().indexOf(remove.closest('tr'));
      render(read().filter((_, i) => i !== index));
      (editableRows()[Math.min(index, editableRows().length - 1)]?.querySelector('input') || sizesInput).focus();
    });
    render(read());
  }
  const gallery = initProductGallery(editor, showPreviewImage, syncChanges, attachColor);
  syncPreview();
  const draft = productDraftStore(form);
  const discard = editor.querySelector('[data-discard-draft]');
  const reloadDraft = editor.querySelector('[data-reload-draft]');
  const feedbackBar = saveSummary.parentElement;
  const snapshot = () => ({ fields: draftFields(new FormData(form)), gallery: gallery.snapshot() });
  const initial = JSON.stringify(snapshot());
  let timer, revision = 0;
  let hasDraft = false;
  let saving = false;
  const report = (message, canDiscard = hasDraft) => {
    feedbackBar.hidden = !message;
    saveSummary.textContent = message;
    discard.hidden = !canDiscard || draft.conflict;
    reloadDraft.hidden = !draft.conflict;
  };
  const write = async () => {
    clearTimeout(timer);
    timer = null;
    const version = ++revision;
    const data = snapshot();
    const changed = JSON.stringify(data) !== initial;
    try {
      if (changed) await draft.save({ ...data, initial });
      else await draft.clear();
      if (version !== revision) return;
      hasDraft = changed;
      if (!saving) report(changed ? 'Draf tersinkron · Bisa dilanjutkan di perangkat lain' : '');
    } catch {
      if (version !== revision) return;
      hasDraft = changed;
      report(draft.conflict ? 'Draf berubah di perangkat lain.' : 'Belum tersinkron. Coba lagi saat koneksi pulih.');
    }
  };
  function restore(data) {
    const values = data.fields;
    if (body) {
      const rows = [];
      for (const [key, value] of Object.entries(values)) {
        const match = /^variants\[(\d+)\]\[(\w+)\]$/.exec(key);
        if (!match || !fields.includes(match[2])) continue;
        rows[match[1]] ??= {};
        rows[match[1]][match[2]] = value;
      }
      if (rows.length) renderRows(rows);
    }
    for (const input of form.elements) {
      if (input.type === 'checkbox') {
        input.checked = values[input.name] === input.value;
      } else if (input.dataset.variantUpdate) {
        const key = `variant_updates[${input.dataset.variantId}][${input.dataset.variantUpdate}]`;
        if (!Object.hasOwn(values, key)) continue;
        const field = getDisplayField(input);
        field.value = values[key];
        field.dispatchEvent(new Event('input'));
        if (input.dataset.variantUpdate === 'quantity') {
          input.parentElement.querySelector('[data-original-stock]').value =
            values[`variant_updates[${input.dataset.variantId}][original_quantity]`];
        }
      } else if (input.type !== 'hidden' && input.type !== 'file' && Object.hasOwn(values, input.name)) {
        input.value = values[input.name];
      }
    }
    for (const input of editor.querySelectorAll('[data-size-builder-color]')) {
      if (Object.hasOwn(values, input.name)) { input.value = values[input.name]; input.dispatchEvent(new Event('input', { bubbles: true })); }
    }
    gallery.restore(data.gallery);
    name.dispatchEvent(new Event('input'));
    syncPublication();
    syncPreview();
  }
  editor.inert = true;
  const ready = draft.load().then(data => {
    if (!data) return;
    hasDraft = true;
    if (data.initial !== initial) {
      report('Data produk berubah. Draf lama masih tersedia di browser ini.');
      return;
    }
    restore(data);
    report(data.conflict ? 'Draf berubah di perangkat lain.' :
      data.offline ? 'Draf lokal dipulihkan. Belum tersinkron.' : 'Draf dipulihkan · Tersinkron');
  }).catch(() => report('Draf lokal tidak dapat dibuka.')).finally(() => {
    editor.inert = false;
    trackChanges = immediate => {
      if (saving) return;
      clearTimeout(timer);
      revision++;
      report('Menyimpan draf…');
      if (immediate) write();
      else timer = setTimeout(write, 500);
    };
  });
  document.addEventListener('visibilitychange', () => {
    if (document.hidden && timer) write();
  });
  window.addEventListener('pagehide', () => { if (timer) write(); });
  window.addEventListener('online', () => { if (hasDraft && !draft.conflict && !saving) write(); });
  reloadDraft.addEventListener('click', async () => {
    try {
      await window.openAdminConfirm({
        title: 'Muat draf terbaru?',
        message: 'Perubahan yang belum tersinkron di perangkat ini akan diganti dengan draf dari server.',
        confirmLabel: 'Muat draf',
        triggerEl: reloadDraft,
      });
      clearTimeout(timer);
      await draft.forget();
      window.location.reload();
    } catch {
      return;
    }
  });
  discard.addEventListener('click', async () => {
    try {
      await window.openAdminConfirm({
        title: 'Buang draf?',
        message: 'Isian dan foto yang belum disimpan akan dihapus dari semua perangkat.',
        confirmLabel: 'Buang draf',
        triggerEl: discard,
      });
    } catch {
      return;
    }
    clearTimeout(timer);
    try {
      await draft.clear();
      window.location.reload();
    } catch {
      report(draft.conflict ? 'Draf berubah di perangkat lain.' : 'Draf gagal dihapus. Coba lagi.');
    }
  });
  const errors = editor.querySelector('[data-product-errors]');
  const saveError = editor.querySelector('[data-save-error]');
  editor.addEventListener('input', () => { saveError.hidden = true; });
  function showErrors(messages) {
    editor.querySelectorAll('.seller-field-error').forEach(note => note.remove());
    editor.querySelectorAll('[aria-invalid="true"]').forEach(input => {
      input.removeAttribute('aria-invalid');
      input.removeAttribute('aria-describedby');
    });
    let first;
    for (const [key, reasons] of Object.entries(messages)) {
      const name = key.replace(/\.([^.]+)/g, '[$1]');
      let input = form.elements.namedItem(name);
      if (input?.type === 'hidden') input = getDisplayField(input);
      if (!input && key === 'slug') input = form.elements.namedItem('name');
      if (!input && /^(images|photo_colors|primary_photo|remove_images)/.test(key)) {
        input = editor.querySelector('[data-product-images]');
      }
      if (!input?.closest || !input.closest('.seller-section')) continue;
      const details = input.closest('details');
      if (details) details.open = true;
      const note = document.createElement('small');
      note.className = 'seller-field-error';
      note.id = 'product-error-' + key.replaceAll('.', '-');
      note.textContent = reasons[0];
      revealGroup(input);
      input.setAttribute('aria-invalid', 'true');
      if (input.type === 'file') {
        const feedback = editor.querySelector('[data-image-feedback]');
        feedback.id = note.id;
        feedback.textContent = reasons[0];
      } else if (input.parentElement?.classList.contains('seller-amount')) {
        input.parentElement.after(note);
      } else {
        input.after(note);
      }
      input.setAttribute('aria-describedby', note.id);
      input.addEventListener('input', () => {
        input.removeAttribute('aria-invalid');
        input.removeAttribute('aria-describedby');
        note.remove();
      }, { once: true });
      first ??= input;
    }
    if (first) {
      first.focus({ preventScroll: true });
      first.scrollIntoView({ block: 'center' });
    }
  }
  if (errors) showErrors(JSON.parse(errors.dataset.productErrors));

  // Keep the original File objects and crop previews in the editor on failed saves.
  form.addEventListener('submit', async event => {
    if (event.defaultPrevented) return;
    event.preventDefault();
    if (saving) return;
    saving = true;
    await ready;
    if (timer) await write();
    await draft.pending;
    if (draft.conflict) {
      report('Draf berubah di perangkat lain. Muat draf terbaru sebelum menyimpan.');
      saving = false;
      return;
    }
    const data = new FormData(form);
    if (draft.version) data.set('draft_version', draft.version);
    save.disabled = true;
    save.textContent = 'Menyimpan…';
    saveError.hidden = true;
    feedbackBar.hidden = true;
    editor.querySelector('.admin-columns').inert = true;
    try {
      const response = await fetch(form.action, {
        method: 'POST',
        body: data,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      });
      if (response.status === 422) {
        const { errors: messages } = await response.json();
        saveError.textContent = Object.values(messages).flat()[0] || 'Periksa kembali data produk.';
        saveError.hidden = false;
        editor.querySelector('.admin-columns').inert = false;
        showErrors(messages);
        return;
      }
      if (response.status === 419) {
        saveError.textContent = 'Sesi berakhir. Masuk lagi di tab lain, lalu coba simpan kembali.';
      } else if (response.status === 413) {
        saveError.textContent = 'Ukuran total foto terlalu besar. Kurangi ukuran foto lalu coba lagi.';
      } else if (response.ok) {
        const { redirect } = await response.json();
        if (!redirect?.startsWith('/admin/products/')) throw new Error();
        clearTimeout(timer);
        await draft.forget().catch(() => {});
        window.location.assign(redirect);
        return;
      } else {
        throw new Error();
      }
      saveError.hidden = false;
    } catch {
      saveError.textContent = 'Penyimpanan belum terkonfirmasi. Periksa koneksi dan coba lagi. Foto tetap ada di formulir.';
      saveError.hidden = false;
    } finally {
      saving = false;
      if (!saveError.hidden && hasDraft) report('Draf tetap tersedia');
      save.disabled = false;
      editor.querySelector('.admin-columns').inert = false;
      syncPublication();
    }
  });
}
