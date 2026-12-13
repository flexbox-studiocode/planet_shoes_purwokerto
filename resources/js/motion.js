// Content stays visible if animation APIs are unavailable or reduced motion is enabled.
export function initMotion() {
  const header = document.querySelector('.site-header');
  if (header) {
    let pending = false;
    const updateHeader = () => {
      header.classList.toggle('is-scrolled', window.scrollY > 8);
      pending = false;
    };
    window.addEventListener('scroll', () => {
      if (pending) return;
      pending = true;
      requestAnimationFrame(updateHeader);
    }, { passive: true });
    window.addEventListener('pageshow', updateHeader);
    updateHeader();
  }
  const preference = matchMedia('(prefers-reduced-motion: reduce)');
  if (!('IntersectionObserver' in window) || !Element.prototype.animate) return;
  const active = new Set();
  const seen = new WeakSet();
  function animate(element, frames, options) {
    if (preference.matches) return;
    const animation = element.animate(frames, { duration: 460, easing: 'cubic-bezier(.2,.7,.2,1)', ...options });
    active.add(animation);
    animation.finished.then(() => active.delete(animation), () => active.delete(animation));
  }
  const observer = new IntersectionObserver(entries => {
    for (const { target, isIntersecting } of entries) {
      if (!isIntersecting) continue;
      observer.unobserve(target);
      const siblings = [...target.parentElement.children];
      const order = siblings.indexOf(target) % (innerWidth <= 650 ? 2 : 5);
      animate(target, [{ opacity: .35, transform: 'translateY(18px)' }, { opacity: 1, transform: 'translateY(0)' }], { delay: order * 45 });
    }
  }, { threshold: .12 });
  function watch(root = document) {
    for (const element of root.querySelectorAll('.section-title,.product-card,.category-grid>a,.community-copy,.run-club,.about>div,.branch-card')) {
      if (seen.has(element)) continue;
      seen.add(element);
      observer.observe(element);
    }
  }
  watch();
  document.addEventListener('storefront:products-rendered', () => watch());
  const count = document.getElementById('cart-count');
  if (count) new MutationObserver(() => animate(count, [{ transform: 'scale(1)' }, { transform: 'scale(1.25)' }, { transform: 'scale(1)' }], { duration: 240 })).observe(count, { childList: true });
  const hero = document.querySelector('.hero-art img');
  if (hero) {
    const enter = () => animate(hero, [{ opacity: .6 }, { opacity: 1 }], { duration: 500 });
    if (hero.complete) enter();
    else hero.addEventListener('load', enter, { once: true });
  }
  preference.addEventListener('change', () => { if (preference.matches) for (const animation of active) animation.cancel(); });
  addEventListener('pagehide', () => { observer.disconnect(); for (const animation of active) animation.cancel(); }, { once: true });
}
