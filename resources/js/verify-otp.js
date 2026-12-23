// Countdown tombol kirim ulang kode OTP. Backend tetap membatasi 60 detik.
export function initVerifyResend() {
  const form = document.querySelector('[data-verify-resend]');
  if (!form) return;

  const button = form.querySelector('[data-resend-button]');
  const label = form.querySelector('[data-resend-label]');
  if (!button || !label) return;

  let seconds = Number(form.dataset.resendSeconds || 0);
  let timer = null;

  const render = () => {
    if (seconds > 0) {
      label.textContent = `Kirim ulang dalam ${seconds} detik`;
    } else {
      label.textContent = 'Kirim ulang kode';
      button.disabled = false;
      if (timer) { clearInterval(timer); timer = null; }
    }
  };

  if (seconds > 0) {
    button.disabled = true;
    render();
    timer = setInterval(() => { seconds -= 1; render(); }, 1000);
  }
}
