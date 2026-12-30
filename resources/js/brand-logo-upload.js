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
    if (!input) continue;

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

      if (preview) {
        const img = preview.querySelector('[data-logo-img]');
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = URL.createObjectURL(file);
        if (img) {
          img.src = objectUrl;
        } else {
          const box = preview.querySelector('.admin-logo-box');
          if (box) {
            const fresh = document.createElement('img');
            fresh.src = objectUrl;
            fresh.alt = 'Pratinjau logo';
            fresh.dataset.logoImg = '';
            box.replaceChildren(fresh);
            box.classList.remove('admin-logo-box--fallback');
          }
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
