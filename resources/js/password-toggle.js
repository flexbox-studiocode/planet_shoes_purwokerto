// Shared eye / eye-off toggle for every password input.
// Markup: <div data-password-field><input type="password"><button type="button" data-password-toggle></button></div>
// Or a bare <button data-password-toggle data-target="input-id">.
const EYE = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12Z"/><circle cx="12" cy="12" r="2.6"/></svg>';
const EYE_OFF = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-6.5 10-6.5c2 0 3.7.6 5.1 1.5M22 12s-3.6 6.5-10 6.5c-2 0-3.7-.6-5.1-1.5"/><path d="M4 4l16 16"/></svg>';

function fieldFor(button) {
  const id = button.dataset.target || button.getAttribute('aria-controls');
  return id ? document.getElementById(id) : button.closest('[data-password-field]')?.querySelector('input');
}

function sync(button, input) {
  const hidden = input.type === 'password';
  button.innerHTML = hidden ? EYE : EYE_OFF;
  button.setAttribute('aria-pressed', String(!hidden));
  button.setAttribute('aria-label', hidden ? 'Tampilkan kata sandi' : 'Sembunyikan kata sandi');
  button.title = button.getAttribute('aria-label');
}

export function initPasswordToggles(scope = document) {
  for (const button of scope.querySelectorAll('[data-password-toggle]')) {
    if (button.dataset.passwordToggleReady) continue;
    const input = fieldFor(button);
    if (!input) continue;
    button.dataset.passwordToggleReady = '1';
    if (!button.dataset.target && input.id) button.setAttribute('aria-controls', input.id);
    sync(button, input);
    button.addEventListener('click', () => {
      input.type = input.type === 'password' ? 'text' : 'password';
      sync(button, input);
      input.focus({ preventScroll: true });
    });
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', () => initPasswordToggles());
} else {
  initPasswordToggles();
}
