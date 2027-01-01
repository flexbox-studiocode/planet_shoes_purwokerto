export function normalizeHex(value) {
  const code = value.trim().replace(/^#/, '');
  if (!/^(?:[a-f0-9]{3}|[a-f0-9]{6})$/i.test(code)) return '';
  return '#' + (code.length === 3 ? [...code].map(char => char + char).join('') : code).toUpperCase();
}

function isLightHex(hex) {
  if (!hex || hex.length !== 7) return false;
  const r = parseInt(hex.slice(1, 3), 16);
  const g = parseInt(hex.slice(3, 5), 16);
  const b = parseInt(hex.slice(5, 7), 16);
  return (0.299 * r + 0.587 * g + 0.114 * b) > 186;
}

export function initProductColors(editor) {
  const dialog = editor.querySelector('.seller-palette');
  const palette = JSON.parse(dialog.dataset.palette);
  const options = dialog.querySelector('.seller-palette-options');
  const picker = dialog.querySelector('input[type="color"]');
  const code = dialog.querySelector('input[type="text"]');
  const error = dialog.querySelector('[role="alert"]');
  const apply = dialog.querySelector('[data-color-apply]');
  const caption = dialog.querySelector('[data-color-caption]');
  const getHex = name => normalizeHex(name) || Object.entries(palette)
    .find(([label]) => label.toLowerCase() === name.toLowerCase())?.[1] || '';
  let target, selected;

  function renderCaption(value, fallback = 'Belum ada warna dipilih') {
    caption.replaceChildren();
    if (!value) {
      caption.textContent = fallback;
      caption.classList.remove('has-color');
      return;
    }
    const hex = getHex(value);
    const chipDot = document.createElement('span');
    chipDot.className = 'seller-color-dot';
    chipDot.style.setProperty('--swatch', hex || 'transparent');
    const chipText = document.createElement('span');
    chipText.textContent = hex && value.toLowerCase() !== hex.toLowerCase()
      ? `${value} · ${hex}`
      : value;
    caption.append(chipDot, chipText);
    caption.classList.add('has-color');
  }

  function choose(value) {
    selected = value;
    renderCaption(value, 'Belum ada warna dipilih');
    const hex = getHex(value);
    code.value = hex.toUpperCase();
    picker.value = hex || '#1769c2';
    error.hidden = true;
    for (const button of options.children) {
      button.setAttribute('aria-pressed', String(button.dataset.name === value));
    }
  }
  function commit(value) {
    target.value = value;
    target.dispatchEvent(new Event('input', { bubbles: true }));
    dialog.close();
  }
  function showOptions(names) {
    options.replaceChildren();
    for (const name of names) {
      const button = document.createElement('button');
      button.type = 'button';
      button.dataset.name = name;
      button.title = name;
      button.setAttribute('aria-label', name);
      const hex = getHex(name);
      button.className = hex ? 'seller-color-dot' : 'seller-color-name';
      if (hex) {
        button.style.setProperty('--swatch', hex);
        if (isLightHex(hex)) button.dataset.light = 'true';
      } else {
        button.textContent = name;
      }
      button.addEventListener('click', () => choose(name));
      options.append(button);
    }
  }
  picker.addEventListener('input', () => choose(picker.value.toUpperCase()));
  code.addEventListener('input', () => {
    selected = normalizeHex(code.value);
    renderCaption(selected, 'Masukkan 3 atau 6 digit kode HEX');
    if (selected) picker.value = selected;
    for (const button of options.children) button.setAttribute('aria-pressed', 'false');
    error.hidden = true;
  });
  apply.addEventListener('click', () => {
    if (selected) return commit(selected);
    error.textContent = 'Pilih warna atau masukkan kode HEX, misalnya #1769C2.';
    error.hidden = false;
    code.focus();
  });
  code.addEventListener('keydown', event => {
    if (event.key === 'Enter') {
      event.preventDefault();
      apply.click();
    }
  });
  dialog.querySelector('[data-color-clear]').addEventListener('click', () => commit(''));
  dialog.querySelectorAll('[data-color-cancel]').forEach(btn => {
    btn.addEventListener('click', () => dialog.close());
  });
  dialog.addEventListener('click', event => {
    if (event.target === dialog) dialog.close();
  });

  return (input, photoColors = null) => {
    photoColors = typeof photoColors === 'function' ? photoColors : null;
    if (input.dataset.colorReady) return;
    input.dataset.colorReady = '1';
    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'seller-color-trigger';
    trigger.setAttribute('aria-haspopup', 'dialog');
    const dot = document.createElement('span');
    dot.className = 'seller-color-dot';
    const text = document.createElement('span');
    text.className = 'seller-color-trigger-label';
    const label = input.getAttribute('aria-label') || 'Warna';
    const refresh = () => {
      const value = input.value.trim();
      const hex = getHex(value);
      dot.style.setProperty('--swatch', hex || 'transparent');
      dot.classList.toggle('is-empty', !hex);
      trigger.setAttribute('aria-label', label + (value ? ' ' + value : ''));
      trigger.title = value || (photoColors ? 'Umum' : 'Pilih warna');
      text.textContent = value || (photoColors ? 'Umum' : 'Pilih warna');
      trigger.replaceChildren(dot, text);
    };
    trigger.addEventListener('click', () => {
      target = input;
      dialog.querySelector('h2').textContent = photoColors ? 'Warna foto' : 'Pilih warna';
      dialog.querySelector('label').hidden = Boolean(photoColors);
      dialog.querySelector('[data-color-clear]').textContent = photoColors ? 'Umum' : 'Tanpa warna';
      const names = photoColors ? photoColors() : Object.keys(palette);
      caption.hidden = names.length === 0;
      options.hidden = names.length === 0;
      showOptions(names);
      dialog.querySelector('[data-color-hint]').hidden = !photoColors || names.length > 0;
      apply.hidden = Boolean(photoColors) && names.length === 0;
      choose(photoColors && !names.includes(input.value) ? '' : input.value.trim());
      dialog.showModal();
    });
    input.type = 'hidden';
    input.before(trigger);
    input.addEventListener('input', refresh);
    refresh();
  };
}
