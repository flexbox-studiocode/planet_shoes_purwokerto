// Content stays visible if animation APIs are unavailable or reduced motion is enabled.
export function initMotion() {
  const header = document.querySelector('.site-header');
  let onScroll;
  if (header) {
    let pending = false;
    const updateHeader = () => {
      header.classList.toggle('is-scrolled', window.scrollY > 8);
      pending = false;
    };
    onScroll = () => {
      if (pending) return;
      pending = true;
      requestAnimationFrame(updateHeader);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('pageshow', updateHeader);
    updateHeader();
  }
  const preference = matchMedia('(prefers-reduced-motion: reduce)');
  if (!('IntersectionObserver' in window) || !Element.prototype.animate) return;
  const active = new Set();
  const seen = new WeakSet();
  const observed = new WeakSet();
  function cancelActive() {
    for (const animation of active) animation.cancel();
    active.clear();
  }
  function animate(element, frames, options) {
    if (preference.matches || document.hidden) return;
    const animation = element.animate(frames, { duration: 300, easing: 'cubic-bezier(0, 0, 0.2, 1)', ...options });
    active.add(animation);
    animation.finished.then(() => active.delete(animation), () => active.delete(animation));
  }
  const observer = new IntersectionObserver(entries => {
    for (const { target, isIntersecting, boundingClientRect, rootBounds } of entries) {
      // The initial intersection supplies geometry without a synchronous layout read.
      if (!observed.has(target)) {
        observed.add(target);
        if (boundingClientRect.top < (rootBounds?.height ?? innerHeight) * 0.92) {
          observer.unobserve(target);
          continue;
        }
      }
      if (!isIntersecting) continue;
      observer.unobserve(target);
      const siblings = target.parentElement ? [...target.parentElement.children] : [target];
      const order = Math.min(3, siblings.indexOf(target) % (innerWidth <= 650 ? 2 : 5));
      animate(
        target,
        [{ opacity: 0.2, transform: 'translateY(12px)' }, { opacity: 1, transform: 'translateY(0)' }],
        { delay: Math.max(0, order) * 35, fill: 'backwards' },
      );
    }
  }, { threshold: 0.12 });
  function watch(root = document) {
    for (const element of root.querySelectorAll('.section-title,.product-card,.category-grid>a,.community-copy,.run-club,.about>div,.branch-card')) {
      if (seen.has(element)) continue;
      seen.add(element);
      observer.observe(element);
    }
  }
  watch();
  const onProductsRendered = () => watch();
  document.addEventListener('storefront:products-rendered', onProductsRendered);
  const count = document.getElementById('cart-count');
  let cartObserver;
  if (count) {
    let lastCount = count.textContent;
    cartObserver = new MutationObserver(() => {
      if (count.textContent === lastCount) return;
      lastCount = count.textContent;
      animate(
        count,
        [{ transform: 'scale(1)' }, { transform: 'scale(1.22)' }, { transform: 'scale(1)' }],
        { duration: 220, easing: 'cubic-bezier(0.4, 0, 0.2, 1)' },
      );
    });
    cartObserver.observe(count, { childList: true, characterData: true, subtree: true });
  }
  const onPreferenceChange = () => { if (preference.matches) cancelActive(); };
  const onVisibilityChange = () => { if (document.hidden) cancelActive(); };
  preference.addEventListener('change', onPreferenceChange);
  document.addEventListener('visibilitychange', onVisibilityChange);
  addEventListener('pagehide', () => {
    observer.disconnect();
    cartObserver?.disconnect();
    document.removeEventListener('storefront:products-rendered', onProductsRendered);
    document.removeEventListener('visibilitychange', onVisibilityChange);
    preference.removeEventListener('change', onPreferenceChange);
    if (onScroll) window.removeEventListener('scroll', onScroll);
    cancelActive();
  }, { once: true });
}
