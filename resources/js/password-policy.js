// Indikator kekuatan + daftar persyaratan kata sandi (backend memvalidasi ulang
// dengan App\Rules\StrongPassword — ini hanya UX).

const RE = {
  length: (v) => v.length >= 8,
  upper: (v) => /[A-Z]/.test(v),
  lower: (v) => /[a-z]/.test(v),
  number: (v) => /[0-9]/.test(v),
  symbol: (v) => /[^A-Za-z0-9\s]/.test(v),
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

function strengthOf(value) {
  let score = 0;
  for (const key of Object.keys(RE)) {
    if (RE[key](value)) score += 1;
  }
  // Bonus for length beyond the minimum.
  if (value.length >= 12) score += 1;
  if (value.length >= 16) score += 1;
  return Math.min(score, 6);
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

    const live = document.createElement('p');
    live.className = 'account-field-hint';
    live.setAttribute('role', 'status');
    live.style.margin = '8px 0 0';

    const update = () => {
      const value = input.value || '';
      const unmet = items.filter(item => !RE[item.key](value));

      container.querySelectorAll('[data-policy-item]').forEach(li => {
        const ok = RE[li.dataset.policyItem](value);
        li.classList.toggle('is-ok', ok);
        li.classList.toggle('is-missing', !ok);
      });

      if (bar) {
        const score = strengthOf(value);
        bar.className = 'policy-strength-bar ' + (value ? 'level-' + score : '');
        bar.setAttribute('aria-valuenow', String(score));
      }

      if (unmet.length === 0) {
        live.textContent = 'Semua persyaratan terpenuhi.';
      } else if (value) {
        live.textContent = 'Kurang: ' + unmet.map(i => i.label.toLowerCase()).join(', ') + '.';
      } else {
        live.textContent = '';
      }
    };

    input.addEventListener('input', update);
    update();

    const field = input.closest('.account-field') || container;
    field.append(live);
  });
}
