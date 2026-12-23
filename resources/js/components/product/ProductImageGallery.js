/**
 * Reusable Product Image Gallery component (data-source independent).
 */
export function createProductImageGallery(product, options = {}) {
  const {
    createImage = null,
    onZoom = null,
  } = options;

  const wrapper = document.createElement('div');
  wrapper.className = 'detail-media-col';

  const gallery = document.createElement('div');
  gallery.className = 'detail-gallery' + (product.soldOut ? ' is-sold-out' : '');

  if (product.soldOut) {
    const soldBadge = document.createElement('span');
    soldBadge.className = 'detail-sold-badge';
    soldBadge.innerHTML = 'STOK<br>HABIS';
    gallery.append(soldBadge);
  } else if (product.discount) {
    const saleBadge = document.createElement('span');
    saleBadge.className = 'detail-sale-pill';
    saleBadge.textContent = product.discount;
    gallery.append(saleBadge);
  }

  const hasPhoto = Boolean(product.imageUrl || product.image || product.storefrontImage?.src);
  const mainEl = typeof createImage === 'function' ? createImage(product, 'detail') : null;
  if (mainEl) {
    if (mainEl.tagName === 'IMG') {
      mainEl.classList.add('detail-main-image');
      mainEl.loading = 'eager';
      mainEl.fetchPriority = 'high';
    }
    gallery.append(mainEl);
  }

  const thumbs = document.createElement('div');
  thumbs.className = 'detail-thumbnails';
  thumbs.setAttribute('role', 'group');
  thumbs.setAttribute('aria-label', 'Foto produk');

  const frontBtn = document.createElement('button');
  frontBtn.type = 'button';
  frontBtn.dataset.galleryView = 'front';
  frontBtn.setAttribute('aria-pressed', 'true');
  frontBtn.setAttribute('aria-label', 'Tampilan utama ' + product.name);
  const frontThumb = typeof createImage === 'function' ? createImage({ ...product, name: '' }, 'thumbnail') : null;
  if (frontThumb) frontBtn.append(frontThumb);
  thumbs.append(frontBtn);

  if (hasPhoto) {
    const zoomBtn = document.createElement('button');
    zoomBtn.type = 'button';
    zoomBtn.dataset.galleryView = 'zoom';
    zoomBtn.setAttribute('aria-label', 'Perbesar foto ' + product.name);
    const zoomThumb = typeof createImage === 'function' ? createImage({ ...product, name: '' }, 'thumbnail') : null;
    if (zoomThumb) zoomBtn.append(zoomThumb);
    thumbs.append(zoomBtn);

    frontBtn.addEventListener('click', () => {
      frontBtn.setAttribute('aria-pressed', 'true');
      zoomBtn.setAttribute('aria-pressed', 'false');
    });

    zoomBtn.addEventListener('click', () => {
      onZoom?.(product, zoomBtn);
    });
  }

  const caption = document.createElement('p');
  caption.className = 'muted gallery-caption';
  caption.textContent = product.colorOptions?.[0]?.name || product.name;

  wrapper.append(gallery, thumbs, caption);

  return {
    element: wrapper,
    setCaption(text) {
      caption.textContent = text || product.name;
    },
  };
}
