// Indikator kekuatan + daftar persyaratan kata sandi (backend memvalidasi ulang
// dengan App\Rules\StrongPassword — ini hanya UX).
import { translate } from './language.js';

const RE = {
  length: (v, input) => Array.from(v).length >= (input.minLength > 0 ? input.minLength : 8),
  upper: (v) => /\p{Lu}/u.test(v),
  lower: (v) => /\p{Ll}/u.test(v),
  number: (v) => /\p{N}/u.test(v),
  symbol: (v) => /[^\p{L}\p{N}\p{White_Space}]/u.test(v),
};

const LABELS = {
  length: 'Minimal 8 karakter',
  upper: 'Huruf besar',
  lower: 'Huruf kecil',
  number: 'Angka',
  symbol: 'Simbol',
};

function mark(list) {
  return list.map(key => ({ key, label: LABELS[key], ok: false }));
}

export function initPasswordPolicy(root = document) {
  const containers = root.querySelectorAll('[data-password-policy]');
  containers.forEach(container => {
    if (container.dataset.policyReady === '1') return;
    container.dataset.policyReady = '1';

    const input = root.getElementById(container.dataset.passwordPolicy);
    if (!input) return;

    const items = mark(['length', 'upper', 'lower', 'number', 'symbol']);
    const checks = container.querySelector('[data-policy-checks]');
    const bar = container.querySelector('[data-policy-bar]');

    // Build checklist items once.
    if (checks && checks.children.length === 0) {
      for (const item of items) {
        const li = document.createElement('li');
        li.dataset.policyItem = item.key;
        li.setAttribute('aria-hidden', 'true');
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('width', '14');
        svg.setAttribute('height', '14');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '3');
        svg.innerHTML = '<polyline points="20 6 9 17 4 12"/>';
        const text = document.createElement('span');
        text.textContent = item.label;
        li.append(svg, text);
        checks.append(li);
      }
    }

    const compactStatus = container.querySelector('[data-policy-status]');
    const live = compactStatus ?? document.createElement('p');
    if (!compactStatus) {
      live.className = 'account-field-hint';
      live.setAttribute('role', 'status');
      live.style.margin = '8px 0 0';
      const field = input.closest('.account-field') || container;
      field.append(live);
    }
    live.setAttribute('translate', 'no');

    const update = () => {
      const value = input.value || '';
      const unmet = items.filter(item => !RE[item.key](value, input));

      container.querySelectorAll('[data-policy-item]').forEach(li => {
        const ok = RE[li.dataset.policyItem](value, input);
        li.classList.toggle('is-ok', ok);
        li.classList.toggle('is-missing', !ok);
      });

      if (bar) {
        const length = Array.from(value).length;
        const score = Math.min(items.length - unmet.length + Number(length >= 12) + Number(length >= 16), 6);
        bar.className = 'policy-strength-bar ' + (value ? 'level-' + score : '');
        bar.setAttribute('aria-valuenow', String(score));
      }

      const lang = document.documentElement.lang;
      const status = unmet.length === 0
        ? translate('Semua persyaratan terpenuhi.', lang)
        : translate('Syarat yang belum terpenuhi:', lang) + ' ' + unmet.map(item => translate(item.label, lang).toLowerCase()).join(', ') + '.';
      const message = value ? status : '';
      if (live.textContent !== message) live.textContent = message;
    };

    input.addEventListener('input', update);
    input.addEventListener('change', update);
    window.addEventListener('pageshow', update);
    document.addEventListener('storefront:language-changed', update);
    update();
  });
}
