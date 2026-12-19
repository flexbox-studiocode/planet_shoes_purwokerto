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
  const validateConfirmation = () => confirm?.setCustomValidity(confirm.value && confirm.value !== password.value ? translate('Konfirmasi kata sandi belum cocok.', document.documentElement.lang) : '');
  password.addEventListener('input', validateConfirmation);
  confirm?.addEventListener('input', validateConfirmation);
  document.addEventListener('storefront:language-changed', validateConfirmation);
  // Re-check on submit so autofilled passwords are validated; only block invalid submits.
  form.addEventListener('submit', event => {
    validateConfirmation();
    if (!form.checkValidity()) {
      event.preventDefault();
      form.reportValidity();
    }
  });
  document.querySelector('[data-account-help]')?.addEventListener('click', event => {
    const dialog = document.getElementById('account-help-dialog');
    if (!dialog || dialog.open || typeof dialog.showModal !== 'function') return;
    dialog._returnFocus = event.currentTarget;
    document.documentElement.classList.add('has-modal-open');
    dialog.showModal();
  });
}