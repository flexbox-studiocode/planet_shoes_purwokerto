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

// Six-box OTP input experience: auto-advance, backspace back, paste six digits,
// digits only, and hidden "code" field that keeps the backend contract intact.

function digitsOnly(value) {
  return String(value || '').replace(/\D/g, '');
}

export function initOtpInputs(root = document) {
  const group = root.querySelector('[data-otp-inputs]');
  if (!group) return;
  const boxes = [...group.querySelectorAll('.otp-digit')];
  const hidden = root.getElementById('verify-code');
  const form = group.closest('form');
  if (boxes.length === 0) return;

  const sync = () => {
    const code = boxes.map(box => digitsOnly(box.value).slice(0, 1)).join('');
    if (hidden) hidden.value = code;
    boxes.forEach((box, i) => {
      box.classList.toggle('is-filled', Boolean(box.value));
      box.setAttribute('aria-invalid', 'false');
    });
    return code;
  };

  const focusBox = (index) => {
    const target = boxes[Math.max(0, Math.min(boxes.length - 1, index))];
    if (!target) return;
    target.focus({ preventScroll: true });
    target.select?.();
  };

  boxes.forEach((box, index) => {
    box.addEventListener('input', () => {
      const digits = digitsOnly(box.value);
      if (digits.length > 1) {
        // Multiple characters typed or pasted into a single box.
        distribute(digits, index);
        return;
      }
      box.value = digits;
      sync();
      if (digits.length === 1 && index < boxes.length - 1) {
        focusBox(index + 1);
      }
    });

    box.addEventListener('keydown', (event) => {
      if (event.key === 'Backspace') {
        if (box.value === '' && index > 0) {
          event.preventDefault();
          boxes[index - 1].value = '';
          focusBox(index - 1);
          sync();
        } else {
          box.value = '';
          sync();
        }
        return;
      }
      if (event.key === 'Delete') {
        box.value = '';
        sync();
        return;
      }
      if (event.key === 'ArrowLeft') {
        event.preventDefault();
        focusBox(index - 1);
        return;
      }
      if (event.key === 'ArrowRight') {
        event.preventDefault();
        focusBox(index + 1);
      }
    });

    box.addEventListener('paste', (event) => {
      const pasted = digitsOnly(event.clipboardData?.getData('text') || '');
      if (!pasted) return;
      event.preventDefault();
      distribute(pasted, index);
    });

    box.addEventListener('focus', () => box.select?.());
  });

  function distribute(digits, startIndex) {
    let cursor = startIndex;
    for (const char of digits.slice(0, boxes.length - startIndex)) {
      boxes[cursor].value = char;
      cursor += 1;
    }
    sync();
    focusBox(Math.min(cursor, boxes.length - 1));
    if (sync().length === boxes.length && form) {
      // Auto-submit once all six digits are present.
      const submit = form.querySelector('button[type="submit"]');
      if (submit && !submit.disabled) submit.click();
    }
  }

  // Keep the hidden field in sync before submission and block incomplete codes.
  form?.addEventListener('submit', (event) => {
    const code = sync();
    if (code.length !== boxes.length) {
      event.preventDefault();
      const empty = boxes.find(box => !box.value) || boxes[boxes.length - 1];
      empty?.focus();
      empty?.setAttribute('aria-invalid', 'true');
      return;
    }
    const submit = form.querySelector('button[type="submit"]');
    if (submit) {
      submit.disabled = true;
      submit.classList.add('is-loading');
      submit.setAttribute('aria-busy', 'true');
    }
  });

  // Restore any old() value into the boxes and sync the hidden field.
  sync();
  if (boxes.every(box => box.value === '')) focusBox(0);
}
