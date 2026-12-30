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
  if (fromList.length > 0) {
    return [...new Map(fromList.map(item => [item.original || item.src || item.thumbnail, item])).values()];
  }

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

// Older uploads have no color tag. Only infer a color from a strong, distinct
// match; neutral backgrounds and mixed photos remain generic.
export function photoColor(pixels, colors) {
  const palette = colors.filter(color => /^#[0-9a-f]{6}$/i.test(color.hex)).map(color => ({
    name: color.name,
    rgb: color.hex.slice(1).match(/../g).map(pair => parseInt(pair, 16)),
    hits: 0,
  }));
  let total = 0;
  for (let i = 0; i < pixels.length; i += 4) {
    const rgb = [pixels[i], pixels[i + 1], pixels[i + 2]];
    if (pixels[i + 3] < 128 || Math.max(...rgb) - Math.min(...rgb) < 65) continue;
    total++;
    const distance = color => rgb.reduce((sum, channel, j) => sum + (channel - color.rgb[j]) ** 2, 0);
    const match = palette.filter(color => distance(color) < 135 ** 2).sort((a, b) => distance(a) - distance(b))[0];
    if (match) match.hits++;
  }
  palette.sort((a, b) => b.hits - a.hits);
  const best = palette[0];
  return best && best.hits >= pixels.length / 4 * 0.12 && best.hits > total * 0.45
    && best.hits > 1.5 * (palette[1]?.hits || 0) ? best.name : '';
}

export function createProductImageGallery(product, options = {}) {
  const {
    createImage = null,
    onZoom = null,
    onPhotoColor = null,
    onPhotoChange = null,
  } = options;

  const slides = resolveGallerySlides(product);
  const hasPhoto = slides.length > 0;
  const isMulti = slides.length > 1;
  let activeIndex = 0;
  const colors = product.colorOptions || [];
  const photoColors = slides.map(slide => colors.find(color =>
    color.name.toLowerCase() === slide.color?.trim().toLowerCase())?.name || '');
  let selectedColor = '';
  let manuallySelected = false;
  let missingPhoto = false;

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
    if (missingPhoto) return;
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
      btn.setAttribute('aria-label', `Tampilkan foto ${idx + 1}: ${slide.color || slide.alt || product.name}`);
      const thumbImg = typeof createImage === 'function' ? createImage({ ...slideProduct(slide), name: '' }, 'thumbnail') : null;
      if (thumbImg) btn.append(thumbImg);
      btn.addEventListener('click', () => goTo(idx));
      thumbButtons.push(btn);
      thumbs.append(btn);
    });
  }

  const caption = document.createElement('p');
  caption.className = 'muted gallery-caption';
  const notice = document.createElement('p');
  notice.className = 'gallery-missing-photo';
  notice.hidden = true;
  gallery.append(notice);

  function formatCaption() {
    const activeAlt = slides[activeIndex]?.alt ? String(slides[activeIndex].alt).trim() : '';
    const hasCustomAlt = Boolean(activeAlt && activeAlt !== product.name);
    const color = photoColors[activeIndex];
    if (color) return 'Foto warna ' + color;
    if (hasCustomAlt) return activeAlt;
    return colors.length > 1 ? 'Foto produk' : product.name;
  }

  function syncUI(scrollThumb = false) {
    track.style.visibility = missingPhoto ? 'hidden' : '';
    notice.hidden = !missingPhoto;
    notice.textContent = missingPhoto ? 'Foto warna ' + selectedColor + ' belum tersedia' : '';
    if (zoomBtn) zoomBtn.hidden = missingPhoto;
    if (isMulti) {
      track.style.transform = `translate3d(-${activeIndex * 100}%, 0, 0)`;
      if (counterEl) counterEl.textContent = missingPhoto ? '' : `${activeIndex + 1} / ${slides.length}`;
      thumbButtons.forEach((btn, idx) => {
        const isActive = !missingPhoto && idx === activeIndex;
        btn.setAttribute('aria-pressed', String(isActive));
        if (isActive && scrollThumb) {
          btn.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
        }
      });
      dotButtons.forEach((dot, idx) => {
        dot.setAttribute('aria-current', String(!missingPhoto && idx === activeIndex));
      });
    }
    caption.textContent = missingPhoto ? '' : formatCaption();
    onPhotoChange?.();
  }

  function goTo(nextIndex, scrollThumb = true) {
    if (!isMulti) return;
    manuallySelected = true;
    missingPhoto = false;
    activeIndex = (nextIndex + slides.length) % slides.length;
    syncUI(scrollThumb);
    if (photoColors[activeIndex]) onPhotoColor?.(photoColors[activeIndex]);
  }

  function showColor(name) {
    selectedColor = name;
    const match = photoColors[activeIndex] === name ? activeIndex : photoColors.indexOf(name);
    const generic = photoColors.indexOf('');
    missingPhoto = hasPhoto && match < 0 && generic < 0;
    activeIndex = match >= 0 ? match : Math.max(0, generic);
    syncUI(false);
  }

  if (isMulti && colors.length > 1) {
    thumbButtons.forEach((button, i) => {
      const image = button.querySelector('img');
      if (!image || slides[i].color) return;
      const detect = () => {
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 32;
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        if (!ctx || !image.naturalWidth) return;
        try {
          ctx.drawImage(image, 0, 0, 32, 32);
          photoColors[i] = photoColor(ctx.getImageData(0, 0, 32, 32).data, colors);
          if (photoColors[i]) button.setAttribute('aria-label', `Tampilkan foto ${i + 1}: ${photoColors[i]}`);
        } catch {
          return; // Cross-origin photos require an explicit color tag.
        }
        if (manuallySelected && i === activeIndex && photoColors[i]) onPhotoColor?.(photoColors[i]);
        if (!manuallySelected && selectedColor) showColor(selectedColor);
        else syncUI();
      };
      if (image.complete) detect();
      else image.addEventListener('load', detect, { once: true });
    });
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
  wrapper.append(gallery);
  if (isMulti) wrapper.append(thumbs);
  wrapper.append(caption);

  return {
    element: wrapper,
    goTo,
    getIndex() {
      return activeIndex;
    },
    showColor(name) {
      manuallySelected = false;
      showColor(name);
    },
    getPhoto() {
      if (missingPhoto) return null;
      return slides[activeIndex] ? slideProduct(slides[activeIndex]) : product;
    },
  };
}
