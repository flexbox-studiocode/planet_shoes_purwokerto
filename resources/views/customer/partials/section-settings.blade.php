<section class="account-panel" data-account-panel="pengaturan" aria-labelledby="heading-pengaturan" @if ($initialSection !== 'pengaturan') hidden @endif>
  <header class="account-panel-header">
    <h1 id="heading-pengaturan">Pengaturan akun</h1>
    <p>Atur preferensi dan keamanan akun sesuai kebutuhanmu.</p>
  </header>

  <form class="account-card" data-preferences-form data-backend-contract="customer-preferences" novalidate>
    <h2>Preferensi akun</h2>

    <div class="account-input-group">
      <label for="settings-language">Bahasa tampilan</label>
      <select id="settings-language" name="display_language" data-language-select>
        <option value="id">Bahasa Indonesia</option>
        <option value="en">English</option>
      </select>
    </div>

    <div class="account-notif-section">
      <h3>Notifikasi</h3><p class="account-helper-text">Preferensi disimpan di perangkat ini. Pengiriman notifikasi mengikuti layanan yang tersedia.</p>

      <div class="account-switch-row">
        <div>
          <p class="account-switch-title">Pembaruan pesanan</p>
          <p class="account-switch-desc">Info pembayaran, proses pesanan, dan pengiriman melalui email.</p>
        </div>
        <div class="account-switch-control">
          <span class="account-switch-label" data-switch-label="notify_orders">Aktif</span>
          <button type="button" class="account-switch" role="switch" aria-checked="true" aria-label="Pembaruan pesanan" data-pref-switch="notify_orders">
            <span class="account-switch-thumb" aria-hidden="true"></span>
          </button>
        </div>
      </div>

      <div class="account-switch-row">
        <div>
          <p class="account-switch-title">Benefit member</p>
          <p class="account-switch-desc">Pemberitahuan saat admin memberikan diskon atau hadiah.</p>
        </div>
        <div class="account-switch-control">
          <span class="account-switch-label" data-switch-label="notify_member">Aktif</span>
          <button type="button" class="account-switch" role="switch" aria-checked="true" aria-label="Benefit member" data-pref-switch="notify_member">
            <span class="account-switch-thumb" aria-hidden="true"></span>
          </button>
        </div>
      </div>

      <div class="account-switch-row">
        <div>
          <p class="account-switch-title">Promo &amp; kabar terbaru</p>
          <p class="account-switch-desc">Penawaran produk dan informasi kegiatan Planet Shoes.</p>
        </div>
        <div class="account-switch-control">
          <span class="account-switch-label" data-switch-label="notify_promo">Nonaktif</span>
          <button type="button" class="account-switch" role="switch" aria-checked="false" aria-label="Promo &amp; kabar terbaru" data-pref-switch="notify_promo">
            <span class="account-switch-thumb" aria-hidden="true"></span>
          </button>
        </div>
      </div>
    </div>

    <div class="account-action-bar account-action-bar-end">
      <div class="account-action-buttons">
        <button type="submit" class="account-btn account-btn-primary account-btn-sm">Simpan preferensi</button>
      </div>
    </div>
  </form>

  <section class="account-card"><h2>Privasi &amp; cookie</h2><p class="account-helper-text">Kelola pilihan analytics untuk browser ini dan baca <a class="text-link" href="/kebijakan-privasi">Kebijakan Privasi</a>.</p><button type="button" class="account-btn account-btn-secondary" data-cookie-settings>Pengaturan Cookie</button></section>

  <form class="account-card" method="post" action="{{ route('customer.password.change') }}" data-password-form>
    @csrf
    @method('PUT')

    <div class="account-card-header">
      <h2>Ubah kata sandi</h2>
      <p>Gunakan kata sandi yang berbeda dari akun lain untuk menjaga keamananmu.</p>
    </div>

    <div class="account-card-fields account-card-fields-compact">
      <div class="account-input-group">
        <label for="account-current-password">Kata sandi saat ini</label>
        <div class="account-pw-field">
          <input id="account-current-password" name="current_password" type="password" placeholder="Masukkan kata sandi saat ini" autocomplete="current-password" required>
          <button type="button" class="account-pw-toggle" data-pw-toggle="account-current-password" aria-pressed="false" aria-label="Tampilkan kata sandi saat ini">Lihat</button>
        </div>
      </div>

      <div class="account-input-row">
        <div class="account-input-group">
          <label for="account-new-password">Kata sandi baru</label>
          <div class="account-pw-field">
            <input id="account-new-password" name="password" type="password" placeholder="Minimal 8 karakter" autocomplete="new-password" minlength="8" required>
            <button type="button" class="account-pw-toggle" data-pw-toggle="account-new-password" aria-pressed="false" aria-label="Tampilkan kata sandi baru">Lihat</button>
          </div>
          <div class="password-policy" data-password-policy="account-new-password">
            <div class="policy-strength"><span class="policy-strength-bar" data-policy-bar></span></div>
            <ul class="policy-checklist" data-policy-checks aria-label="Persyaratan kata sandi"></ul>
          </div>
        </div>

        <div class="account-input-group">
          <label for="account-new-password-confirm">Konfirmasi kata sandi baru</label>
          <div class="account-pw-field">
            <input id="account-new-password-confirm" name="password_confirmation" type="password" placeholder="Ulangi kata sandi baru" autocomplete="new-password" minlength="8" required>
            <button type="button" class="account-pw-toggle" data-pw-toggle="account-new-password-confirm" aria-pressed="false" aria-label="Tampilkan konfirmasi kata sandi baru">Lihat</button>
          </div>
        </div>
      </div>
    </div>

    <p class="account-helper-text">Gunakan minimal 8 karakter dengan huruf besar, huruf kecil, angka, dan simbol. Kata sandi yang berbeda dari akun lain lebih aman.</p>

    <div class="account-action-bar account-action-bar-end">
      <div class="account-action-buttons">
        <button type="submit" class="account-btn account-btn-primary account-btn-sm">Simpan kata sandi</button>
      </div>
    </div>
  </form>

  <div class="account-session-banner">
    <div>
      <h2>Selesai menggunakan perangkat bersama?</h2>
      <p>Keluar dari akun untuk menjaga data pribadi dan pesananmu.</p>
    </div>
    <a href="#keluar" class="account-btn account-btn-dark account-btn-sm" data-account-nav="keluar">Keluar akun</a>
  </div>

  <section class="account-card account-danger-zone" aria-labelledby="heading-danger-zone" data-danger-zone>
    <div class="account-card-header">
      <h2 id="heading-danger-zone">Zona Berbahaya</h2>
      <p>Menghapus akun akan mengakhiri akses Anda ke akun Planet Shoes. Tindakan ini perlu dikonfirmasi dan dapat berdampak pada akses ke data akun.</p>
    </div>

    <div class="account-action-bar account-action-bar-end">
      <div class="account-action-buttons">
        <button type="button" class="account-btn account-btn-danger account-btn-sm" data-delete-account-open data-confirm-url="{{ route('customer.account.destroy.confirm') }}" aria-haspopup="dialog">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
          <span>Hapus akun saya</span>
        </button>
      </div>
    </div>
  </section>

  {{-- Modal konfirmasi penghapusan akun --}}
  <div class="account-modal" id="delete-account-modal" role="dialog" aria-modal="true" aria-labelledby="delete-account-title" aria-describedby="delete-account-desc" hidden data-delete-account-modal>
    <div class="account-modal-backdrop" data-delete-account-cancel></div>
    <div class="account-modal-panel">
      <header class="account-modal-header">
        <h3 id="delete-account-title">Yakin ingin menghapus akun?</h3>
        <p id="delete-account-desc">Tindakan ini akan memproses penghapusan akun Planet Shoes Anda. Pastikan Anda memahami konsekuensinya.</p>
      </header>

      <div class="account-modal-body">
        <dl class="account-delete-summary">
          <div><dt>Nama akun</dt><dd>{{ $customer->name }}</dd></div>
          <div><dt>Email akun</dt><dd>{{ $customer->email }}</dd></div>
        </dl>

        <form id="delete-account-form" method="post" action="{{ route('customer.account.destroy') }}" data-delete-account-form novalidate>
          @csrf
          @method('DELETE')
          <div class="account-input-group">
            <label for="delete-account-password">Kata sandi</label>
            <div class="account-pw-field">
              <input id="delete-account-password" name="password" type="password" autocomplete="current-password" placeholder="Masukkan kata sandi untuk konfirmasi" required>
              <button type="button" class="account-pw-toggle" data-pw-toggle="delete-account-password" aria-pressed="false" aria-label="Tampilkan kata sandi">Lihat</button>
            </div>
            <p class="account-helper-text">Diperlukan untuk memastikan ini benar-benar Anda.</p>
          </div>

          <p class="account-delete-countdown" data-delete-countdown aria-live="polite">Tombol hapus aktif dalam <strong data-delete-countdown-seconds>5</strong> detik…</p>
        </form>
      </div>

      <footer class="account-modal-footer">
        <button type="button" class="account-btn account-btn-outline account-btn-sm" data-delete-account-cancel>Batal</button>
        <button type="submit" form="delete-account-form" class="account-btn account-btn-danger account-btn-sm" data-delete-account-submit disabled>Hapus akun</button>
      </footer>
    </div>
  </div>
</section>
