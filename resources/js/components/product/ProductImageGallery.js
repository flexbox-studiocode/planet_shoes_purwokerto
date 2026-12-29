/**
 * Reusable Product Image Gallery component (data-source independent).
 * Supports single-photo fallback and multi-photo sliding carousel with arrows,
 * swipe/drag, scrollable thumbnails, mobile dot indicators, keyboard nav, and zoom.
 */
const CHEVRON_LEFT = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>';
const CHEVRON_RIGHT = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>';
const ZOOM_ICON = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 3 21 3 21 9"></polyline><polyline points="9 21 3 21 3 15"></polyline><line x1="21" y1="3" x2="14" y2="10"></line><line x1="3" y1="21" x2="10" y2="14"></line></svg>';

function resolveGallerySlides(product) {
  const fromList = Array.isArray(product?.storefrontImages)
    ? product.storefrontImages.filter(item => item && (item.src || item.original || item.thumbnail))
    : [];
  if (fromList.length > 0) return fromList;

  if (product?.storefrontImage?.src || product?.storefrontImage?.original) {
    return [{
      ...product.storefrontImage,
      alt: product.storefrontImage.alt || product.name || '',
      isPrimary: true,
    }];
  }

  const singleUrl = product?.imageUrl || '';
  if (singleUrl) {
    return [{
      src: singleUrl,
      thumbnail: singleUrl,
      original: singleUrl,
      srcset: '',
      alt: product?.name || '',
      isPrimary: true,
    }];
  }

  if (product?.image) {
    return [{
      src: '',
      thumbnail: '',
      original: '',
      srcset: '',
      alt: product?.name || '',
      isPrimary: true,
      legacyAsset: product.image,
    }];
  }

  return [];
}

export function createProductImageGallery(product, options = {}) {
  const {
    createImage = null,
    onZoom = null,
  } = options;

  const slides = resolveGallerySlides(product);
  const hasPhoto = slides.length > 0;
  const isMulti = slides.length > 1;
  let activeIndex = 0;
  let colorCaption = product.colorOptions?.[0]?.name || '';

  const slideProduct = slide => ({
    ...product,
    name: slide?.alt || product.name,
    imageUrl: slide?.src || slide?.original || (slide?.legacyAsset ? '' : (product.imageUrl || '')),
    image: slide?.legacyAsset || product.image || '',
    storefrontImage: slide ? {
      src: slide.src || slide.original || '',
      thumbnail: slide.thumbnail || slide.src || slide.original || '',
      original: slide.original || slide.src || '',
      srcset: slide.srcset || '',
      width: slide.width ?? product.storefrontImage?.width ?? null,
      height: slide.height ?? product.storefrontImage?.height ?? null,
      alt: slide.alt || product.name || '',
    } : null,
  });

  const wrapper = document.createElement('div');
  wrapper.className = 'detail-media-col';

  const gallery = document.createElement('div');
  gallery.className = 'detail-gallery' + (product.soldOut ? ' is-sold-out' : '') + (isMulti ? ' is-carousel' : '');

  if (isMulti) {
    gallery.tabIndex = 0;
    gallery.setAttribute('role', 'region');
    gallery.setAttribute('aria-roledescription', 'carousel');
    gallery.setAttribute('aria-label', 'Galeri foto ' + product.name);
  }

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

  const track = document.createElement('div');
  track.className = 'detail-gallery-track';

  if (hasPhoto) {
    slides.forEach((slide, idx) => {
      const slideWrap = document.createElement('div');
      slideWrap.className = 'detail-gallery-slide';
      if (isMulti) {
        slideWrap.setAttribute('role', 'group');
        slideWrap.setAttribute('aria-roledescription', 'slide');
        slideWrap.setAttribute('aria-label', `${idx + 1} dari ${slides.length}: ${slide.alt || product.name}`);
      }
      const mainEl = typeof createImage === 'function' ? createImage(slideProduct(slide), 'detail') : null;
      if (mainEl) {
        if (mainEl.tagName === 'IMG') {
          mainEl.draggable = false;
          if (idx === 0) {
            mainEl.classList.add('detail-main-image');
            mainEl.loading = 'eager';
            mainEl.fetchPriority = 'high';
          } else {
            mainEl.classList.add('detail-slide-image');
            mainEl.loading = 'lazy';
            mainEl.fetchPriority = 'auto';
          }
        }
        slideWrap.append(mainEl);
      }
      track.append(slideWrap);
    });
  } else {
    const placeholderEl = typeof createImage === 'function' ? createImage(product, 'detail') : null;
    if (placeholderEl) {
      if (placeholderEl.tagName === 'IMG') {
        placeholderEl.classList.add('detail-main-image');
        placeholderEl.loading = 'eager';
        placeholderEl.fetchPriority = 'high';
      }
      gallery.append(placeholderEl);
    }
  }

  if (hasPhoto) gallery.append(track);

  let zoomBtn = null;
  let prevBtn = null;
  let nextBtn = null;
  let counterEl = null;
  let dotsWrap = null;
  const dotButtons = [];
  const thumbButtons = [];

  const openCurrentZoom = trigger => {
    const currentSlide = slides[activeIndex];
    const context = isMulti ? { slides: slides.map(slideProduct), index: activeIndex } : null;
    onZoom?.(slideProduct(currentSlide), trigger || zoomBtn, context);
  };

  if (hasPhoto) {
    zoomBtn = document.createElement('button');
    zoomBtn.type = 'button';
    zoomBtn.className = 'detail-gallery-zoom';
    zoomBtn.dataset.galleryView = 'zoom';
    zoomBtn.setAttribute('aria-label', 'Perbesar foto ' + product.name);
    zoomBtn.title = 'Perbesar foto';
    zoomBtn.innerHTML = ZOOM_ICON;
    zoomBtn.addEventListener('click', event => {
      event.stopPropagation();
      openCurrentZoom(zoomBtn);
    });
    gallery.append(zoomBtn);

    if (isMulti) {
      prevBtn = document.createElement('button');
      prevBtn.type = 'button';
      prevBtn.className = 'detail-gallery-arrow is-prev';
      prevBtn.dataset.galleryPrev = '';
      prevBtn.setAttribute('aria-label', 'Foto sebelumnya');
      prevBtn.innerHTML = CHEVRON_LEFT;

      nextBtn = document.createElement('button');
      nextBtn.type = 'button';
      nextBtn.className = 'detail-gallery-arrow is-next';
      nextBtn.dataset.galleryNext = '';
      nextBtn.setAttribute('aria-label', 'Foto berikutnya');
      nextBtn.innerHTML = CHEVRON_RIGHT;

      counterEl = document.createElement('span');
      counterEl.className = 'detail-gallery-counter';
      counterEl.dataset.galleryCounter = '';
      counterEl.setAttribute('aria-live', 'polite');

      dotsWrap = document.createElement('div');
      dotsWrap.className = 'detail-gallery-dots';
      dotsWrap.setAttribute('role', 'tablist');
      dotsWrap.setAttribute('aria-label', 'Pilih slide foto');

      slides.forEach((slide, idx) => {
        const dot = document.createElement('button');
        dot.type = 'button';
        dot.className = 'detail-gallery-dot';
        dot.dataset.galleryDot = String(idx);
        dot.setAttribute('role', 'tab');
        dot.setAttribute('aria-current', String(idx === 0));
        dot.setAttribute('aria-label', `Foto ${idx + 1}: ${slide.alt || product.name}`);
        dot.addEventListener('click', event => {
          event.stopPropagation();
          goTo(idx);
        });
        dotButtons.push(dot);
        dotsWrap.append(dot);
      });

      prevBtn.addEventListener('click', event => {
        event.stopPropagation();
        goTo(activeIndex - 1);
      });
      nextBtn.addEventListener('click', event => {
        event.stopPropagation();
        goTo(activeIndex + 1);
      });

      gallery.append(prevBtn, nextBtn, dotsWrap, counterEl);
    }
  }

  const thumbs = document.createElement('div');
  thumbs.className = 'detail-thumbnails';
  thumbs.setAttribute('role', 'group');
  thumbs.setAttribute('aria-label', 'Foto produk');

  if (isMulti) {
    slides.forEach((slide, idx) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.dataset.galleryIndex = String(idx);
      btn.setAttribute('aria-pressed', String(idx === 0));
      btn.setAttribute('aria-label', `Tampilkan foto ${idx + 1}: ${slide.alt || product.name}`);
      const thumbImg = typeof createImage === 'function' ? createImage({ ...slideProduct(slide), name: '' }, 'thumbnail') : null;
      if (thumbImg) btn.append(thumbImg);
      btn.addEventListener('click', () => goTo(idx));
      thumbButtons.push(btn);
      thumbs.append(btn);
    });
  } else {
    const frontBtn = document.createElement('button');
    frontBtn.type = 'button';
    frontBtn.dataset.galleryView = 'front';
    frontBtn.setAttribute('aria-pressed', 'true');
    frontBtn.setAttribute('aria-label', 'Tampilan utama ' + product.name);
    const frontThumb = typeof createImage === 'function' ? createImage({ ...product, name: '' }, 'thumbnail') : null;
    if (frontThumb) frontBtn.append(frontThumb);
    thumbs.append(frontBtn);

    if (hasPhoto) {
      const zoomThumbBtn = document.createElement('button');
      zoomThumbBtn.type = 'button';
      zoomThumbBtn.dataset.galleryView = 'zoom';
      zoomThumbBtn.setAttribute('aria-pressed', 'false');
      zoomThumbBtn.setAttribute('aria-label', 'Perbesar foto ' + product.name);
      const zoomThumb = typeof createImage === 'function' ? createImage({ ...product, name: '' }, 'thumbnail') : null;
      if (zoomThumb) zoomThumbBtn.append(zoomThumb);
      thumbs.append(zoomThumbBtn);

      frontBtn.addEventListener('click', () => {
        frontBtn.setAttribute('aria-pressed', 'true');
        zoomThumbBtn.setAttribute('aria-pressed', 'false');
      });

      zoomThumbBtn.addEventListener('click', () => {
        openCurrentZoom(zoomThumbBtn);
      });
    }
  }

  const caption = document.createElement('p');
  caption.className = 'muted gallery-caption';

  function formatCaption() {
    const activeAlt = slides[activeIndex]?.alt ? String(slides[activeIndex].alt).trim() : '';
    const hasCustomAlt = Boolean(activeAlt && activeAlt !== product.name);
    if (hasCustomAlt && colorCaption) return `${activeAlt} · ${colorCaption}`;
    if (hasCustomAlt) return activeAlt;
    return colorCaption || product.name;
  }

  function syncUI(scrollThumb = false) {
    if (isMulti) {
      track.style.transform = `translate3d(-${activeIndex * 100}%, 0, 0)`;
      if (counterEl) counterEl.textContent = `${activeIndex + 1} / ${slides.length}`;
      thumbButtons.forEach((btn, idx) => {
        const isActive = idx === activeIndex;
        btn.setAttribute('aria-pressed', String(isActive));
        if (isActive && scrollThumb) {
          btn.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
        }
      });
      dotButtons.forEach((dot, idx) => {
        dot.setAttribute('aria-current', String(idx === activeIndex));
      });
    }
    caption.textContent = formatCaption();
  }

  function goTo(nextIndex, scrollThumb = true) {
    if (!isMulti) return;
    activeIndex = (nextIndex + slides.length) % slides.length;
    syncUI(scrollThumb);
  }

  if (hasPhoto) {
    gallery.addEventListener('dragstart', event => event.preventDefault());
    let dragging = false;
    let pointerId = null;
    let startX = 0;
    let deltaX = 0;

    gallery.addEventListener('pointerdown', event => {
      if (event.target.closest('button')) return;
      if (event.pointerType === 'mouse' && event.button !== 0) return;
      dragging = true;
      pointerId = event.pointerId;
      startX = event.clientX;
      deltaX = 0;
      if (isMulti) track.classList.add('is-dragging');
      gallery.setPointerCapture?.(pointerId);
    });

    gallery.addEventListener('pointermove', event => {
      if (!dragging || event.pointerId !== pointerId) return;
      deltaX = event.clientX - startX;
      if (isMulti && gallery.clientWidth > 0) {
        const pct = (deltaX / gallery.clientWidth) * 100;
        track.style.transform = `translate3d(calc(-${activeIndex * 100}% + ${pct}%), 0, 0)`;
      }
    });

    const finishDrag = event => {
      if (!dragging) return;
      if (pointerId != null && event.pointerId != null && event.pointerId !== pointerId) return;
      dragging = false;
      track.classList.remove('is-dragging');
      const moved = deltaX;
      deltaX = 0;
      pointerId = null;

      if (isMulti && Math.abs(moved) > 40) {
        goTo(moved < 0 ? activeIndex + 1 : activeIndex - 1);
      } else if (Math.abs(moved) < 6 && !event.target.closest('button')) {
        openCurrentZoom(zoomBtn);
      } else if (isMulti) {
        syncUI(false);
      }
    };

    gallery.addEventListener('pointerup', finishDrag);
    gallery.addEventListener('pointercancel', finishDrag);

    if (isMulti) {
      gallery.addEventListener('keydown', event => {
        if (event.key === 'ArrowRight') {
          event.preventDefault();
          goTo(activeIndex + 1);
        } else if (event.key === 'ArrowLeft') {
          event.preventDefault();
          goTo(activeIndex - 1);
        } else if (event.key === 'Home') {
          event.preventDefault();
          goTo(0);
        } else if (event.key === 'End') {
          event.preventDefault();
          goTo(slides.length - 1);
        }
      });
    }
  }

  syncUI(false);
  wrapper.append(gallery, thumbs, caption);

  return {
    element: wrapper,
    goTo,
    getIndex() {
      return activeIndex;
    },
    setCaption(text) {
      colorCaption = text || '';
      caption.textContent = formatCaption();
    },
  };
}
