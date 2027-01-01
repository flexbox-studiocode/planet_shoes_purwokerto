export const HERO_AUTOPLAY_INTERVAL_MS = 3000;
export const CAROUSEL_AUTOPLAY_INTERVAL_MS = 4500;

export function initSlideCarousel(carousel, {
  slideSelector = '[data-carousel-slide]',
  prevSelector = '[data-carousel-prev]',
  nextSelector = '[data-carousel-next]',
  dotSelector = '[data-carousel-dot]',
  statusSelector = '[data-carousel-status]',
  counterSelector = '[data-carousel-counter]',
  autoplayIntervalMs = CAROUSEL_AUTOPLAY_INTERVAL_MS,
  getInitialIndex = () => 0,
  syncOnLayoutChange = false,
} = {}) {
  if (!carousel) return null;
  const slides = [...carousel.querySelectorAll(slideSelector)];
  if (!slides.length) return null;
  slides.forEach((slide, index) => slide.setAttribute('aria-label', `${index + 1} dari ${slides.length}`));
  const dots = typeof carousel.querySelectorAll === 'function' ? [...carousel.querySelectorAll(dotSelector)] : [];
  const status = carousel.querySelector(statusSelector);
  const counter = carousel.querySelector(counterSelector);
  const prevBtn = carousel.querySelector(prevSelector);
  const nextBtn = carousel.querySelector(nextSelector);
  const preference = matchMedia('(prefers-reduced-motion: reduce)');
  const animations = new Set();
  const originalHome = syncOnLayoutChange ? matchMedia('(max-width: 760px), (min-width: 1280px)') : null;
  let current = Math.max(0, Math.min(slides.length - 1, getInitialIndex(slides, originalHome)));
  let sequence = 0;
  const intervalMs = Number.isFinite(autoplayIntervalMs) && autoplayIntervalMs > 0 ? autoplayIntervalMs : CAROUSEL_AUTOPLAY_INTERVAL_MS;
  let autoplayTimer = null;
  let isPointerDragging = false;
  const canAutoplay = () => slides.length > 1 && !preference.matches && !document.hidden && !isPointerDragging;
  const stopAutoplay = () => {
    if (autoplayTimer !== null) {
      clearInterval(autoplayTimer);
      autoplayTimer = null;
    }
  };
  const syncIndicators = () => {
    dots.forEach((dot, i) => {
      const isActive = i === current;
      dot.setAttribute('aria-pressed', String(isActive));
      if (isActive) dot.setAttribute('aria-current', 'true');
      else if (typeof dot.removeAttribute === 'function') dot.removeAttribute('aria-current');
      dot.classList.toggle('is-active', isActive);
    });
    if (counter) counter.textContent = `${current + 1} / ${slides.length}`;
  };
  const announceCurrent = (announce = true) => {
    if (status) {
      status.setAttribute('aria-live', announce ? 'polite' : 'off');
      status.textContent = `${current + 1} dari ${slides.length}: ${slides[current].dataset.title || ''}`;
    }
  };
  function show(index, { announce = true } = {}) {
    const next = ((index % slides.length) + slides.length) % slides.length;
    const previous = current;
    const direction = index >= current ? 1 : -1;
    const transition = ++sequence;
    for (const animation of animations) animation.cancel();
    animations.clear();
    current = next;
    slides.forEach((slide, i) => {
      slide.hidden = i !== current;
      slide.inert = i !== current;
      slide.classList.remove('is-leaving');
    });
    syncIndicators();
    announceCurrent(announce);
    if (previous === current || preference.matches || !Element.prototype.animate) return;
    const outgoing = slides[previous];
    const incoming = slides[current];
    if (outgoing.contains(document.activeElement)) {
      const targetBtn = direction > 0 ? nextBtn : prevBtn;
      targetBtn?.focus({ preventScroll: true });
    }
    outgoing.hidden = false;
    outgoing.classList.add('is-leaving');
    const options = { duration: 400, easing: 'cubic-bezier(0.4, 0, 0.2, 1)', fill: 'both' };
    const leave = outgoing.animate([{ transform: 'translateX(0)' }, { transform: `translateX(${-direction * 100}%)` }], options);
    const enter = incoming.animate([{ transform: `translateX(${direction * 100}%)` }, { transform: 'translateX(0)' }], options);
    animations.add(leave); animations.add(enter);
    Promise.allSettled([leave.finished, enter.finished]).then(() => {
      if (transition !== sequence) return;
      outgoing.hidden = true;
      outgoing.classList.remove('is-leaving');
      for (const animation of animations) animation.cancel();
      animations.clear();
    });
  }
  const resetSlides = () => {
    ++sequence;
    for (const animation of animations) animation.cancel();
    animations.clear();
    slides.forEach((slide, i) => {
      slide.hidden = i !== current;
      slide.inert = i !== current;
      slide.classList.remove('is-leaving');
    });
    syncIndicators();
    announceCurrent(true);
  };
  const startAutoplay = () => {
    stopAutoplay();
    if (!canAutoplay()) return;
    autoplayTimer = setInterval(() => {
      if (!canAutoplay()) {
        stopAutoplay();
        return;
      }
      const active = document.activeElement;
      if (active && carousel.contains(active) && typeof active.matches === 'function' && active.matches(':focus-visible')) return;
      show(current + 1, { announce: false });
    }, intervalMs);
  };
  resetSlides();
  if (syncOnLayoutChange && originalHome) {
    const syncLayoutSlide = () => {
      if (current < 2) {
        current = Math.max(0, getInitialIndex(slides, originalHome));
        resetSlides();
      }
      startAutoplay();
    };
    originalHome.addEventListener('change', syncLayoutSlide);
    document.addEventListener('storefront:home-layout-changed', syncLayoutSlide);
  }
  preference.addEventListener('change', () => {
    if (preference.matches) {
      stopAutoplay();
      resetSlides();
    } else {
      startAutoplay();
    }
  });
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) stopAutoplay();
    else startAutoplay();
  });
  addEventListener('pagehide', resetSlides);
  addEventListener('pagehide', stopAutoplay);
  addEventListener('pageshow', startAutoplay);
  prevBtn?.addEventListener('click', () => {
    show(current - 1);
    startAutoplay();
  });
  nextBtn?.addEventListener('click', () => {
    show(current + 1);
    startAutoplay();
  });
  dots.forEach((dot, i) => {
    dot.addEventListener('click', () => {
      const targetIndex = Number(dot.dataset.carouselDot);
      show(Number.isInteger(targetIndex) ? targetIndex : i);
      startAutoplay();
    });
  });
  carousel.addEventListener('keydown', event => {
    if (event.ctrlKey || event.metaKey || event.altKey || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
    event.preventDefault();
    show(current + (event.key === 'ArrowRight' ? 1 : -1));
    startAutoplay();
  });
  let start;
  let swiped = false;
  carousel.addEventListener('pointerdown', event => {
    swiped = false;
    if (event.pointerType === 'touch') {
      isPointerDragging = true;
      stopAutoplay();
      start = { x: event.clientX, y: event.clientY };
    }
  });
  carousel.addEventListener('pointerup', event => {
    if (!start) return;
    const dx = event.clientX - start.x;
    const dy = event.clientY - start.y;
    start = undefined;
    isPointerDragging = false;
    if (Math.abs(dx) > 55 && Math.abs(dx) > Math.abs(dy) * 1.5) {
      swiped = true;
      show(current + (dx < 0 ? 1 : -1));
    }
    startAutoplay();
  });
  carousel.addEventListener('pointercancel', () => {
    start = undefined;
    isPointerDragging = false;
    startAutoplay();
  });
  carousel.addEventListener('click', event => {
    if (!swiped) return;
    event.preventDefault();
    event.stopPropagation();
    swiped = false;
  }, true);
  show(current);
  startAutoplay();
  return {
    stop: stopAutoplay,
    show,
    current: () => current,
  };
}

export function initCertificateCarousel(carousel, {
  viewportSelector = '[data-carousel-viewport]',
  trackSelector = '[data-carousel-track]',
  slideSelector = '[data-carousel-slide]',
  prevSelector = '[data-carousel-prev]',
  nextSelector = '[data-carousel-next]',
  statusSelector = '[data-carousel-status]',
} = {}) {
  if (!carousel) return null;
  const viewport = carousel.querySelector(viewportSelector);
  const track = carousel.querySelector(trackSelector);
  const slides = [...carousel.querySelectorAll(slideSelector)];
  if (!viewport || !track || !slides.length) return null;
  const prevBtn = carousel.querySelector(prevSelector);
  const nextBtn = carousel.querySelector(nextSelector);
  const status = carousel.querySelector(statusSelector);
  const preference = typeof matchMedia === 'function' ? matchMedia('(prefers-reduced-motion: reduce)') : { matches: false };

  const scrollBehavior = () => (preference.matches ? 'auto' : 'smooth');
  const getStep = () => {
    const first = slides[0];
    if (!first) return viewport.clientWidth || 320;
    const style = typeof getComputedStyle === 'function' ? getComputedStyle(track) : null;
    const gap = style ? parseFloat(style.columnGap || style.gap || '0') || 0 : 0;
    return Math.max(1, Math.round((first.getBoundingClientRect?.().width || first.offsetWidth || viewport.clientWidth) + gap));
  };

  const announce = () => {
    if (!status) return;
    const step = getStep();
    const index = Math.max(0, Math.min(slides.length - 1, Math.round((viewport.scrollLeft || 0) / step)));
    const slide = slides[index];
    status.textContent = `${index + 1} dari ${slides.length}: ${slide?.dataset?.title || ''}`;
  };

  const move = direction => {
    const maxScroll = Math.max(0, viewport.scrollWidth - viewport.clientWidth);
    if (maxScroll <= 1) return;
    const step = getStep();
    const current = viewport.scrollLeft || 0;
    let target;
    if (direction > 0) {
      target = current >= maxScroll - 4 ? 0 : Math.min(maxScroll, current + step);
    } else {
      target = current <= 4 ? maxScroll : Math.max(0, current - step);
    }
    if (typeof viewport.scrollTo === 'function') {
      viewport.scrollTo({ left: target, behavior: scrollBehavior() });
    } else {
      viewport.scrollLeft = target;
    }
    setTimeout(announce, preference.matches ? 0 : 320);
  };

  const onPrev = () => move(-1);
  const onNext = () => move(1);
  const onKeyDown = event => {
    if (event.ctrlKey || event.metaKey || event.altKey || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
    event.preventDefault();
    move(event.key === 'ArrowRight' ? 1 : -1);
  };

  prevBtn?.addEventListener('click', onPrev);
  nextBtn?.addEventListener('click', onNext);
  carousel.addEventListener?.('keydown', onKeyDown);
  viewport.addEventListener?.('scrollend', announce);

  return {
    move,
    destroy() {
      prevBtn?.removeEventListener?.('click', onPrev);
      nextBtn?.removeEventListener?.('click', onNext);
      carousel.removeEventListener?.('keydown', onKeyDown);
      viewport.removeEventListener?.('scrollend', announce);
    },
  };
}

export function initHomeInteractions({ autoplayIntervalMs = HERO_AUTOPLAY_INTERVAL_MS } = {}) {
  initTouchSocialGallery();
  const carousel = document.querySelector('[data-hero-carousel]');
  if (!carousel) return undefined;
  const bannerData = document.getElementById('home-banner-data');
  if (bannerData) {
    try {
      const banners = JSON.parse(bannerData.textContent);
      const before = carousel.querySelector('[data-hero-prev]');
      for (const banner of banners) {
        if (!banner.image_path || !banner.title) continue;
        const slide = document.createElement('div');
        slide.className = 'hero-slide admin-published-banner';
        slide.dataset.heroSlide = '';
        slide.dataset.title = banner.title;
        slide.setAttribute('role', 'group');
        slide.setAttribute('aria-roledescription', 'slide');
        slide.hidden = true;
        slide.inert = true;
        const image = document.createElement('img');
        image.src = '/storage/' + banner.image_path.split('/').map(encodeURIComponent).join('/');
        image.alt = '';
        image.className = 'is-loaded';
        const copy = document.createElement('div');
        copy.className = 'admin-published-banner-copy';
        const title = document.createElement('h2');
        title.textContent = banner.title;
        copy.append(title);
        if (banner.subtitle) {
          const subtitle = document.createElement('p');
          subtitle.textContent = banner.subtitle;
          copy.append(subtitle);
        }
        if (banner.link_url) {
          const target = new URL(banner.link_url, location.origin);
          if (target.protocol === 'https:' || target.origin === location.origin) {
            const link = document.createElement('a');
            link.className = 'button';
            link.href = target.href;
            link.textContent = 'Lihat selengkapnya';
            copy.append(link);
          }
        }
        slide.append(image, copy);
        carousel.insertBefore(slide, before);
      }
    } catch { /* Preserve the original carousel when content cannot be parsed. */ }
  }
  return initSlideCarousel(carousel, {
    slideSelector: '[data-hero-slide]',
    prevSelector: '[data-hero-prev]',
    nextSelector: '[data-hero-next]',
    statusSelector: '[data-hero-status]',
    autoplayIntervalMs,
    syncOnLayoutChange: true,
    getInitialIndex: (slides, originalHome) => (
      originalHome?.matches && !document.body.classList.contains('section-six-compact-home')
        ? slides.findIndex(slide => slide.classList.contains('hero'))
        : 0
    ),
  });
}

export function initTouchSocialGallery(root = document) {
  if (!root.querySelectorAll || !window.matchMedia('(min-width: 761px) and (hover: none) and (pointer: coarse)').matches) return;

  const tiles = [...root.querySelectorAll('.social-wall .social-tile')];
  const labels = new Map(tiles.map(tile => [tile, tile.getAttribute('aria-label')]));

  for (const tile of tiles) {
    tile.addEventListener('click', event => {
      if (event.detail === 0 || tile.classList.contains('is-color-revealed')) return;

      event.preventDefault();
      for (const candidate of tiles) {
        candidate.classList.remove('is-color-revealed');
        candidate.setAttribute('aria-label', labels.get(candidate) || '');
      }

      tile.classList.add('is-color-revealed');
      tile.setAttribute('aria-label', `${labels.get(tile) || 'Foto koleksi'}. Ketuk lagi untuk membuka Instagram.`);
    });
  }
}
