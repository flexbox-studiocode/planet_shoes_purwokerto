export function initHomeInteractions() {
  const carousel = document.querySelector('[data-hero-carousel]');
  if (carousel) {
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
    const slides = [...carousel.querySelectorAll('[data-hero-slide]')];
    slides.forEach((slide, index) => slide.setAttribute('aria-label', `${index + 1} dari ${slides.length}`));
    const status = carousel.querySelector('[data-hero-status]');
    const preference = matchMedia('(prefers-reduced-motion: reduce)');
    const animations = new Set();
    const originalHome = matchMedia('(max-width: 760px), (min-width: 1280px)');
    const preferredSlide = () => originalHome.matches && !document.body.classList.contains('section-six-compact-home')
      ? slides.findIndex(slide => slide.classList.contains('hero')) : 0;
    let current = Math.max(0, preferredSlide());
    let sequence = 0;
    function show(index) {
      const next = (index + slides.length) % slides.length;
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
      if (status) status.textContent = `${current + 1} dari ${slides.length}: ${slides[current].dataset.title}`;
      if (previous === current || preference.matches || !Element.prototype.animate) return;
      const outgoing = slides[previous];
      const incoming = slides[current];
      if (outgoing.contains(document.activeElement)) carousel.querySelector(direction > 0 ? '[data-hero-next]' : '[data-hero-prev]').focus({ preventScroll: true });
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
      if (status) status.textContent = `${current + 1} dari ${slides.length}: ${slides[current].dataset.title}`;
    };
    resetSlides();
    const syncLayoutSlide = () => {
      if (current < 2) {
        current = Math.max(0, preferredSlide());
        resetSlides();
      }
    };
    originalHome.addEventListener('change', syncLayoutSlide);
    document.addEventListener('storefront:home-layout-changed', syncLayoutSlide);
    preference.addEventListener('change', () => {
      if (preference.matches) resetSlides();
    });
    addEventListener('pagehide', resetSlides);
    carousel.querySelector('[data-hero-prev]').addEventListener('click', () => show(current - 1));
    carousel.querySelector('[data-hero-next]').addEventListener('click', () => show(current + 1));
    carousel.addEventListener('keydown', event => {
      if (event.ctrlKey || event.metaKey || event.altKey || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
      event.preventDefault();
      show(current + (event.key === 'ArrowRight' ? 1 : -1));
    });
    let start;
    let swiped = false;
    carousel.addEventListener('pointerdown', event => {
      swiped = false;
      if (event.pointerType === 'touch') start = { x: event.clientX, y: event.clientY };
    });
    carousel.addEventListener('pointerup', event => {
      if (!start) return;
      const dx = event.clientX - start.x;
      const dy = event.clientY - start.y;
      start = undefined;
      if (Math.abs(dx) > 55 && Math.abs(dx) > Math.abs(dy) * 1.5) {
        swiped = true;
        show(current + (dx < 0 ? 1 : -1));
      }
    });
    carousel.addEventListener('pointercancel', () => { start = undefined; });
    carousel.addEventListener('click', event => {
      if (!swiped) return;
      event.preventDefault();
      event.stopPropagation();
      swiped = false;
    }, true);
    show(current);
  }
}
