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
    {{-- NON MEMBER: benefits + price strip + registration form --}}
    <div class="account-guide-box account-member-vip-card">
      <div class="account-member-vip-head">
        <span class="account-member-vip-eyebrow">PENDAFTARAN MEMBERSHIP PLANET SHOES PURWOKERTO</span>
        <span class="account-member-vip-pill">Belum Aktif</span>
      </div>
      <h2>Belum jadi member</h2>
      <p class="account-member-tagline">Gabung Jadi Member &amp; Nikmati Keuntungannya, yuk Bronets!</p>
      <div class="account-member-price-strip">
        <strong>HANYA RP 15.000</strong>
        <span>•</span>
        <span>Berlaku 3 Tahun</span>
      </div>
      <ul class="account-member-benefits">
        <li>
          <svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4L16 6"/></svg>
          <div><strong>Kumpulkan Poin</strong><br><span>Dapatkan poin di setiap pembelian di seluruh cabang Planet Shoes.</span></div>
        </li>
        <li>
          <svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4L16 6"/></svg>
          <div><strong>Promo &amp; Diskon Eksklusif</strong><br><span>Nikmati berbagai promo ekstra dan diskon menarik khusus member.</span></div>
        </li>
        <li>
          <svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4L16 6"/></svg>
          <div><strong>Lebih Banyak Keuntungan</strong><br><span>Semakin sering belanja, semakin banyak kesempatan untuk mendapatkan berbagai penawaran spesial dari Planet Shoes.</span></div>
        </li>
      </ul>
    </div>
    @include('customer.partials.member-registration-form', [
      'formIdPrefix' => 'member-new',
      'formHeading' => 'Daftar membership',
      'formSubtitle' => 'Isi data diri, alamat, dan unggah bukti pembayaran Rp 15.000. Admin akan memverifikasi dan mengaktifkan membership selama 3 tahun.',
    ])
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
        <div><span>Biaya pendaftaran</span><strong>Rp {{ number_format((int) ($pendingApplication?->registration_fee ?? 15000), 0, ',', '.') }} · 3 Tahun</strong></div>
      </div>
      @if ($pendingApplication)
        <dl class="member-summary-list">
          <div><dt>Nama</dt><dd>{{ $pendingApplication->full_name ?? $pendingApplication->applicant_name }}</dd></div>
          @if ($pendingApplication->gender)<div><dt>Gender</dt><dd>{{ $pendingApplication->genderLabel() }}</dd></div>@endif
          @if ($pendingApplication->birth_date)<div><dt>Tanggal lahir</dt><dd>{{ $pendingApplication->birth_date->locale('id')->translatedFormat('j F Y') }}</dd></div>@endif
          <div><dt>Email</dt><dd>{{ $pendingApplication->applicant_email }}</dd></div>
          @if ($pendingApplication->applicant_phone)<div><dt>No HP</dt><dd>{{ $pendingApplication->applicant_phone }}</dd></div>@endif
          @if ($pendingApplication->address || $pendingApplication->province)
            <div>
              <dt>Alamat</dt>
              <dd>{{ collect([$pendingApplication->address, $pendingApplication->district, $pendingApplication->regency, $pendingApplication->province, $pendingApplication->postal_code])->filter()->implode(', ') }}</dd>
            </div>
          @endif
        </dl>
        @if ($pendingApplication->hasPaymentProof())
          <div class="member-submitted-proof">
            <img src="{{ route('customer.profile.member.proof', $pendingApplication) }}" alt="Bukti pembayaran membership">
            <div>
              <strong>Bukti pembayaran terunggah</strong>
              <p>{{ $pendingApplication->payment_proof_original_name ?: 'Bukti pembayaran Rp 15.000' }}</p>
              <a class="account-btn account-btn-outline member-proof-btn" href="{{ route('customer.profile.member.proof', $pendingApplication) }}" target="_blank" rel="noopener">Lihat ukuran penuh</a>
            </div>
          </div>
        @endif
      @endif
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
    </div>
    {{-- Reapplication uses the same form partial as a fresh registration. --}}
    @include('customer.partials.member-registration-form', [
      'formIdPrefix' => 'member-reapply',
      'formHeading' => 'Ajukan ulang membership',
      'formSubtitle' => 'Perbaiki data dan unggah kembali bukti pembayaran Rp 15.000 untuk mengirim permohonan baru.',
    ])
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

  {{-- ACTIVE member card (clean flat black-yellow, no gradient) --}}
  @if ($isMember)
    <div class="account-member-card is-clean-flat">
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
  @php
    $historyActionLabels = [
      'applied' => 'Diajukan',
      'approved' => 'Disetujui',
      'rejected' => 'Ditolak',
      'suspended' => 'Ditangguhkan',
      'reactivated' => 'Diaktifkan kembali',
      'extended' => 'Diperpanjang',
    ];
    $historyStatusLabels = [
      'none' => 'Belum aktif',
      'pending' => 'Menunggu verifikasi',
      'active' => 'Aktif',
      'rejected' => 'Ditolak',
      'suspended' => 'Ditangguhkan',
      'expired' => 'Kedaluwarsa',
    ];
    $benefitStatusLabels = [
      'granted' => 'Diberikan',
      'used' => 'Digunakan',
      'delivered' => 'Diterima',
    ];
  @endphp
  <div class="account-card account-card-flush">
    <div class="account-history-header"><h2>Riwayat membership</h2></div>
    @forelse ($membershipHistories as $history)
      @php
        $actionLabel = $historyActionLabels[$history->action] ?? ucfirst((string) $history->action);
        $fromLabel = $history->from_status ? ($historyStatusLabels[$history->from_status] ?? ucfirst((string) $history->from_status)) : null;
        $toLabel = $history->to_status ? ($historyStatusLabels[$history->to_status] ?? ucfirst((string) $history->to_status)) : null;
      @endphp
      <div class="account-history-row">
        <div class="account-history-body">
          <p class="account-history-title">{{ $actionLabel }}@if($fromLabel && $toLabel) ({{ $fromLabel }} → {{ $toLabel }})@endif</p>
          @if ($history->note)
            <p class="account-history-meta">{{ $history->note }}</p>
          @endif
        </div>
        <span class="account-history-date">{{ $history->created_at?->locale('id')->translatedFormat('j F Y') }}</span>
      </div>
    @empty
      <div class="account-history-row">
        <p class="account-footnote">Riwayat membership belum tersedia.</p>
      </div>
    @endforelse
  </div>
  <div class="account-card account-card-flush">
    <div class="account-history-header"><h2>Riwayat poin loyalitas</h2></div>
    @forelse (($loyaltyEntries ?? collect()) as $entry)
      <div class="account-history-row">
        <div class="account-history-body">
          <p class="account-history-title">{{ $entry->typeLabel() }} · {{ $entry->points > 0 ? '+' : '' }}{{ number_format($entry->points, 0, ',', '.') }} poin</p>
          <p class="account-history-meta">{{ $entry->note }} · Saldo {{ number_format($entry->balance_after, 0, ',', '.') }} poin</p>
        </div>
        <span class="account-history-date">{{ $entry->created_at?->locale('id')->translatedFormat('j F Y') }}</span>
      </div>
    @empty
      <div class="account-history-row">
        <p class="account-footnote">Belum ada pergerakan poin. Poin didapat dari setiap pesanan yang lunas.</p>
      </div>
    @endforelse
  </div>
  <div class="account-card account-card-flush">
    <div class="account-history-header"><h2>Riwayat benefit</h2></div>
    @forelse ($giftClaims as $claim)
      <div class="account-history-row">
        <div class="account-history-body">
          <p class="account-history-title">{{ $claim->program?->name ?? 'Benefit member' }}</p>
          <p class="account-history-meta">{{ $benefitStatusLabels[$claim->status] ?? ucfirst((string) $claim->status) }}</p>
        </div>
        <span class="account-history-date">{{ $claim->created_at?->locale('id')->translatedFormat('j F Y') }}</span>
      </div>
    @empty
      <div class="account-history-row">
        <p class="account-footnote">Riwayat benefit belum tersedia pada sistem.</p>
      </div>
    @endforelse
  </div>
</section>
