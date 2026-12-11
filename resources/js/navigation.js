export function initNavigation() {
  const triggers = [...document.querySelectorAll('[data-nav-toggle]')];
  function close(except) {
    for (const button of triggers) {
      if (button === except) continue;
      button.setAttribute('aria-expanded', 'false');
      document.getElementById(button.getAttribute('aria-controls')).hidden = true;
    }
  }
  for (const button of triggers) {
    const panel = document.getElementById(button.getAttribute('aria-controls'));
    button.addEventListener('click', () => {
      const open = button.getAttribute('aria-expanded') !== 'true';
      close();
      button.setAttribute('aria-expanded', String(open));
      panel.hidden = !open;
    });
    button.addEventListener('keydown', event => {
      if (event.key !== 'ArrowDown') return;
      event.preventDefault(); close(button); button.setAttribute('aria-expanded', 'true'); panel.hidden = false;
      panel.querySelector('a')?.focus();
    });
  }
  document.addEventListener('click', event => { if (!event.target.closest('.nav-dropdown')) close(); });
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    const open = triggers.find(button => button.getAttribute('aria-expanded') === 'true');
    close(); open?.focus();
  });
  document.querySelector('.navigation')?.addEventListener('toggle', event => { if (!event.target.open) close(); });
  document.addEventListener('focusin', event => { if (!event.target.closest('.nav-dropdown')) close(); });
}

export function initBrandRail(rail) {
  if (!rail) return;
  rail.tabIndex = 0;
  rail.setAttribute('aria-label', 'Daftar brand. Geser atau gunakan tombol panah untuk melihat brand lainnya.');
  let drag;
  let dragged = false;
  rail.addEventListener('pointerdown', event => {
    if (event.pointerType !== 'mouse' || event.button !== 0) return;
    drag = { id: event.pointerId, x: event.clientX, scroll: rail.scrollLeft };
    dragged = false;
  });
  rail.addEventListener('pointermove', event => {
    if (!drag || event.pointerId !== drag.id) return;
    const distance = event.clientX - drag.x;
    if (!dragged && Math.abs(distance) < 5) return;
    dragged = true;
    rail.setPointerCapture(event.pointerId);
    rail.classList.add('is-dragging');
    rail.scrollLeft = drag.scroll - distance;
  });
  const release = () => { drag = undefined; rail.classList.remove('is-dragging'); };
  rail.addEventListener('pointerup', release);
  rail.addEventListener('pointercancel', release);
  rail.addEventListener('lostpointercapture', release);
  addEventListener('pointerup', release);
  rail.addEventListener('dragstart', event => event.preventDefault());
  rail.addEventListener('click', event => {
    if (!dragged) return;
    event.preventDefault(); event.stopPropagation(); dragged = false;
  }, true);
  rail.addEventListener('keydown', event => {
    if (event.target !== rail || !['ArrowLeft','ArrowRight','Home','End'].includes(event.key)) return;
    event.preventDefault();
    const behavior = matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
    if (event.key === 'Home' || event.key === 'End') rail.scrollTo({ left: event.key === 'Home' ? 0 : rail.scrollWidth, behavior });
    else rail.scrollBy({ left: event.key === 'ArrowRight' ? 220 : -220, behavior });
  });
}
