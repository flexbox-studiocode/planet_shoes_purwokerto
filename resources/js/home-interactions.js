export function initHomeInteractions() {
  const carousel = document.querySelector('[data-hero-carousel]');
  if (carousel) {
    const slides = [...carousel.querySelectorAll('[data-hero-slide]')];
    const status = carousel.querySelector('[data-hero-status]');
    const preference = matchMedia('(prefers-reduced-motion: reduce)');
    const animations = new Set();
    let current = 0;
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
      status.textContent = `${current + 1} dari ${slides.length}: ${slides[current].dataset.title}`;
      if (previous === current || preference.matches || !Element.prototype.animate) return;
      const outgoing = slides[previous];
      const incoming = slides[current];
      if (outgoing.contains(document.activeElement)) carousel.querySelector(direction > 0 ? '[data-hero-next]' : '[data-hero-prev]').focus({ preventScroll: true });
      outgoing.hidden = false;
      outgoing.classList.add('is-leaving');
      const options = { duration: 520, easing: 'cubic-bezier(.22,.68,0,1)', fill: 'both' };
      const leave = outgoing.animate([{ transform: 'translateX(0)', opacity: 1 }, { transform: `translateX(${-direction * 18}%)`, opacity: .4 }], options);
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
    preference.addEventListener('change', () => {
      if (!preference.matches) return;
      ++sequence;
      for (const animation of animations) animation.cancel();
      animations.clear();
      slides.forEach((slide, i) => { slide.hidden = i !== current; slide.classList.remove('is-leaving'); });
    });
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
    show(0);
  }

  const tiles = [...document.querySelectorAll('[data-social-tile]')];
  function select(index) {
    tiles.forEach((tile, i) => tile.setAttribute('aria-pressed', String(i === index)));
  }
  tiles.forEach((tile, index) => {
    tile.addEventListener('click', () => select(index));
    tile.addEventListener('keydown', event => {
      const steps = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: 6, ArrowUp: -6, Home: -index, End: tiles.length - index - 1 };
      if (!(event.key in steps)) return;
      event.preventDefault();
      const next = (index + steps[event.key] + tiles.length) % tiles.length;
      select(next);
      tiles[next].focus();
    });
  });
}
