export function initHomeInteractions() {
  const carousel = document.querySelector('[data-hero-carousel]');
  if (carousel) {
    const slides = [...carousel.querySelectorAll('[data-hero-slide]')];
    const status = carousel.querySelector('[data-hero-status]');
    let current = 0;
    function show(index) {
      current = (index + slides.length) % slides.length;
      slides.forEach((slide, i) => {
        slide.hidden = i !== current;
        slide.inert = i !== current;
      });
      status.textContent = `${current + 1} dari ${slides.length}: ${slides[current].dataset.title}`;
    }
    carousel.querySelector('[data-hero-prev]').addEventListener('click', () => show(current - 1));
    carousel.querySelector('[data-hero-next]').addEventListener('click', () => show(current + 1));
    carousel.addEventListener('keydown', event => {
      if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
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
