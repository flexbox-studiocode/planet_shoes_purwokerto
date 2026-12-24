// Progressive-enhancement motion for /tentang: number count-up and scroll reveals.
// Final SSR text and opacity stay intact if reduced motion is enabled or APIs are unavailable.
export function initAboutMotion() {
  const root = document.querySelector('.about-redesign');
  if (!root) return;

  const preference = matchMedia('(prefers-reduced-motion: reduce)');
  if (preference.matches || !('IntersectionObserver' in window)) return;

  const activeAnimations = new Set();
  const activeFrames = new Set();
  const activeTimers = new Set();
  const doneCounters = new WeakSet();
  const doneReveals = new WeakSet();
  const counterTargets = [...root.querySelectorAll('[data-count-to]')];
  const heroTitle = root.querySelector('.about-hero-title');

  function formatCounter(el, value) {
    const prefix = el.dataset.countPrefix || '';
    const suffix = el.dataset.countSuffix || '';
    return `${prefix}${value}${suffix}`;
  }

  function finishCounter(el) {
    const target = Number(el.dataset.countTo);
    if (Number.isFinite(target)) el.textContent = formatCounter(el, target);
  }

  function finishAll() {
    for (const id of activeFrames) cancelAnimationFrame(id);
    activeFrames.clear();
    for (const id of activeTimers) clearTimeout(id);
    activeTimers.clear();
    for (const anim of activeAnimations) anim.cancel();
    activeAnimations.clear();
    for (const el of counterTargets) finishCounter(el);
    if (heroTitle) {
      heroTitle.classList.remove('is-highlight-ready');
      heroTitle.classList.add('is-highlight-in');
    }
  }

  function runCounter(el, delay = 0) {
    if (doneCounters.has(el)) return;
    doneCounters.add(el);

    const target = Number(el.dataset.countTo);
    if (!Number.isFinite(target) || target <= 0) return;

    const duration = target >= 50 ? 1100 : target >= 10 ? 950 : 700;
    el.textContent = formatCounter(el, 0);

    const timer = setTimeout(() => {
      activeTimers.delete(timer);
      if (preference.matches || document.hidden) {
        finishCounter(el);
        return;
      }
      const start = performance.now();
      let rafId = 0;
      const tick = now => {
        activeFrames.delete(rafId);
        if (preference.matches || document.hidden) {
          finishCounter(el);
          return;
        }
        const progress = Math.min(1, Math.max(0, (now - start) / duration));
        const eased = 1 - Math.pow(1 - progress, 3);
        const current = Math.round(target * eased);
        el.textContent = formatCounter(el, current);
        if (progress < 1) {
          rafId = requestAnimationFrame(tick);
          activeFrames.add(rafId);
        } else {
          finishCounter(el);
        }
      };
      rafId = requestAnimationFrame(tick);
      activeFrames.add(rafId);
    }, delay);
    activeTimers.add(timer);
  }

  function runAnimation(el, frames, options) {
    if (!Element.prototype.animate || preference.matches || document.hidden) return;
    const animation = el.animate(frames, {
      duration: 420,
      easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
      fill: 'backwards',
      ...options,
    });
    activeAnimations.add(animation);
    animation.finished.then(
      () => activeAnimations.delete(animation),
      () => activeAnimations.delete(animation),
    );
  }

  // Hero highlight wipe-in
  if (heroTitle) {
    heroTitle.classList.add('is-highlight-ready');
    const heroTimer = requestAnimationFrame(() => {
      activeFrames.delete(heroTimer);
      heroTitle.classList.add('is-highlight-in');
    });
    activeFrames.add(heroTimer);
  }

  // Stagger counters when they enter the viewport
  const counterObserver = new IntersectionObserver(entries => {
    let visibleIndex = 0;
    for (const entry of entries) {
      if (!entry.isIntersecting) continue;
      counterObserver.unobserve(entry.target);
      runCounter(entry.target, visibleIndex * 140);
      visibleIndex += 1;
    }
  }, { threshold: 0.2 });

  for (const el of counterTargets) counterObserver.observe(el);

  // Subtle upward reveal for milestones, years, cards, banner, FAQ items
  const revealObserver = new IntersectionObserver(entries => {
    let batchIndex = 0;
    for (const entry of entries) {
      if (!entry.isIntersecting) continue;
      const el = entry.target;
      revealObserver.unobserve(el);
      if (doneReveals.has(el)) continue;
      doneReveals.add(el);

      const delay = Math.min(batchIndex * 60, 240);
      batchIndex += 1;

      if (el.dataset.revealShoe === 'right') {
        const img = el.querySelector('.about-shoe-img.is-black');
        runAnimation(
          el,
          [{ opacity: 0.25, transform: 'translateX(22px)' }, { opacity: 1, transform: 'translateX(0)' }],
          { duration: 520, delay },
        );
        if (img) {
          runAnimation(
            img,
            [{ transform: 'translateX(16px) scaleX(-1)' }, { transform: 'translateX(0) scaleX(-1)' }],
            { duration: 580, delay: delay + 40 },
          );
        }
      } else if (el.dataset.revealShoe === 'left') {
        const img = el.querySelector('.about-shoe-img.is-white');
        runAnimation(
          el,
          [{ opacity: 0.25, transform: 'translateX(-22px)' }, { opacity: 1, transform: 'translateX(0)' }],
          { duration: 520, delay },
        );
        if (img) {
          runAnimation(
            img,
            [{ transform: 'translateX(-16px)' }, { transform: 'translateX(0)' }],
            { duration: 580, delay: delay + 40 },
          );
        }
      } else {
        runAnimation(
          el,
          [{ opacity: 0.15, transform: 'translateY(14px)' }, { opacity: 1, transform: 'translateY(0)' }],
          { duration: 420, delay },
        );
      }
    }
  }, { threshold: 0.12 });

  for (const el of root.querySelectorAll('[data-reveal], [data-reveal-shoe]')) {
    revealObserver.observe(el);
  }

  const onPreferenceChange = () => {
    if (preference.matches) {
      counterObserver.disconnect();
      revealObserver.disconnect();
      finishAll();
    }
  };
  const onVisibilityChange = () => {
    if (document.hidden) finishAll();
  };
  const onPageHide = () => {
    counterObserver.disconnect();
    revealObserver.disconnect();
    preference.removeEventListener('change', onPreferenceChange);
    document.removeEventListener('visibilitychange', onVisibilityChange);
    finishAll();
  };

  preference.addEventListener('change', onPreferenceChange);
  document.addEventListener('visibilitychange', onVisibilityChange);
  addEventListener('pagehide', onPageHide, { once: true });
}
