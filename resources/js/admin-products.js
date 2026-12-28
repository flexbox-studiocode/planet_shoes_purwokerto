import { formatDigits } from './rupiah-input.js';

const fields = ['size', 'color', 'price', 'quantity', 'sku'];
const keyFor = row => JSON.stringify([row.size.trim().toLowerCase(), row.color.trim().toLowerCase()]);

export function buildVariantMatrix(colors, sizes, previous = []) {
  const parse = value => [...new Map(String(value).split(/[,\n]/).map(x => x.trim()).filter(Boolean).map(x => [x.toLowerCase(), x])).values()];
  const colorValues = parse(colors), sizeValues = parse(sizes);
  if (!sizeValues.length) throw new Error('Isi ukuran terlebih dahulu, misalnya 39, 40, 41 atau One Size.');
  if ([...colorValues, ...sizeValues].some(x => x.length > 32)) throw new Error('Nama warna dan ukuran maksimal 32 karakter.');
  const choices = colorValues.length ? colorValues : [''];
  if (choices.length * sizeValues.length > 100) throw new Error('Maksimal 100 kombinasi. Kurangi jumlah warna atau ukuran.');
  const saved = new Map(previous.map(row => [keyFor(row), row]));
  return choices.flatMap(color => sizeValues.map(size => {
    const row = { color, size, price: '', quantity: '0', sku: '' };
    return { ...row, ...saved.get(keyFor(row)), color, size };
  }));
}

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

function displayRupiah(raw) {
  if (raw.value && !Number.isInteger(Number(raw.value))) return;
  const input = document.createElement('input');
  input.type = 'text';
  input.inputMode = 'numeric';
  input.required = raw.required;
  input.setAttribute('form', 'product-form');
  input.setAttribute('aria-label', raw.getAttribute('aria-label'));
  input.className = raw.className;
  input.dataset.priceDisplay = '';
  raw.type = 'hidden';
  raw.removeAttribute('aria-label');
  raw.before(input);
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
  const stock = panel.querySelector('[data-bulk-stock]');
  const message = panel.querySelector('[data-bulk-message]');
  const undo = panel.querySelector('[data-undo-variants]');
  const help = message.textContent;
  let changes = [];
  formatPriceInput(price);
  const pending = () => price.value !== '' || Boolean(stock?.value || stock?.validity.badInput);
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
      const field = input.type === 'hidden' ? input.previousElementSibling : input;
      field.classList.add('seller-bulk-change');
    }
  };
  const apply = (input, value) => {
    input.value = value;
    input.dispatchEvent(new Event('input'));
    if (input.type === 'hidden') {
      input.previousElementSibling.value = value === '' ? '' : formatDigits(Number(value));
      input.previousElementSibling.setCustomValidity('');
    }
  };
  editor.addEventListener('input', event => {
    const field = event.target;
    if (!changes.length || !field.closest('#product-variants') || panel.contains(field)) return;
    const raw = field.hasAttribute('data-price-display') ? field.nextElementSibling : field;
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
    if (!price.reportValidity() || (stock && !stock.reportValidity())) return;
    const values = { price: price.value.replaceAll('.', ''), quantity: stock?.value ?? '' };
    const keys = Object.keys(values).filter(key => values[key] !== '');
    if (!keys.length) {
      message.textContent = 'Isi harga atau stok terlebih dahulu.';
      price.focus();
      return;
    }
    const rows = editor.querySelectorAll('[data-initial-variants] tr, [data-active-variant]');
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
      if (stock) stock.value = '';
      return;
    }
    changes = next;
    markChanges();
    syncPreview();
    undo.hidden = false;
    const label = keys.length === 2 ? 'Harga dan stok' : keys[0] === 'price' ? 'Harga' : 'Stok';
    const changedRows = new Set(changes.map(({ input }) => input.closest('tr'))).size;
    message.textContent = `${label} diubah pada ${changedRows} variasi.`;
    price.value = '';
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
  const rows = [...editor.querySelectorAll('[data-initial-variants] tr, [data-active-variant]')];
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
  let total = 0;
  for (const row of rows) {
    const price = row.querySelector('[data-variant-update="price"], input[name$="[price]"]');
    const stock = row.querySelector('[data-variant-update="quantity"], input[name$="[quantity]"]');
    if (price?.value && Number.isFinite(Number(price.value))) prices.push(Number(price.value));
    total += Number(stock?.value ?? row.querySelector('[data-stock-value]')?.dataset.stockValue ?? 0);
  }
  const format = number => number.toLocaleString('id-ID');
  const low = Math.min(...prices);
  const high = Math.max(...prices);
  const range = prices.length ? `Rp${format(low)}` : '—';
  editor.querySelector('[data-price-range]').textContent = low === high || !prices.length
    ? range : `${range} – Rp${format(high)}`;
  editor.querySelector('[data-stock-total]').textContent = `${format(total)} pcs`;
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
    if (save) save.textContent = label;
    if (hint) hint.textContent = description;
  };
  const form = editor.querySelector('#product-form');
  let initial;
  const snapshot = () => new URLSearchParams(new FormData(form)).toString();
  const syncChanges = () => {
    if (initial === undefined) return;
    const dirty = snapshot() !== initial;
    saveSummary.textContent = dirty ? 'Perubahan belum disimpan' : '';
    saveSummary.hidden = !dirty;
  };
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
    if (previewOptions) previewOptions.textContent = variants ? `${variants} variasi produk` : 'Isi variasi untuk melihat pilihan produk.';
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
  editor.querySelectorAll('[data-variant-update="price"]').forEach(input => {
    displayRupiah(input);
    const detailPrice = input.closest('tr').querySelector('input[data-rupiah-display="price"]');
    if (!detailPrice) return;
    input.addEventListener('input', () => {
      detailPrice.value = input.value === '' ? '' : String(Number(input.value));
      detailPrice.dispatchEvent(new Event('input'));
    });
  });
  editor.querySelectorAll('[data-variant-update]').forEach(input => {
    const sync = () => {
      const changed = input.value === '' || Number(input.value) !== Number(input.dataset.original);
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
  const feedback = editor.querySelector('[data-variant-feedback]');
  const resetBulk = initBulkValues(editor, () => {
    syncPreview();
    syncChanges();
  });
  if (body) {
    const read = () => [...body.rows].map(row => Object.fromEntries(fields.map(key => [key, row.querySelector(`input[name$="[${key}]"]`).value])));
    editor.querySelectorAll('button[form="product-form"][type="submit"]').forEach(button => {
      button.addEventListener('click', () => {
        const draft = button.value === 'draft' || (button.name !== 'status' && editor.querySelector('select[name="status"]').value === 'draft');
        const rows = read();
        [...body.rows].forEach((row, index) => {
          const value = rows[index];
          const empty = ['color','size','price','sku'].every(key => !value[key].trim()) && ['', '0'].includes(value.quantity);
          for (const key of ['size','price','quantity']) {
            const field = row.querySelector(`input[name$="[${key}]"]`);
            (field.type === 'hidden' ? field.previousElementSibling : field).required = !(draft && empty);
          }
        });
      });
    });
    const render = rows => {
      resetBulk();
      body.replaceChildren(...rows.map((row, index) => {
        const tr = document.createElement('tr');
        for (const key of fields) {
          const td = document.createElement('td'), input = document.createElement('input');
          td.dataset.label = { color:'Warna', size:'Ukuran *', price:'Harga jual (Rp) *', quantity:'Stok (pcs) *', sku:'Kode varian (opsional)' }[key];
          input.setAttribute('form', 'product-form');
          input.name = `variants[${index}][${key}]`;
          input.value = row[key] ?? '';
          input.setAttribute('aria-label', `${{ color:'Warna', size:'Ukuran', price:'Harga', quantity:'Stok', sku:'Kode' }[key]} variasi ${index + 1}`);
          input.required = ['size', 'price', 'quantity'].includes(key);
          if (['price', 'quantity'].includes(key)) { input.type = 'number'; input.min = '0'; input.max = key === 'price' ? '999999999' : '1000000'; input.step = '1'; }
          else input.maxLength = key === 'sku' ? 100 : 32;
          if (key === 'sku') input.placeholder = 'Otomatis';
          if (key === 'size') input.placeholder = '40 / One Size';
          td.append(input);
          if (key === 'price') displayRupiah(input);
          tr.append(td);
        }
        const td = document.createElement('td'), remove = document.createElement('button');
        remove.type = 'button'; remove.className = 'text-button'; remove.dataset.removeVariant = '';
        remove.setAttribute('aria-label', `Hapus baris variasi ${index + 1}`); remove.textContent = '×'; remove.disabled = rows.length === 1;
        td.append(remove); tr.append(td); return tr;
      }));
      feedback.textContent = '';
      syncPreview();
      syncChanges();
    };
    editor.querySelector('[data-build-variants]').addEventListener('click', () => {
      try {
        const previous = read();
        const generated = buildVariantMatrix(editor.querySelector('[data-variant-colors]').value, editor.querySelector('[data-variant-sizes]').value, previous);
        const keys = new Set(generated.map(keyFor));
        const retained = previous.filter(row => !keys.has(keyFor(row)) &&
          (row.size || row.color || row.price || row.sku || Number(row.quantity)));
        const rows = [...generated, ...retained];
        if (rows.length > 100) throw new Error('Maksimal 100 variasi. Kurangi jumlah ukuran atau warna.');
        render(rows);
        editor.querySelector('.seller-variation-builder').open = false;
        feedback.textContent = rows.length === 1 ? 'Isi harga dan stok untuk ukuran ini.' : '';
        editor.querySelector(rows.length > 1 ? '[data-bulk-price]' : '[data-price-display], [name$="[price]"]')?.focus();
      }
      catch (error) { feedback.textContent = error.message; }
    });
    editor.querySelector('[data-add-variant]').addEventListener('click', () => {
      const rows = read();
      if (rows.length >= 100) { feedback.textContent = 'Maksimal 100 variasi.'; return; }
      render([...rows, { color:'', size:'', price:'', quantity:'0', sku:'' }]);
      body.lastElementChild.querySelector('input[name$="[size]"]').focus();
    });
    body.addEventListener('click', event => {
      const remove = event.target.closest('[data-remove-variant]');
      if (!remove || body.rows.length <= 1) return;
      const index = [...body.rows].indexOf(remove.closest('tr'));
      render(read().filter((_, i) => i !== index));
      body.rows[Math.min(index, body.rows.length - 1)].querySelector('input').focus();
    });
    render(read());
  }
  const upload = editor.querySelector('[data-product-images]');
  if (upload) {
    const previews = editor.querySelector('[data-product-image-previews]'), message = editor.querySelector('[data-image-feedback]');
    let selected = [], urls = [];
    const sync = () => {
      const transfer = new DataTransfer(); selected.forEach(file => transfer.items.add(file)); upload.files = transfer.files;
      urls.forEach(url => URL.revokeObjectURL(url)); urls = [];
      previews.replaceChildren(...selected.map((file, index) => {
        const figure = document.createElement('figure'), image = document.createElement('img'), caption = document.createElement('figcaption'), remove = document.createElement('button');
        const url = URL.createObjectURL(file); urls.push(url); image.src = url; image.alt = `Foto produk ${index + 1}`;
        caption.textContent = index === 0 ? 'Foto utama' : `Foto ${index + 1}`;
        remove.type = 'button'; remove.textContent = '×'; remove.setAttribute('aria-label', `Hapus foto ${index + 1}`);
        remove.addEventListener('click', () => { selected.splice(index, 1); sync(); message.textContent = `${selected.length} foto dipilih.`; });
        figure.append(image, caption, remove); return figure;
      }));
      showPreviewImage(urls[0] || previewImage?.dataset.savedImage || '');
      syncChanges();
    };
    upload.addEventListener('change', () => {
      const files = [...upload.files];
      const next = [...new Map([...selected, ...files].map(file => [`${file.name}:${file.size}:${file.lastModified}`, file])).values()];
      if (next.length > 9 || next.some(file => file.size > 2 * 1024 * 1024 || !['image/jpeg','image/png','image/webp'].includes(file.type))) {
        message.textContent = 'Pilihan terakhir tidak ditambahkan. Maksimal 9 foto JPG/PNG/WebP, masing-masing 2 MB.'; sync(); return;
      }
      selected = next; sync(); message.textContent = `${selected.length} foto dipilih. Foto pertama menjadi foto utama.`;
    });
    window.addEventListener('pagehide', () => urls.forEach(url => URL.revokeObjectURL(url)));
  }
  syncPreview();
  initial = snapshot();
  syncChanges();
}
