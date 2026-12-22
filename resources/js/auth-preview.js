import { DEMO_KEY, beginDemo, canReset, hasChallenge, resendDemo, verifyDemo } from './auth-preview-state.js';
import { translate } from './language.js';

const paths = {
  register: '/daftar',
  reset: '/akun/lupa-kata-sandi',
  'verify-register': '/akun/verifikasi-email',
  'verify-reset': '/akun/verifikasi-reset',
  complete: '/akun/verifikasi-email/berhasil',
  password: '/akun/reset-kata-sandi',
  login: '/masuk',
};
const messages = {
  restart: 'Permintaan sudah berakhir. Mulai kembali.',
  expired: 'Kode sudah kedaluwarsa. Kirim ulang kode untuk melanjutkan.',
  locked: 'Terlalu banyak percobaan. Tunggu hingga batas waktu berakhir.',
  invalid: 'Kode tidak valid. Periksa kode dan coba lagi.',
  incomplete: 'Masukkan 6 digit kode verifikasi.',
  cooldown: 'Tunggu sebelum meminta kode baru.',
  storage: 'Sesi simulasi tidak tersedia. Aktifkan penyimpanan browser dan coba lagi.',
};

function readState() {
  try { return JSON.parse(sessionStorage.getItem(DEMO_KEY)); } catch { return null; }
}

function clearState() {
  try { sessionStorage.removeItem(DEMO_KEY); } catch { /* A disabled store has no state to remove. */ }
}

function saveState(state) {
  try {
    sessionStorage.setItem(DEMO_KEY, JSON.stringify(state));
    return true;
  } catch {
    return false;
  }
}

function formatTime(ms) {
  const seconds = Math.max(0, Math.ceil(ms / 1000));
  return `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
}

function showMessage(element, message, error = false) {
  if (!element) return;
  element.textContent = message;
  element.hidden = !message;
  if (element.classList.contains('account-status')) element.classList.toggle('account-errors', error);
}

function validatePasswords(form) {
  const password = form.elements.password;
  const confirmation = form.elements.password_confirmation;
  if (!password || !confirmation) return;
  const language = document.documentElement.lang;
  const valid = password.value.length >= 8 && /[a-z]/i.test(password.value) && /\d/.test(password.value);
  password.setCustomValidity(password.value && !valid ? translate('Minimal 8 karakter, sertakan huruf dan angka.', language) : '');
  confirmation.setCustomValidity(confirmation.value && confirmation.value !== password.value ? translate('Konfirmasi kata sandi belum cocok.', language) : '');
}

export function initAuthPreview() {
  const mode = document.body.dataset.authDemo;
  if (!mode) return;
  const form = document.querySelector('[data-demo-form], [data-account-form]');
  const submit = form?.querySelector('[type="submit"]');
  const status = document.querySelector('[data-demo-status], #account-status');
  const email = document.querySelector('[data-demo-email]');
  let state = readState();

  document.querySelectorAll('[data-demo-restart]').forEach(link => link.addEventListener('click', clearState));
  window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
  window.addEventListener('pagehide', () => {
    for (const field of form?.querySelectorAll('input[type="password"], input[autocomplete="new-password"], input[autocomplete="current-password"]') ?? []) field.value = '';
  });

  if (mode === 'complete') {
    if (state?.stage !== 'registered' || state.purpose !== 'register' || state.expiresAt <= Date.now()) {
      location.replace(paths.register);
      return;
    }
    email.textContent = state.email;
    document.querySelector('[data-demo-complete]').hidden = false;
    return;
  }

  if (mode === 'verify-register' || mode === 'verify-reset') {
    const purpose = mode === 'verify-register' ? 'register' : 'reset';
    if (!hasChallenge(state, purpose)) {
      location.replace(paths[purpose]);
      return;
    }
    const input = form.elements.code;
    const slots = [...document.querySelectorAll('.account-otp-slots > span')];
    const code = document.querySelector('[data-demo-code]');
    const expiry = document.querySelector('[data-demo-expiry]');
    const countdown = document.querySelector('[data-demo-countdown]');
    const resend = document.querySelector('[data-demo-resend]');
    const error = document.getElementById('demo-otp-error');
    let lastError = null;
    email.textContent = state.email;

    function renderSlots() {
      for (const [index, slot] of slots.entries()) {
        slot.textContent = input.value[index] || '';
        slot.toggleAttribute('data-active', index === Math.min(input.selectionStart ?? input.value.length, 5));
      }
    }

    function displayError(reason) {
      if (lastError === reason) return;
      lastError = reason;
      showMessage(error, messages[reason]);
      input.setAttribute('aria-invalid', String(Boolean(reason)));
    }

    function updateTimer() {
      const now = Date.now();
      if (!hasChallenge(state, purpose, now)) {
        clearState();
        location.replace(paths[purpose]);
        return;
      }
      const lockedUntil = state.attempts >= 5 ? state.attemptsUntil : 0;
      const wait = Math.max(state.resendAt, lockedUntil) - now;
      expiry.textContent = formatTime(state.expiresAt - now);
      countdown.textContent = formatTime(wait);
      countdown.hidden = wait <= 0;
      resend.disabled = wait > 0;
      submit.disabled = state.expiresAt <= now || lockedUntil > now;
      if (lockedUntil > now) displayError('locked');
      else if (state.expiresAt <= now) displayError('expired');
      else if (lastError === 'locked') displayError(null);
    }

    function updateInput() {
      input.value = input.value.replace(/\D/g, '').slice(0, 6);
      displayError(null);
      renderSlots();
    }

    input.addEventListener('input', updateInput);
    input.addEventListener('paste', event => {
      event.preventDefault();
      input.value = event.clipboardData.getData('text').replace(/\D/g, '').slice(0, 6);
      updateInput();
    });
    for (const event of ['focus', 'click', 'keyup', 'select']) input.addEventListener(event, renderSlots);
    input.addEventListener('invalid', () => displayError('incomplete'));
    form.addEventListener('submit', event => {
      event.preventDefault();
      const result = verifyDemo(state, purpose, input.value);
      if (!saveState(result.state)) {
        displayError('storage');
        return;
      }
      state = result.state;
      if (result.error) {
        displayError(result.error);
        input.focus();
        input.select();
        updateTimer();
        return;
      }
      submit.disabled = true;
      clearInterval(timer);
      location.assign(purpose === 'register' ? paths.complete : paths.password);
    });
    resend.addEventListener('click', () => {
      const result = resendDemo(state, purpose);
      if (result.error) {
        displayError(result.error);
        updateTimer();
        return;
      }
      if (!saveState(result.state)) {
        displayError('storage');
        return;
      }
      state = result.state;
      code.textContent = state.code;
      input.value = '';
      updateInput();
      input.focus();
      showMessage(status, 'Kode demo baru telah tersedia.');
      updateTimer();
    });
    code.textContent = state.code;
    renderSlots();
    updateTimer();
    const timer = setInterval(updateTimer, 1000);
    return;
  }

  if (mode === 'reset') {
    if (!canReset(state)) {
      location.replace(paths.reset);
      return;
    }
    email.textContent = state.email;
  }

  if (mode === 'login' && state?.stage === 'reset-complete') {
    showMessage(status, 'Simulasi perubahan kata sandi berhasil. Silakan coba masuk.');
    clearState();
  }

  submit.disabled = false;
  form.addEventListener('input', () => validatePasswords(form));
  document.addEventListener('storefront:language-changed', () => validatePasswords(form));
  form.addEventListener('submit', event => {
    event.preventDefault();
    validatePasswords(form);
    if (!form.checkValidity()) {
      form.reportValidity();
      return;
    }
    if (mode === 'login') {
      showMessage(status, 'Simulasi masuk berhasil. Tidak ada sesi akun asli yang dibuat.');
      form.elements.password.value = '';
      return;
    }
    if (mode === 'reset' && !canReset(readState())) {
      showMessage(status, messages.restart, true);
      submit.disabled = true;
      return;
    }
    const next = mode === 'reset' ? { stage: 'reset-complete' } : beginDemo(mode === 'register' ? 'register' : 'reset', form.elements.email.value);
    if (!saveState(next)) {
      showMessage(status, messages.storage, true);
      return;
    }
    submit.disabled = true;
    location.assign(mode === 'reset' ? paths.login : mode === 'register' ? paths['verify-register'] : paths['verify-reset']);
  });
}
