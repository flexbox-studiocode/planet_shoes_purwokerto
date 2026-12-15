import { translate } from './language.js';

export function initAccountForms() {
  const form = document.querySelector('[data-account-form]');
  if (!form) return;
  document.getElementById('open-account')?.setAttribute('aria-current', 'page');
  document.querySelector('.mobile-account-link')?.setAttribute('aria-current', 'page');
  const password = document.getElementById('account-password');
  const confirm = document.getElementById('account-confirm');
  const status = document.getElementById('account-status');
  const toggles = [...form.querySelectorAll('[data-password-toggle]')];
  for (const button of toggles) {
    const field = document.getElementById(button.dataset.passwordToggle);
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
  const submit = event => {
    event.preventDefault();
    validateConfirmation();
    if (!form.reportValidity()) return;
    status.textContent = form.dataset.accountForm === 'register'
      ? 'Formulir sudah terisi. Pendaftaran belum diaktifkan; akun belum dibuat dan data tidak dikirim.'
      : 'Formulir sudah terisi. Masuk akun belum diaktifkan; data tidak dikirim.';
    status.hidden = false;
    password.value = '';
    if (confirm) confirm.value = '';
    for (const button of toggles) {
      document.getElementById(button.dataset.passwordToggle).type = 'password';
      button.setAttribute('aria-pressed', 'false');
      button.textContent = 'Lihat';
      button.setAttribute('aria-label', button.dataset.passwordToggle === 'account-confirm' ? 'Tampilkan konfirmasi kata sandi' : 'Tampilkan kata sandi');
    }
  };
  form.addEventListener('submit', submit);
  form.querySelector('[data-account-submit]').addEventListener('click', submit);
  form.addEventListener('keydown', event => {
    if (event.key === 'Enter' && event.target.matches('input:not([type="checkbox"])')) submit(event);
  });
  document.querySelector('[data-account-help]')?.addEventListener('click', event => {
    const dialog = document.getElementById('account-help-dialog');
    if (!dialog || dialog.open || typeof dialog.showModal !== 'function') return;
    dialog._returnFocus = event.currentTarget;
    document.documentElement.classList.add('has-modal-open');
    dialog.showModal();
  });
}
