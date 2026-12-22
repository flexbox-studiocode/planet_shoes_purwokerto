<div class="account-demo-notice account-demo-inbox">
  <span class="account-demo-label">Simulasi email masuk</span>
  <p>Tujuan <span data-demo-email translate="no">—</span></p>
  <output data-demo-code class="account-demo-code" aria-label="Kode demo" translate="no">——————</output>
  <p>Email tidak benar-benar dikirim. Gunakan kode demo di atas.</p>
</div>
<form class="account-form" data-demo-form method="post" action="#">
  <div class="account-field">
    <label for="demo-otp">Kode verifikasi</label>
    <div class="account-otp-control">
      <div class="account-otp-slots" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span><span></span></div>
      <input id="demo-otp" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" aria-describedby="demo-otp-hint demo-otp-error" required>
    </div>
    <p id="demo-otp-hint" class="account-field-hint">Berlaku selama <time data-demo-expiry translate="no">10:00</time></p>
    <p id="demo-otp-error" class="account-field-error" role="alert" hidden></p>
  </div>
  <button class="button account-submit" type="submit" disabled>Verifikasi kode</button>
</form>
<div class="account-demo-resend">
  <p>Belum menerima kode?</p>
  <button class="text-button" type="button" data-demo-resend disabled>Kirim ulang kode</button>
  <span data-demo-countdown class="account-field-hint" translate="no">01:00</span>
</div>
<p class="account-status" data-demo-status role="status" hidden></p>
<noscript><p class="account-status account-errors">Aktifkan JavaScript untuk menjalankan simulasi ini.</p></noscript>
