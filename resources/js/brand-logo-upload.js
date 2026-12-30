// Brand logo upload: client-side preview + filename feedback.
// Server-side validation (signature, size, decodability) is authoritative.
export function initBrandLogoUpload(root = document) {
  const containers = [...root.querySelectorAll('[data-logo-upload]')];
  if (!containers.length) return;

  const MAX_BYTES = 2048 * 1024;
  const ALLOWED = ['image/png', 'image/jpeg', 'image/webp'];

  for (const container of containers) {
    const input = container.querySelector('[data-logo-input]');
    const preview = container.querySelector('[data-logo-preview]');
    const filename = container.querySelector('[data-logo-filename]');
    const dropdownMark = container.querySelector('[data-logo-dropdown-mark]');
    const dropdownName = container.querySelector('[data-logo-dropdown-name]');
    const nameInput = container.closest('form')?.querySelector('#field-name');
    if (!input) continue;

    if (nameInput && dropdownName) {
      nameInput.addEventListener('input', () => {
        dropdownName.textContent = nameInput.value.trim() || 'Nama Brand';
      });
    }

    let objectUrl = null;

    input.addEventListener('change', () => {
      const file = input.files?.[0];
      if (!file) return;

      if (!ALLOWED.includes(file.type)) {
        showError(container, 'Format harus PNG, JPG, atau WebP.');
        input.value = '';
        return;
      }

      if (file.size > MAX_BYTES) {
        showError(container, 'Ukuran logo maksimal 2 MB.');
        input.value = '';
        return;
      }

      clearError(container);

      if (filename) {
        filename.hidden = false;
        filename.textContent = `File terpilih: ${file.name}`;
      }

      if (objectUrl) URL.revokeObjectURL(objectUrl);
      objectUrl = URL.createObjectURL(file);

      if (preview) {
        const img = preview.querySelector('[data-logo-img]');
        const box = preview.querySelector('.admin-logo-box');
        box?.classList.remove('admin-logo-box--fallback', 'is-cropped');
        if (img) {
          img.src = objectUrl;
          img.classList.remove('is-cropped', 'is-inverted');
        } else if (box) {
          const fresh = document.createElement('img');
          fresh.src = objectUrl;
          fresh.alt = 'Pratinjau logo';
          fresh.dataset.logoImg = '';
          box.replaceChildren(fresh);
        }
      }

      if (dropdownMark) {
        dropdownMark.classList.add('is-logo');
        dropdownMark.classList.remove('is-cropped');
        const ddImg = dropdownMark.querySelector('[data-logo-dropdown-img]');
        if (ddImg) {
          ddImg.src = objectUrl;
          ddImg.classList.remove('is-cropped', 'is-inverted');
        } else {
          const fresh = document.createElement('img');
          fresh.src = objectUrl;
          fresh.alt = '';
          fresh.dataset.logoDropdownImg = '';
          dropdownMark.replaceChildren(fresh);
        }
      }
    });
  }
}

function showError(container, message) {
  let el = container.querySelector('[data-logo-client-error]');
  if (!el) {
    el = document.createElement('p');
    el.className = 'form-error';
    el.setAttribute('role', 'alert');
    el.dataset.logoClientError = '';
    container.append(el);
  }
  el.textContent = message;
}

function clearError(container) {
  container.querySelector('[data-logo-client-error]')?.remove();
}
