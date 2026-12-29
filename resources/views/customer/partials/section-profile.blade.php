<section class="account-panel" data-account-panel="profil" aria-labelledby="heading-profil" @if ($initialSection !== 'profil') hidden @endif>
  <header class="account-panel-header">
    <div class="account-panel-title-row">
      <h1 id="heading-profil">Profil saya</h1>
      @if ($isMember)
        <span class="account-profile-status-pill">@include('partials.member-crown-mark', ['size' => 16, 'decorative' => true])<span>{{ $memberCode }}</span></span>
      @else
        <span class="account-profile-status-pill is-regular">Akun Reguler</span>
      @endif
    </div>
    <p>{{ $isMember ? 'Diskon otomatis dan perolehan poin aktif pada akunmu.' : 'Kelola informasi pribadi agar pengalaman belanjamu semakin mudah.' }}</p>
  </header>

  <form class="account-card" method="post" action="{{ route('customer.profile.update') }}" data-profile-form>
    @csrf
    @method('PUT')

    <div class="account-card-header">
      <h2>Data pribadi</h2>
      <p>Pastikan nama dan kontakmu sudah sesuai.</p>
    </div>

    <div class="account-card-fields">
      <div class="account-input-group">
        <label for="profile-name">Nama lengkap</label>
        <input id="profile-name" name="name" type="text" value="{{ old('name', $customer->name) }}" autocomplete="name" required>
      </div>

      <div class="account-input-group">
        <label for="profile-password">Kata sandi saat ini (hanya saat mengganti email)</label>
        <input id="profile-password" name="current_password" type="password" autocomplete="current-password">
      </div>

      <div class="account-input-row">
        <div class="account-input-group">
          <label for="profile-email">Email</label>
          <input id="profile-email" name="email" type="email" value="{{ old('email', $customer->email) }}" autocomplete="email" required>
        </div>

        <div class="account-input-group">
          <label for="profile-phone">Nomor WhatsApp</label>
          <input id="profile-phone" name="phone" type="tel" value="{{ old('phone', $customer->phone) }}" placeholder="0812 0000 0000" autocomplete="tel">
        </div>
      </div>

      <div class="account-input-row">
        <div class="account-input-group">
          <label for="profile-birth-date">Tanggal lahir (opsional)</label>
          <div class="account-date-wrap" data-empty="true">
            <input id="profile-birth-date" name="birth_date" type="date" data-profile-local="birth_date" aria-describedby="profile-local-note" title="Format tanggal: TTTT-BB-HH">
            <span class="account-date-placeholder" aria-hidden="true">HH/BB/TTTT</span>
            <img src="{{ asset('assets/a68bbf7750d2b36c.svg') }}" alt="" width="18" height="18" aria-hidden="true">
          </div>
        </div>

        <div class="account-input-group">
          <label for="profile-locale">Bahasa</label>
          <select id="profile-locale" name="locale" data-profile-local="locale" data-language-select>
            <option value="id">Bahasa Indonesia</option>
            <option value="en">English</option>
          </select>
        </div>
      </div>
    </div>

    <div class="account-action-bar">
      <p id="profile-local-note">Nama, email, dan kontak disimpan di akun. Tanggal lahir dan bahasa disimpan pada perangkat ini.</p>
      <div class="account-action-buttons">
        <button type="button" class="account-btn account-btn-outline" data-profile-reset>Batal</button>
        <button type="submit" class="account-btn account-btn-primary">Simpan perubahan</button>
      </div>
    </div>
  </form>

  <div class="account-card account-card-inline">
    <div class="account-card-inline-copy">
      <h2>Keamanan akun</h2>
      <p>Jaga akunmu tetap aman dengan memperbarui kata sandi secara berkala.</p>
    </div>
    <a href="#pengaturan" class="account-btn account-btn-outline" data-account-nav="pengaturan" data-focus-target="account-current-password">Ubah kata sandi</a>
  </div>

  <div class="account-member-banner is-clean-flat">
    <div class="account-member-banner-copy">
      <p class="account-banner-eyebrow">
        @if ($isMember)
          @include('partials.member-crown-mark', ['size' => 16, 'decorative' => true])
        @endif
        <span>MEMBER PLANET SHOES</span>
      </p>
      @if ($isMember)
        <h2>{{ number_format((int) $customer->membership_points, 0, ',', '.') }} Poin @if ($customer->membership_ends_at)· Berlaku s.d. {{ $customer->membership_ends_at->locale('id')->translatedFormat('j F Y') }}@endif</h2>
        <p>ID Member {{ $memberCode }} · Lihat riwayat poin dan benefit member.</p>
      @else
        <h2>Status reguler · ID akun {{ $memberCode }}</h2>
        <p>Gabung member Rp 15.000 (3 tahun) untuk diskon khusus dan poin tiap transaksi.</p>
      @endif
    </div>
    <a href="#member" class="account-btn account-btn-primary" data-account-nav="member">{{ $isMember ? 'Lihat benefit member' : 'Daftar member' }}</a>
  </div>
</section>
