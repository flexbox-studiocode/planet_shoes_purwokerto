<dialog class="payment-proof-lightbox" data-payment-proof-lightbox aria-labelledby="payment-proof-lightbox-title">
  <div class="payment-proof-lightbox-head">
    <div>
      <strong id="payment-proof-lightbox-title" data-proof-lightbox-name>Bukti pembayaran</strong>
      <small data-proof-lightbox-time></small>
    </div>
    <button type="button" class="button" data-proof-lightbox-close>Tutup</button>
  </div>
  <div class="payment-proof-lightbox-layout">
    <div class="payment-proof-lightbox-body">
      <img data-proof-lightbox-image alt="Bukti pembayaran diperbesar">
    </div>
    <aside class="payment-proof-lightbox-meta" aria-label="Detail bukti pembayaran">
      <dl>
        <div><dt>Metode</dt><dd data-proof-lightbox-method>—</dd></div>
        <div><dt>Nominal</dt><dd data-proof-lightbox-amount>—</dd></div>
        <div><dt>Status verifikasi</dt><dd data-proof-lightbox-status>—</dd></div>
        <div><dt>Nama pengirim</dt><dd data-proof-lightbox-sender>—</dd></div>
        <div><dt>Bank / e-wallet</dt><dd data-proof-lightbox-provider>—</dd></div>
        <div><dt>WhatsApp pembayar</dt><dd data-proof-lightbox-whatsapp>—</dd></div>
      </dl>
      <a class="button payment-proof-lightbox-wa" data-proof-lightbox-wa target="_blank" rel="noopener noreferrer" hidden>Hubungi via WhatsApp</a>
    </aside>
  </div>
  <div class="payment-proof-lightbox-actions">
    <button type="button" class="button" data-proof-zoom="out" aria-label="Perkecil bukti">−</button>
    <span class="payment-proof-lightbox-zoom" data-proof-lightbox-zoom-label aria-live="polite">100%</span>
    <button type="button" class="button" data-proof-zoom="in" aria-label="Perbesar bukti">+</button>
  </div>
</dialog>
<script>
  (() => {
    const dialog = document.querySelector('[data-payment-proof-lightbox]');
    if (!dialog) return;
    const image = dialog.querySelector('[data-proof-lightbox-image]');
    const zoomLabel = dialog.querySelector('[data-proof-lightbox-zoom-label]');
    const waLink = dialog.querySelector('[data-proof-lightbox-wa]');
    let zoom = 1;
    const setText = (selector, value) => {
      const target = dialog.querySelector(selector);
      if (target) target.textContent = value && String(value).trim() !== '' ? value : '—';
    };
    const applyZoom = () => {
      image.style.transform = `scale(${zoom})`;
      if (zoomLabel) zoomLabel.textContent = `${Math.round(zoom * 100)}%`;
    };
    const close = () => {
      if (typeof dialog.close === 'function') dialog.close();
      else dialog.removeAttribute('open');
    };
    const open = (button) => {
      zoom = 1;
      image.src = button.dataset.proofPreview || '';
      image.alt = button.dataset.proofName ? `Bukti pembayaran ${button.dataset.proofName}` : 'Bukti pembayaran diperbesar';
      applyZoom();
      setText('[data-proof-lightbox-name]', button.dataset.proofName || 'Bukti pembayaran');
      setText('[data-proof-lightbox-time]', button.dataset.proofTime || '');
      setText('[data-proof-lightbox-method]', button.dataset.proofMethod || '');
      setText('[data-proof-lightbox-amount]', button.dataset.proofAmount || '');
      setText('[data-proof-lightbox-status]', button.dataset.proofStatus || '');
      setText('[data-proof-lightbox-sender]', button.dataset.proofSender || '');
      setText('[data-proof-lightbox-provider]', button.dataset.proofProvider || '');
      setText('[data-proof-lightbox-whatsapp]', button.dataset.proofWhatsapp || '');
      if (waLink) {
        if (button.dataset.proofWhatsappUrl) {
          waLink.href = button.dataset.proofWhatsappUrl;
          waLink.hidden = false;
        } else {
          waLink.removeAttribute('href');
          waLink.hidden = true;
        }
      }
      if (typeof dialog.showModal === 'function') {
        if (!dialog.open) dialog.showModal();
      } else {
        dialog.setAttribute('open', '');
      }
    };
    document.querySelectorAll('[data-proof-preview]').forEach((button) => {
      button.addEventListener('click', () => open(button));
    });
    dialog.querySelector('[data-proof-lightbox-close]')?.addEventListener('click', close);
    dialog.querySelectorAll('[data-proof-zoom]').forEach((button) => {
      button.addEventListener('click', () => {
        zoom = Math.max(1, Math.min(3, zoom + (button.dataset.proofZoom === 'in' ? .25 : -.25)));
        applyZoom();
      });
    });
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) close();
    });
  })();
</script>
