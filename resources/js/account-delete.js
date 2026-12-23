// Konfirmasi penghapusan akun pelanggan.
// Countdown 5 detik adalah UX; backend tetap memeriksa jendela konfirmasi
// (POST /akun/hapus/konfirmasi) dan memvalidasi kata sandi sebelum menghapus.

const COOLDOWN_SECONDS = 5;

export function initAccountDeletion() {
  const modal = document.querySelector('[data-delete-account-modal]');
  if (!modal || modal.dataset.deleteReady === '1') return;
  modal.dataset.deleteReady = '1';

  const openBtn = document.querySelector('[data-delete-account-open]');
  const cancelEls = modal.querySelectorAll('[data-delete-account-cancel]');
  const submitBtn = modal.querySelector('[data-delete-account-submit]');
  const form = modal.querySelector('[data-delete-account-form]');
  const passwordInput = modal.querySelector('#delete-account-password');
  const countdownEl = modal.querySelector('[data-delete-countdown]');
  const secondsEl = modal.querySelector('[data-delete-countdown-seconds]');
  const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const confirmUrl = openBtn?.dataset.confirmUrl || '';

  let timer = null;
  let remaining = COOLDOWN_SECONDS;
  let lastFocused = null;

  const clearTimer = () => { if (timer) { clearInterval(timer); timer = null; } };

  const setSubmitEnabled = (enabled) => {
    if (!submitBtn) return;
    submitBtn.disabled = !enabled;
    submitBtn.setAttribute('aria-disabled', String(!enabled));
  };

  const startCountdown = () => {
    clearTimer();
    remaining = COOLDOWN_SECONDS;
    setSubmitEnabled(false);
    if (countdownEl) countdownEl.hidden = false;
    if (secondsEl) secondsEl.textContent = String(remaining);

    timer = setInterval(() => {
      remaining -= 1;
      if (secondsEl) secondsEl.textContent = String(Math.max(remaining, 0));
      if (remaining <= 0) {
        clearTimer();
        if (countdownEl) countdownEl.hidden = true;
        setSubmitEnabled(true);
      }
    }, 1000);
  };

  const closeModal = () => {
    clearTimer();
    modal.hidden = true;
    document.documentElement.classList.remove('has-modal-open');
    if (passwordInput) passwordInput.value = '';
    setSubmitEnabled(false);
    lastFocused?.focus?.({ preventScroll: true });
  };

  const openModal = async () => {
    lastFocused = document.activeElement;
    modal.hidden = false;
    document.documentElement.classList.add('has-modal-open');
    if (passwordInput) passwordInput.focus({ preventScroll: true });

    startCountdown();

    if (!confirmUrl) return;
    try {
      await fetch(confirmUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'X-CSRF-TOKEN': csrf,
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
      });
    } catch {
      /* The backend check on submit remains the source of truth. */
    }
  };

  openBtn?.addEventListener('click', openModal);
  cancelEls.forEach(el => el.addEventListener('click', closeModal));

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !modal.hidden) closeModal();
  });

  // Basic focus trap within the modal.
  modal.addEventListener('keydown', (event) => {
    if (event.key !== 'Tab') return;
    const focusables = modal.querySelectorAll('button:not([disabled]), input:not([disabled]), a[href]');
    if (focusables.length === 0) return;
    const first = focusables[0];
    const last = focusables[focusables.length - 1];
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
  });

  form?.addEventListener('submit', (event) => {
    if (submitBtn?.disabled) { event.preventDefault(); return; }
    if (passwordInput && !passwordInput.value) {
      event.preventDefault();
      passwordInput.reportValidity();
      passwordInput.focus();
      return;
    }
    if (submitBtn) submitBtn.disabled = true; // prevent double submit
  });
}
