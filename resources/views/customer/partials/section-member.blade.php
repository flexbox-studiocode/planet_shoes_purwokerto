@php
  $membershipService = app(\App\Services\Member\MembershipService::class);
  $membershipStatus = $customer->membership_status;
  $isMember = $customer->isMember();
  $pendingApplication = $membershipStatus === 'pending' ? $membershipApplication : null;
  $rejectedApplication = $membershipStatus === 'rejected' ? $membershipApplication : null;
@endphp
<section class="account-panel" data-account-panel="member" aria-labelledby="heading-member" @if ($initialSection !== 'member') hidden @endif>
  <header class="account-panel-header"><h1 id="heading-member">Member Planet Shoes</h1><p>Informasi keanggotaan dan benefit dari Planet Shoes.</p></header>

  @if ($membershipStatus === null || $membershipStatus === '')
    {{-- NON MEMBER: benefits + terms + registration form --}}
    <div class="account-guide-box account-member-vip-card">
      <div class="account-member-vip-head">
        <span class="account-member-vip-eyebrow">PLANET SHOES MEMBER</span>
        <span class="account-member-vip-pill">Belum Aktif</span>
      </div>
      <h2>Belum jadi member</h2>
      <p>Daftar membership Planet Shoes untuk mendapatkan diskon dan hadiah aksesoris khusus member. Pendaftaran diverifikasi manual oleh admin kami.</p>
      <ul class="account-member-benefits">
        <li><svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4L16 6"/></svg><span>Diskon khusus member untuk setiap transaksi yang memenuhi syarat.</span></li>
        <li><svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4L16 6"/></svg><span>Hadiah aksesoris pilihan dari Planet Shoes.</span></li>
        <li><svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4L16 6"/></svg><span>Prioritas informasi promo dan event komunitas.</span></li>
      </ul>
    </div>
    <div class="account-card account-card-spacious">
      <div class="account-card-header">
        <h2>Daftar membership</h2>
        <p>Isi data di bawah untuk mengajukan permohonan membership. Admin akan memverifikasi dan menyetujui permohonanmu.</p>
      </div>
      <form method="post" action="{{ route('customer.profile.member.register') }}" class="account-card-fields">
        @csrf
        <div class="account-input-group">
          <label for="member-full-name">Nama lengkap</label>
          <input id="member-full-name" name="full_name" type="text" value="{{ old('full_name', $customer->name) }}" required maxlength="255">
          @if ($errors->has('full_name'))<p class="account-field-status" role="alert">{{ $errors->first('full_name') }}</p>@endif
        </div>
        <div class="account-input-group">
          <label for="member-identity">Nomor identitas (KTP/SIM) — opsional</label>
          <input id="member-identity" name="identity_number" type="text" value="{{ old('identity_number') }}" maxlength="64">
        </div>
        <div class="account-input-group">
          <label for="member-address">Alamat domisili — opsional</label>
          <textarea id="member-address" name="address" rows="2" maxlength="500">{{ old('address') }}</textarea>
        </div>
        <div class="account-input-group">
          <label for="member-note">Catatan tambahan — opsional</label>
          <textarea id="member-note" name="note" rows="2" maxlength="1000">{{ old('note') }}</textarea>
        </div>
        <label class="account-inline-check">
          <input type="checkbox" name="terms" value="1" @checked(old('terms')) required>
          <span>Saya menyetujui syarat dan ketentuan membership Planet Shoes.</span>
        </label>
        @if ($errors->has('terms'))<p class="account-field-status" role="alert">{{ $errors->first('terms') }}</p>@endif
        @if ($errors->has('membership'))<p class="account-field-status" role="alert">{{ $errors->first('membership') }}</p>@endif
        <div class="account-action-bar account-action-bar-end">
          <button class="account-btn account-btn-primary" type="submit">Kirim permohonan</button>
        </div>
      </form>
    </div>
  @elseif ($membershipStatus === 'pending')
    {{-- PENDING: waiting admin approval --}}
    <div class="account-card account-card-spacious">
      <div class="account-card-header">
        <h2>Permohonan menunggu persetujuan</h2>
        <p>Permohonan membership kamu sudah kami terima dan sedang diverifikasi oleh admin.</p>
      </div>
      <div class="account-gift-meta-grid">
        <div><span>Nomor permohonan</span><strong>{{ $pendingApplication?->application_number ?? '—' }}</strong></div>
        <div><span>Tanggal pengajuan</span><strong>{{ $pendingApplication?->submitted_at?->locale('id')->translatedFormat('j F Y') ?? '—' }}</strong></div>
      </div>
      <p class="account-footnote">Kami akan memberi tahu kamu begitu permohonan disetujui. Kamu tidak perlu mengajukan permohonan ulang.</p>
    </div>
  @elseif ($membershipStatus === 'rejected')
    {{-- REJECTED: reason + reapply --}}
    <div class="account-card account-card-spacious">
      <div class="account-card-header">
        <h2>Permohonan ditolak</h2>
        <p>Maaf, permohonan membership kamu belum dapat kami setujui.</p>
      </div>
      <div class="account-gift-meta-grid">
        <div><span>Nomor permohonan</span><strong>{{ $rejectedApplication?->application_number ?? '—' }}</strong></div>
        <div><span>Tanggal keputusan</span><strong>{{ $rejectedApplication?->decided_at?->locale('id')->translatedFormat('j F Y') ?? '—' }}</strong></div>
      </div>
      @if ($rejectedApplication?->rejection_reason)
        <div class="account-info-box"><h3>Alasan penolakan</h3><p>{{ $rejectedApplication->rejection_reason }}</p></div>
      @endif
      <p class="account-footnote">Kamu dapat mengajukan ulang permohonan membership kapan saja.</p>
      <div class="account-action-bar account-action-bar-end">
        <a class="account-btn account-btn-outline" href="{{ route('customer.profile') }}#member" data-account-nav="member">Ajukan ulang permohonan</a>
      </div>
    </div>
    {{-- Reapplication uses the same form as a fresh registration. --}}
    <div class="account-card account-card-spacious">
      <div class="account-card-header">
        <h2>Ajukan ulang membership</h2>
        <p>Isi data di bawah untuk mengirim permohonan baru.</p>
      </div>
      <form method="post" action="{{ route('customer.profile.member.register') }}" class="account-card-fields">
        @csrf
        <div class="account-input-group">
          <label for="member-full-name">Nama lengkap</label>
          <input id="member-full-name" name="full_name" type="text" value="{{ old('full_name', $customer->name) }}" required maxlength="255">
          @if ($errors->has('full_name'))<p class="account-field-status" role="alert">{{ $errors->first('full_name') }}</p>@endif
        </div>
        <div class="account-input-group">
          <label for="member-identity">Nomor identitas (KTP/SIM) — opsional</label>
          <input id="member-identity" name="identity_number" type="text" value="{{ old('identity_number') }}" maxlength="64">
        </div>
        <div class="account-input-group">
          <label for="member-address">Alamat domisili — opsional</label>
          <textarea id="member-address" name="address" rows="2" maxlength="500">{{ old('address') }}</textarea>
        </div>
        <div class="account-input-group">
          <label for="member-note">Catatan tambahan — opsional</label>
          <textarea id="member-note" name="note" rows="2" maxlength="1000">{{ old('note') }}</textarea>
        </div>
        <label class="account-inline-check">
          <input type="checkbox" name="terms" value="1" @checked(old('terms')) required>
          <span>Saya menyetujui syarat dan ketentuan membership Planet Shoes.</span>
        </label>
        @if ($errors->has('terms'))<p class="account-field-status" role="alert">{{ $errors->first('terms') }}</p>@endif
        @if ($errors->has('membership'))<p class="account-field-status" role="alert">{{ $errors->first('membership') }}</p>@endif
        <div class="account-action-bar account-action-bar-end">
          <button class="account-btn account-btn-primary" type="submit">Kirim permohonan</button>
        </div>
      </form>
    </div>
  @elseif ($membershipStatus === 'expired')
    {{-- EXPIRED --}}
    <div class="account-card account-card-spacious">
      <div class="account-card-header">
        <h2>Masa membership habis</h2>
        <p>Masa berlaku membership kamu sudah berakhir pada {{ $customer->membership_ends_at?->locale('id')->translatedFormat('j F Y') ?? '—' }}.</p>
      </div>
      <p class="account-footnote">Hubungi admin Planet Shoes untuk memperpanjang masa berlaku membership kamu.</p>
      <div class="account-action-bar account-action-bar-end">
        <a class="account-btn account-btn-primary" href="/kontak">Hubungi admin</a>
      </div>
    </div>
  @elseif ($membershipStatus === 'suspended')
    {{-- SUSPENDED --}}
    <div class="account-card account-card-spacious">
      <div class="account-card-header">
        <h2>Membership dinonaktifkan sementara</h2>
        <p>Membership kamu sedang dinonaktifkan oleh admin. Hubungi admin untuk informasi lebih lanjut.</p>
      </div>
      <div class="account-action-bar account-action-bar-end">
        <a class="account-btn account-btn-primary" href="/kontak">Hubungi admin</a>
      </div>
    </div>
  @endif

  {{-- ACTIVE member card (premium black-yellow) --}}
  @if ($isMember)
    <div class="account-member-card">
      <div class="account-member-card-top">
        <p class="account-banner-eyebrow">PLANET SHOES / MEMBER</p>
        <span class="account-yellow-pill">Member aktif</span>
      </div>
      <h2 class="account-member-card-name">{{ $customer->name }}</h2>
      <div class="account-member-card-meta">
        <div><span>Nomor member</span><strong>{{ $memberCode }}</strong></div>
        <div><span>Mulai</span><strong>{{ $customer->membership_starts_at?->locale('id')->translatedFormat('j F Y') ?? '—' }}</strong></div>
        <div><span>Berlaku s.d.</span><strong>{{ $customer->membership_ends_at?->locale('id')->translatedFormat('j F Y') ?? '—' }}</strong></div>
        <div><span>Poin</span><strong>{{ number_format((int) $customer->membership_points, 0, ',', '.') }}</strong></div>
      </div>
    </div>
  @else
    <div class="account-member-hero">
      <div class="account-member-hero-left"><p class="account-banner-eyebrow">PLANET SHOES / MEMBER</p><h2>{{ $customer->name }}</h2><p class="account-member-meta">ID akun {{ $memberCode }} · Bergabung {{ $joinedDate }}</p></div>
      <div class="account-member-hero-right"><span class="account-yellow-pill">{{ $customer->membershipStatusLabel() }}</span><p class="account-member-benefit-count">{{ number_format((int) $customer->membership_points, 0, ',', '.') }} poin</p>@if($customer->membership_ends_at)<p class="account-member-note">Berlaku s.d. {{ $customer->membership_ends_at->locale('id')->translatedFormat('j F Y') }}</p>@endif</div>
    </div>
  @endif

  <div class="account-subsection">
    <div class="account-subsection-header"><h2>Benefit untukmu</h2></div>
    <div class="account-benefit-grid">
      <article class="account-benefit-card">
        <span class="account-soft-badge">DISKON MEMBER</span>
        <h3>Informasi diskon</h3>
        @if ($isMember && $activeDiscountProgram && in_array($activeDiscountProgram->type, ['discount_percent','discount_fixed']))
          <p>{{ $activeDiscountProgram->name }}: {{ $activeDiscountProgram->type === 'discount_percent' ? rtrim(rtrim($activeDiscountProgram->value,'0'),'.').'% diskon' : 'Rp '.number_format((float) $activeDiscountProgram->value,0,',','.').' potongan' }}@if($activeDiscountProgram->minimum_purchase) (min. Rp {{ number_format((float) $activeDiscountProgram->minimum_purchase,0,',','.') }})@endif.</p>
          <p class="account-benefit-status">Diskon otomatis diterapkan saat checkout.</p>
        @else
          <p>Konfirmasi benefit dan syarat diskon dengan admin Planet Shoes.</p>
          <p class="account-benefit-status">Belum ada diskon terverifikasi untuk akun ini.</p>
        @endif
        <a href="/kontak" class="account-btn account-btn-outline account-btn-block">Tanya diskon member</a>
      </article>
      <article class="account-benefit-card">
        <span class="account-soft-badge is-muted">HADIAH AKSESORIS</span>
        <h3>Informasi hadiah</h3>
        <p class="account-benefit-status">{{ $giftClaims->count() ? $giftClaims->count().' hadiah tercatat.' : 'Belum ada alokasi hadiah terverifikasi.' }}</p>
        <a href="#hadiah" class="account-btn account-btn-outline account-btn-block" data-account-nav="hadiah">Lihat informasi hadiah</a>
      </article>
    </div>
  </div>
  <div class="account-card account-card-flush"><div class="account-history-header"><h2>Riwayat membership</h2></div>
    @forelse ($membershipHistories as $history)
      <p class="account-footnote">{{ $history->created_at?->locale('id')->translatedFormat('j F Y') }} · {{ $history->action }}@if($history->from_status && $history->to_status) ({{ $history->from_status }} → {{ $history->to_status }})@endif @if($history->note)· {{ $history->note }}@endif</p>
    @empty
      <p class="account-footnote">Riwayat membership belum tersedia.</p>
    @endforelse
  </div>
  <div class="account-card account-card-flush"><div class="account-history-header"><h2>Riwayat benefit</h2></div>
    @forelse ($giftClaims as $claim)
      <p class="account-footnote">{{ $claim->program->name }} · {{ $claim->status }} · {{ $claim->created_at->locale('id')->translatedFormat('j F Y') }}</p>
    @empty
      <p class="account-footnote">Riwayat benefit belum tersedia pada sistem.</p>
    @endforelse
  </div>
</section>
