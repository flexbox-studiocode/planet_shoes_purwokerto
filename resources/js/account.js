import { translate } from './language.js';

export function initAccountForms() {
  const form = document.querySelector('[data-account-form]');
  if (!form) return;
  document.getElementById('open-account')?.setAttribute('aria-current', 'page');
  document.querySelector('.mobile-account-link')?.setAttribute('aria-current', 'page');
  const password = document.getElementById('account-password');
  const confirm = document.getElementById('account-confirm');
  const toggles = [...form.querySelectorAll('[data-password-toggle]')];
  for (const button of toggles) {
    const field = document.getElementById(button.dataset.passwordToggle);
    if (!field) continue;
    button.addEventListener('click', () => {
      const visible = field.type === 'password';
      field.type = visible ? 'text' : 'password';
      button.setAttribute('aria-pressed', String(visible));
      button.setAttribute('aria-label', (visible ? 'Sembunyikan' : 'Tampilkan') + (field === confirm ? ' konfirmasi kata sandi' : ' kata sandi'));
      button.textContent = visible ? 'Sembunyikan' : 'Lihat';
    });
  }
  const confirmStatus = form.querySelector('[data-confirm-status]');
  const validateConfirmation = () => {
    if (!confirm || !password) return;

    const lang = document.documentElement.lang;
    const mismatch = Boolean(confirm.value && confirm.value !== password.value);
    const error = mismatch ? translate('Konfirmasi kata sandi belum cocok.', lang) : '';
    confirm.setCustomValidity(error);
    if (confirmStatus) {
      const message = confirm.value ? error || translate('Kata sandi cocok.', lang) : '';
      confirmStatus.classList.toggle('is-match', Boolean(confirm.value && !mismatch));
      if (confirmStatus.textContent !== message) confirmStatus.textContent = message;
    }
  };
  password?.addEventListener('input', validateConfirmation);
  confirm?.addEventListener('input', validateConfirmation);
  document.addEventListener('storefront:language-changed', validateConfirmation);
  // Re-check on submit so autofilled passwords are validated; only block invalid submits.
  let submitting = false;
  form.addEventListener('submit', event => {
    validateConfirmation();
    if (!form.checkValidity()) {
      event.preventDefault();
      form.reportValidity();
      return;
    }
    if (submitting) {
      event.preventDefault();
      return;
    }
    submitting = true;
    const submitBtn = form.querySelector('button[type="submit"]');
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.classList.add('is-loading');
      submitBtn.setAttribute('aria-busy', 'true');
      if (!submitBtn.dataset.label) submitBtn.dataset.label = submitBtn.textContent;
      submitBtn.textContent = 'Memproses…';
    }
    form.setAttribute('aria-busy', 'true');
  });
  document.querySelector('[data-account-help]')?.addEventListener('click', event => {
    const dialog = document.getElementById('account-help-dialog');
    if (!dialog || dialog.open || typeof dialog.showModal !== 'function') return;
    dialog._returnFocus = event.currentTarget;
    document.documentElement.classList.add('has-modal-open');
    dialog.showModal();
  });
}
