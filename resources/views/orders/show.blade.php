<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="order-status" class="customer-section-one{{ request()->boolean('detail') ? ' customer-section-two' : '' }}" data-cart-cleared="{{ session('success') && str_starts_with(session('success'), 'Pesanan ') ? 'true' : 'false' }}">
@include('partials.header')
@php
  $status = $order->payment_status;
  $payment = $order->payments->sortByDesc('id')->first();
  $underReviewPayment = $order->payments->where('status', \App\Enums\PaymentStatus::UnderReview)->sortByDesc('id')->first();
  $activePaymentRaw = $underReviewPayment ?: $order->payments->where('status', \App\Enums\PaymentStatus::Pending)->sortByDesc('id')->first();
  $activePayment = $activePaymentRaw && ! $underReviewPayment && $activePaymentRaw->expires_at && $activePaymentRaw->expires_at->isPast() ? null : $activePaymentRaw;
  $attemptExpired = $activePaymentRaw !== null && $activePayment === null;
  $paid = $status === \App\Enums\PaymentStatus::Paid;
  $rejected = $status === \App\Enums\PaymentStatus::Rejected || $order->order_status === \App\Enums\OrderStatus::PaymentRejected;
  $failed = $status === \App\Enums\PaymentStatus::Failed || ($status === \App\Enums\PaymentStatus::Pending && ! $activePayment && ! $attemptExpired && $payment?->status === \App\Enums\PaymentStatus::Failed);
  $expired = $order->order_status === \App\Enums\OrderStatus::Expired || $status === \App\Enums\PaymentStatus::Expired || ($attemptExpired && ! $rejected) || ($status === \App\Enums\PaymentStatus::Pending && ! $activePayment && ! $attemptExpired && $payment?->status === \App\Enums\PaymentStatus::Expired);
  $cancelled = $order->order_status === \App\Enums\OrderStatus::Cancelled;
  $underReview = $underReviewPayment !== null || $status === \App\Enums\PaymentStatus::UnderReview || $order->order_status === \App\Enums\OrderStatus::PaymentUnderReview;
  $canRetry = ! $paid && ($status === \App\Enums\PaymentStatus::Failed || $rejected || $expired) && ! $cancelled;
  $tracking = request()->boolean('lacak') && ($paid || $order->shipment?->tracking_number);
  $detail = request()->boolean('detail');
  $deadline = $activePayment?->expires_at ?? $order->payment_deadline_at;
  $chooseMethod = ! $paid && ! $expired && ! $cancelled && ! $underReview
    && ($status === \App\Enums\PaymentStatus::Pending || $status === \App\Enums\PaymentStatus::Failed || $rejected)
    && ((! $payment && ! $failed && ! $rejected) || request()->boolean('metode'));
  $money = fn ($value) => \App\Support\Money::rupiah(\App\Support\Money::toCents($value));
  $orderLink = route('order.status', $order);
  $shipment = $order->shipment;
  $trackingLink = $shipment?->tracking_link;
  $trackingLink = is_string($trackingLink) && filter_var($trackingLink, FILTER_VALIDATE_URL) && in_array(parse_url($trackingLink, PHP_URL_SCHEME), ['http', 'https'], true) ? $trackingLink : null;
  $trackingSteps = ['Pembayaran diterima', 'Sedang diproses', 'Dalam pengiriman', 'Pesanan selesai'];
  $trackingStep = match ($order->order_status) {
    \App\Enums\OrderStatus::Completed => 4,
    \App\Enums\OrderStatus::Shipped => 3,
    \App\Enums\OrderStatus::Processing, \App\Enums\OrderStatus::ReadyToShip => 2,
    default => $paid ? 1 : 0,
  };
  $trackingBadgeClass = \App\Support\StatusPresentation::storefrontOrderBadge($order->order_status);
  $manualMethodMap = $manualMethods ?? collect();
  $allProofs = $order->payments->flatMap(fn ($p) => $p->proofs->map(fn ($pr) => ['proof' => $pr, 'payment' => $p]))->sortByDesc(fn ($row) => $row['proof']->id);
  $customerPhone = $order->customer?->phone ?: $order->recipient_phone;
  $prefilledPayerWhatsapp = \App\Support\WhatsAppNumber::normalizeIndonesian($customerPhone) ?? $customerPhone;
@endphp
@if($chooseMethod && !$detail)
  <div class="section-one-stepper"><nav class="checkout-stepper" aria-label="Progres checkout"><span class="checkout-step"><span class="checkout-step-circle">1</span>Keranjang</span><span class="checkout-step-line"></span><span class="checkout-step"><span class="checkout-step-circle">2</span>Pengiriman</span><span class="checkout-step-line"></span><span class="checkout-step is-active" aria-current="step"><span class="checkout-step-circle">3</span>Pembayaran</span></nav></div>
@endif
<main id="main" class="wrap inner-page order-status-page section-one-page">
  @if(session('success'))<p class="admin-flash" role="status">{{ session('success') }}</p>@endif
  @if($errors->any())<div class="admin-errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
  @if($detail)
    @include('orders.detail')
  @elseif($tracking)
    <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><a href="{{ $orderLink }}">Pesanan</a><span>/</span><span>Lacak pesanan</span></nav>
    <div class="page-heading"><div><h1>Tracking pesanan</h1><p class="muted">Pantau perkembangan pesananmu, mulai dari pembayaran hingga tiba di tujuan.</p></div></div>
    @unless($cancelled || $expired)
      <section class="section-one-panel order-tracking-progress">
      <div class="status-box-head"><div><p class="muted">PESANAN</p><h2>{{ $order->order_number }}</h2>@if($order->branch_id)<p class="muted">Dilayani oleh {{ $order->branchName() }}</p>@endif</div><span class="{{ $trackingBadgeClass }}">{{ $order->order_status->label() }}</span></div>
      <ol class="order-tracking-steps" aria-label="Progres pesanan">
        @foreach($trackingSteps as $label)
          <li @class(['is-complete' => $loop->iteration < $trackingStep, 'is-current' => $loop->iteration === $trackingStep]) @if($loop->iteration === $trackingStep) aria-current="step" @endif><span aria-hidden="true">{{ $loop->iteration < $trackingStep ? '✓' : $loop->iteration }}</span><strong>{{ $label }}</strong></li>
        @endforeach
      </ol>
      <div class="order-tracking-notice"><strong>{{ $order->order_status->label() }}</strong><br>{{ $shipment?->tracking_number ? 'Pantau riwayat pengiriman untuk informasi terbaru.' : 'Nomor resi akan muncul setelah paket diserahkan ke kurir.' }}</div>
      </section>
    @endunless
    <div class="section-one-tracking-grid">
      <section class="section-one-panel order-tracking-panel order-tracking-map-panel">
        <h2>Peta pengiriman</h2>
        <div class="order-tracking-map">
          @if($trackingLink)
            <p>Ikuti perkembangan paket melalui halaman pelacakan resmi kurir.</p><a class="button" href="{{ $trackingLink }}" target="_blank" rel="noopener noreferrer">Buka tracking kurir <svg class="inline-arrow-icon" viewBox="0 0 16 16" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 11.5 11.5 4.5M6 4.5h5.5V10"/></svg></a>
          @else
            <p>Peta pengiriman belum tersedia.</p><p class="muted">Lokasi paket akan ditampilkan oleh kurir setelah informasi pelacakan tersedia.</p>
          @endif
        </div>
      </section>
      <div class="order-tracking-column">
      <section class="section-one-panel order-tracking-panel">
        <h2>Informasi pengiriman</h2>
        @php
          $isInstantOrder = ($order->shipping_service === \App\Services\Shipping\InstantDeliveryProvider::SERVICE)
            || ($shipment?->isInstant());
        @endphp
        <dl class="section-six-tracking-facts">
          <div><dt>Layanan</dt><dd>{{ $isInstantOrder ? 'Instant Planet Shoes (Kurir Internal)' : ($order->shipment?->service ?? $order->shipping_service) }}</dd></div>
          @if($isInstantOrder)
            <div><dt>Status Instant</dt><dd><strong>{{ $shipment?->instantStatusLabel() ?? 'Menunggu Diproses' }}</strong></dd></div>
            @if(filled($order->shipping_rate_snapshot['etd'] ?? null) && ! $shipment?->handover_at)
              <div><dt>Perkiraan saat checkout</dt><dd>{{ $order->shipping_rate_snapshot['etd'] }}</dd></div>
            @endif
            <div><dt>Petugas pengantar</dt><dd>{{ $shipment?->assigned_courier_name ?? 'Menunggu penugasan petugas' }}</dd></div>
            @if($shipment?->handover_at)
              <div><dt>Waktu serah terima</dt><dd>{{ $shipment->handover_at->format('d M Y · H:i') }} WIB</dd></div>
            @endif
          @else
            <div><dt>Nomor resi</dt><dd><strong id="tracking-number">{{ $order->shipment?->tracking_number ?? 'Belum tersedia' }}</strong>@if($order->shipment?->tracking_number) <button type="button" class="text-button" data-copy-target="tracking-number">Salin resi</button>@endif</dd></div>
            <div><dt>Estimasi tiba</dt><dd>{{ $shipment?->estimated_delivery_at?->format('d M Y · H:i') ?? ($order->shipping_rate_snapshot['etd'] ?? 'Belum tersedia') }}</dd></div>
          @endif
          <div><dt>Tanggal dikirim</dt><dd>{{ $order->shipment?->shipped_at?->format('d M Y · H:i') ?? 'Belum tercatat' }}</dd></div>
        </dl><p class="muted">Perkembangan pengiriman mengikuti informasi yang tercatat pada pesanan.</p>
      </section>
      <section class="section-one-panel order-tracking-panel">
        <h2>Alamat pengiriman</h2><p class="muted"><strong>{{ $order->recipient_name }}</strong><br>{{ $order->address }}, {{ $order->district }}, {{ $order->city }}, {{ $order->province }} {{ $order->postal_code }}</p>
      </section>
      <section class="section-one-panel order-tracking-panel">
        <h2>Riwayat pesanan</h2><ol class="section-one-timeline">
          @forelse($order->histories->sortByDesc('created_at') as $history)
            <li><strong>{{ \App\Enums\OrderStatus::tryFrom($history->to_status)?->label() ?? $history->to_status }}</strong><time datetime="{{ $history->created_at->toIso8601String() }}">{{ $history->created_at->format('d M Y · H:i') }} WIB</time>@if($history->note)<p>{{ $history->note }}</p>@endif</li>
          @empty <li>Riwayat status belum tersedia.</li> @endforelse
        </ol>
        @if($shipment?->trackingHistories->isNotEmpty())
          <h2>Riwayat pengiriman</h2><ol class="section-one-timeline">
            @foreach($shipment->trackingHistories->sortByDesc('occurred_at') as $history)
              <li><strong>{{ $history->note ?: $history->status }}</strong>@if($history->occurred_at)<time datetime="{{ $history->occurred_at->toIso8601String() }}">{{ $history->occurred_at->format('d M Y · H:i') }} WIB</time>@endif @if($history->location)<p>{{ $history->location }}</p>@endif</li>
            @endforeach
          </ol>
        @endif
      </section>
      </div>
      <div class="order-tracking-column">
      <section class="section-one-panel order-tracking-panel">
        <h2>Ringkasan pesanan</h2><ul class="checkout-summary-items">
          @foreach($order->items as $item)
            <li class="checkout-summary-item"><div class="checkout-summary-thumb">@if($item->variant?->product?->primary_image)<img class="is-loaded" src="{{ $item->variant->product->storefront_thumbnail }}" alt="">@else @include('partials.product-placeholder', ['compact' => true])@endif</div><div class="checkout-summary-meta"><strong>{{ $item->product_name }}</strong><span>{{ collect([$item->variant_size, $item->variant_color, $item->quantity . ' item'])->filter(fn ($part) => filled($part))->implode(' · ') }}</span></div><strong class="checkout-summary-price">{{ $money($item->line_total) }}</strong></li>
          @endforeach
        </ul><div class="status-total-row"><strong>{{ $paid ? "Total dibayar" : "Total pesanan" }}</strong><strong>{{ $money($order->grand_total) }}</strong></div>
      </section>
      <section class="section-one-panel order-tracking-panel"><h2>Butuh bantuan?</h2><p class="muted">Hubungi Planet Shoes jika kamu perlu informasi pengiriman atau bantuan terkait pesananmu.</p><a class="button" href="/pengaduan?pesanan={{ urlencode($order->order_number) }}">Hubungi kami</a></section>
      <a class="button section-one-outline" href="{{ $orderLink }}?detail=1">Kembali ke detail pesanan</a>
      </div>
    </div>
  @elseif($chooseMethod)
    <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><span>Checkout</span><span>/</span><span>Pembayaran</span></nav>
    <div class="page-heading"><div><h1>Pilih pembayaran</h1><p class="muted">Periksa ringkasan pesanan sebelum melanjutkan. Batas waktu pembayaran 12 jam.</p></div></div>
    @if($rejected && $payment?->rejection_reason)
      <div class="admin-errors" role="alert"><strong>Bukti pembayaran sebelumnya ditolak:</strong> {{ $payment->rejection_reason }}. Silakan pilih metode pembayaran dan unggah bukti baru sebelum batas waktu berakhir.</div>
    @endif
    <form method="post" action="{{ route('order.payment', $order) }}" class="checkout-layout section-one-checkout-grid">
      @csrf
      <section class="checkout-payment-col">
        <article class="section-one-panel"><h2>Kirim ke {{ $order->recipient_name }}</h2><p class="muted">{{ $order->address }}, {{ $order->district }}, {{ $order->city }} {{ $order->postal_code }}<br>{{ $order->recipient_phone }} · {{ $order->shipping_service }}</p></article>
        <fieldset class="section-one-payment-methods"><legend>Metode pembayaran</legend>
          @forelse($availableMethods as $method => $label)
            @php $mm = $manualMethodMap->get($method); @endphp
            <label class="checkout-option-card checkout-payment-card">
              <input type="radio" name="method" value="{{ $method }}" required @checked($loop->first)>
              <span class="checkout-option-copy">
                <span class="payment-method-heading">
                  @include('partials.payment-logo', ['methodKey' => $mm?->isQris() ? 'qris' : $mm?->bank_name])
                  <strong>{{ $label }}</strong>
                </span>
                @if($mm?->isQris())
                  <span>Scan QRIS resmi {{ $mm->merchant_name }} (NMID: {{ $mm->nmid }}). Unggah bukti pembayaran untuk diverifikasi admin.</span>
                @elseif($mm?->isBankTransfer())
                  <span>{{ $mm->bank_name }} · {{ $mm->account_number }} a.n. {{ $mm->account_holder }}.</span>
                @else
                  <span>{{ $method === 'manual' ? 'Unggah bukti untuk diverifikasi admin.' : 'Ikuti instruksi dari penyedia pembayaran.' }}</span>
                @endif
              </span>
            </label>
          @empty
            <p class="checkout-info-banner">Belum ada metode pembayaran aktif. <a href="/kontak" class="text-link">Hubungi admin toko</a>.</p>
          @endforelse
        </fieldset>
        <p class="checkout-info-banner"><strong>Pembayaran di Planet Shoes</strong>Seluruh rekening dan QRIS dikelola terpusat untuk cabang Purwokerto &amp; Purbalingga. Pembayaran diperbarui setelah diverifikasi admin.</p>
      </section>
      <aside class="cart-summary">
        <h2>Ringkasan pembayaran</h2>
        <dl><div><dt>Subtotal</dt><dd>{{ $money($order->subtotal) }}</dd></div><div class="cart-discount"><dt>Diskon</dt><dd>−{{ $money($order->discount_total) }}</dd></div><div><dt>Pengiriman</dt><dd>{{ $money($order->shipping_cost) }}</dd></div><div class="cart-grand"><dt>Total</dt><dd>{{ $money($order->grand_total) }}</dd></div></dl>
        @if($deadline)<p class="muted" style="font-size:.85rem;">Batas bayar: <strong>{{ $deadline->format('d M Y, H:i') }} WIB</strong></p>@endif
        <label class="checkout-confirm-check"><input type="checkbox" required> Saya sudah memeriksa alamat, produk, dan ukuran pesanan.</label>
        <button class="button checkout-primary-btn" type="submit" @disabled(empty($availableMethods))>Lanjutkan pembayaran</button>
      </aside>
    </form>
  @elseif($paid)
    <section class="checkout-status-card section-one-status">
      <img class="section-one-state-icon" data-asset="f3debd90174799ef.svg" alt="">
      <span class="section-one-badge section-one-badge-success">{{ $order->payments->contains(fn ($record) => $record->provider === 'mock' && $record->status === \App\Enums\PaymentStatus::Paid) ? 'SIMULASI DEVELOPMENT' : 'TERVERIFIKASI' }}</span>
      <h1>Pembayaran diterima</h1><p class="muted">Terima kasih, {{ $order->recipient_name }}. Berikut ringkasan pesananmu.</p>
      @if (($earnedPoints ?? 0) > 0 && empty($earnedPointsReversed))
        <article class="order-points-reward-card" role="status">
          <div class="order-points-reward-copy">
            <span class="ps-member-pill-badge">★ POIN MEMBER</span>
            <h2>Kamu berhasil mendapatkan +{{ number_format((int) $earnedPoints, 0, ',', '.') }} poin!</h2>
            <p>Saldo poin member kamu sekarang: <strong>{{ number_format((int) ($customerPointsBalance ?? 0), 0, ',', '.') }} poin</strong>.</p>
          </div>
          <a class="button" href="{{ route('customer.profile') }}#member">Lihat poin saya</a>
        </article>
      @endif
      <article class="status-box">
        <div class="status-box-head"><strong>{{ $order->order_number }}</strong><span class="section-one-badge section-one-badge-success">{{ $order->order_status->label() }}</span></div>
        <ul class="checkout-summary-items">
          @foreach($order->items as $item)
            <li class="checkout-summary-item">
              <div class="checkout-summary-thumb">@if($item->variant?->product?->primary_image)<img class="is-loaded" src="{{ $item->variant->product->storefront_thumbnail }}" alt="">@else @include('partials.product-placeholder', ['compact' => true])@endif</div>
              <div class="checkout-summary-meta"><strong>{{ $item->product_name }}</strong><span>{{ collect([$item->variant_size, $item->variant_color, $item->quantity . ' item'])->filter(fn ($part) => filled($part))->implode(' · ') }}</span></div>
              <strong class="checkout-summary-price">{{ $money($item->line_total) }}</strong>
            </li>
          @endforeach
        </ul>
        <div class="status-total-row"><strong>Total dibayar</strong><strong>{{ $money($order->grand_total) }}</strong></div>
        @if (($earnedPoints ?? 0) > 0 && empty($earnedPointsReversed))
          <div class="order-points-inline-row">
            <span>Poin member didapat</span>
            <span class="order-points-inline-pill">+{{ number_format((int) $earnedPoints, 0, ',', '.') }} poin</span>
          </div>
        @endif
        <p class="muted status-subnote">Alamat: {{ $order->address }}, {{ $order->city }}<br>{{ $order->shipping_service }}@if($shipment?->estimated_delivery_at) · Estimasi tiba {{ $shipment->estimated_delivery_at->format('d M Y') }}@endif</p>
      </article>
      <article class="status-box section-six-tracking-extra"><h2>Tracking pesanan</h2><p class="muted">Status pesanan: {{ $order->order_status->label() }}<br>Nomor resi: {{ $order->shipment?->tracking_number ?? 'Belum tersedia' }}</p><a class="button" href="{{ $orderLink }}?lacak=1">Lacak pesanan</a></article>
      <div class="status-actions">
        <a class="button section-one-outline" href="/katalog">Lanjut belanja</a>
      </div>
      <a class="text-link section-six-desktop-tracking" href="{{ $orderLink }}?lacak=1">Lacak pengiriman</a>
    </section>
  @elseif($failed || $expired || $cancelled || $status === \App\Enums\PaymentStatus::Refunded)
    <section class="checkout-status-card section-one-status">
      <img data-asset="{{ $expired ? '0800837030e49890.svg' : '65ee6d8a736776f0.svg' }}" class="section-one-state-icon" alt="">
      <span class="section-one-badge section-one-badge-danger">{{ $cancelled ? 'DIBATALKAN' : ($expired ? 'KEDALUWARSA' : ($failed ? 'GAGAL' : $status->label())) }}</span>
      <h1>{{ $cancelled ? 'Pesanan dibatalkan' : ($expired ? 'Waktu pembayaran habis' : ($failed ? 'Pembayaran belum berhasil' : 'Pembayaran dikembalikan')) }}</h1>
      <p class="muted">{{ $expired ? 'Batas waktu pembayaran 12 jam telah lewat dan reservasi stok dilepas. Periksa kembali harga dan stok sebelum membuat pesanan baru.' : 'Periksa status pesanan melalui sistem dan hubungi toko jika membutuhkan bantuan.' }}</p>
      <article class="status-box">
        <dl class="section-one-status-details"><div><dt>Nomor pesanan</dt><dd>{{ $order->order_number }}</dd></div><div><dt>Total</dt><dd>{{ $money($order->grand_total) }}</dd></div><div><dt>Status</dt><dd>{{ $cancelled ? $order->order_status->label() : ($expired ? 'Kedaluwarsa' : ($failed ? 'Gagal' : $status->label())) }}</dd></div></dl>
      </article>
      <div class="status-actions"><a class="button" href="{{ $expired || $cancelled ? route('cart') : $orderLink }}">{{ $expired || $cancelled ? 'Periksa keranjang' : 'Periksa status' }}</a><a class="button section-one-outline" href="/kontak">Hubungi bantuan</a></div>
      @if($failed && !$cancelled && count($availableMethods))<a class="text-link" href="{{ $orderLink }}?metode=1">Lihat metode pembayaran yang tersedia</a>@endif
    </section>
  @else
    <section class="checkout-status-card section-one-status">
      <img class="section-one-state-icon" data-asset="9ff9a401289d694c.svg" alt="">
      <h1>{{ $underReview ? 'Menunggu verifikasi pembayaran' : ($rejected ? 'Bukti pembayaran ditolak' : 'Menunggu pembayaran') }}</h1>
      <p class="muted">
        Pesanan <strong>{{ $order->order_number }}</strong>.<br>
        @if($underReview)
          Bukti pembayaran Anda sedang diperiksa admin cabang. Reservasi stok tetap dipertahankan selama verifikasi.
        @elseif($rejected)
          Alasan penolakan: <strong>{{ $payment?->rejection_reason }}</strong>. Anda memiliki waktu 12 jam untuk memilih metode baru atau mengunggah ulang bukti pembayaran.
        @else
          Selesaikan pembayaran sebesar <strong>{{ $money($order->grand_total) }}</strong> dan unggah bukti pembayaran.
        @endif
      </p>
      @if($deadline && ! $underReview)
        <p class="status-deadline-note">Bayar sebelum <strong>{{ $deadline->format('d M Y, H:i') }} WIB</strong></p>
      @endif

      @if($activePayment)
        @php
          $record = $activePayment;
          $snapshot = $record->method_snapshot ?? [];
          $methodLabel = $snapshot['name'] ?? preg_replace('/\s*\(DOIT\.id\)/i', '', (string) ($availableMethods[$record->method] ?? $record->method));
          $isQris = ($snapshot['type'] ?? null) === 'qris' || $record->method === \App\Models\PaymentMethod::CODE_QRIS;
          $isBank = ($snapshot['type'] ?? null) === 'bank_transfer' || (! $isQris && filled($snapshot['account_number'] ?? null));
          $qrisUrl = $snapshot['qris_url'] ?? ($isQris ? asset(\App\Models\PaymentMethod::DEFAULT_QRIS_ASSET) : null);
          $displayInstructions = $record->instructions ? trim((string) $record->instructions) : null;
        @endphp
        <article class="status-box">
          <div class="status-box-head">
            <div class="payment-method-heading">
              @include('partials.payment-logo', ['methodKey' => $isQris ? 'qris' : ($snapshot['bank_name'] ?? null)])
              <h2>{{ $methodLabel }}</h2>
            </div>
            <span class="{{ \App\Support\StatusPresentation::storefrontPaymentBadge($record->status) }}">{{ $record->status->label() }}</span>
          </div>

          @if($isQris && $qrisUrl)
            <div style="text-align:center;margin:1rem 0;">
              <img src="{{ $qrisUrl }}" alt="QRIS Resmi {{ $snapshot['merchant_name'] ?? 'PLANET SHOES' }}" style="max-width:320px;width:100%;height:auto;border:1px solid #e2e8f0;border-radius:12px;background:#fff;padding:8px;margin:0 auto;display:block;">
              <p style="margin:.75rem 0 0;"><strong>{{ $snapshot['merchant_name'] ?? 'PLANET SHOES' }}</strong></p>
              <p class="muted" style="margin:.25rem 0 0;">NMID: <code>{{ $snapshot['nmid'] ?? 'ID1023269523933' }}</code> · Terminal: <code>{{ $snapshot['terminal_code'] ?? 'A01' }}</code></p>
              <p class="muted" style="font-size:.85rem;margin:.5rem 0 0;">QRIS statis tidak menyertakan nominal otomatis. Pastikan membayar tepat <strong>{{ $money($record->amount) }}</strong>.</p>
            </div>
          @endif

          @if($isBank && filled($snapshot['account_number'] ?? null))
            @php
              $isBriPayment = strtoupper((string) ($snapshot['bank_name'] ?? '')) === 'BRI' || str_starts_with((string) $record->method, 'manual_bri_');
              $briAccounts = $isBriPayment
                ? $manualMethodMap->filter(fn ($m) => $m->isBankTransfer() && strtoupper((string) $m->bank_name) === 'BRI')->values()
                : collect();
            @endphp
            @if($isBriPayment && $briAccounts->count() > 1)
              <div style="display:grid;gap:.75rem;margin:1rem 0;">
                <div style="font-size:.85rem;color:#475569;font-weight:600;">Pilih salah satu rekening BRI resmi Planet Shoes:</div>
                @foreach($briAccounts as $bri)
                  <div style="border:1.5px solid {{ $bri->code === $record->method ? '#141414' : '#e2e8f0' }};border-radius:12px;padding:1rem;background:{{ $bri->code === $record->method ? '#fffef0' : '#f8fafc' }};">
                    <div style="font-size:.82rem;color:#64748b;display:flex;justify-content:space-between;gap:.5rem;">
                      <span>{{ $bri->name }}</span>
                      @if($bri->code === $record->method)<strong style="color:#141414;">Dipilih</strong>@endif
                    </div>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap;margin:.25rem 0;">
                      <strong id="bank-account-number-{{ $bri->code }}" style="font-size:1.2rem;letter-spacing:.04em;">{{ $bri->account_number }}</strong>
                      <button class="button section-one-outline" type="button" data-copy-target="bank-account-number-{{ $bri->code }}">Salin no. rekening</button>
                    </div>
                    <div style="font-size:.9rem;">a.n. <strong>{{ $bri->account_holder ?? 'Reno Satriyo Pambudi' }}</strong></div>
                  </div>
                @endforeach
              </div>
            @else
              <div style="border:1px solid #e2e8f0;border-radius:12px;padding:1rem;margin:1rem 0;background:#f8fafc;">
                <div style="font-size:.85rem;color:#64748b;">{{ $snapshot['bank_name'] ?? $methodLabel }}</div>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap;margin:.25rem 0;">
                  <strong id="bank-account-number-{{ $record->id }}" style="font-size:1.25rem;letter-spacing:.04em;">{{ $snapshot['account_number'] }}</strong>
                  <button class="button section-one-outline" type="button" data-copy-target="bank-account-number-{{ $record->id }}">Salin no. rekening</button>
                </div>
                <div style="font-size:.9rem;">a.n. <strong>{{ $snapshot['account_holder'] ?? 'Reno Satriyo Pambudi' }}</strong></div>
              </div>
            @endif
          @endif

          @if($displayInstructions)
            @include('orders.payment-instructions', [
              'instructions' => filled($snapshot['instructions'] ?? null) ? trim($snapshot['instructions']) : $displayInstructions,
              'copyText' => $displayInstructions,
              'paymentId' => $record->id,
            ])
          @endif

          @if($record->provider === 'doit')
            @php
              $hostedUrl = data_get($record->metadata, 'hosted_url');
              $hostedUrl = is_string($hostedUrl) && filter_var($hostedUrl, FILTER_VALIDATE_URL) && in_array(parse_url($hostedUrl, PHP_URL_SCHEME), ['http', 'https'], true) ? $hostedUrl : null;
            @endphp
            @if($hostedUrl)<a class="button" href="{{ $hostedUrl }}" target="_blank" rel="noopener">Lanjutkan pembayaran</a>@endif
            @if(data_get($record->metadata, 'va_number'))<p class="status-subnote">Nomor VA: <strong>{{ data_get($record->metadata, 'va_number') }}</strong>@if(data_get($record->metadata, 'va_bank')) · Bank: {{ data_get($record->metadata, 'va_bank') }}@endif</p>@endif
            @if(data_get($record->metadata, 'qr_content'))<p class="status-subnote">QRIS tersedia pada halaman pembayaran resmi.</p>@endif
          @endif

          <div class="status-total-row"><strong>Total pembayaran</strong><strong>{{ $money($record->amount) }}</strong></div>

          @if($record->provider === 'manual' && in_array($record->status, [\App\Enums\PaymentStatus::Pending, \App\Enums\PaymentStatus::UnderReview], true))
            <form method="post" action="{{ route('order.proof', $order) }}" enctype="multipart/form-data" class="checkout-form order-proof-form" data-order-proof-form>
              @csrf
              <input type="hidden" name="payment_id" value="{{ $record->id }}">
              <div class="order-proof-heading">
                <h3>Unggah bukti pembayaran</h3>
                <p>Isi sesuai bukti transaksi agar admin dapat memverifikasi pembayaran.</p>
              </div>
              <div class="order-proof-sender">
                <label for="payment-sender-name">Nama pengirim (wajib)
                  <input id="payment-sender-name" type="text" name="sender_name" value="{{ old('sender_name') }}" maxlength="120" placeholder="Contoh: Budi Santoso" required @if($errors->has('sender_name')) aria-invalid="true" @endif>
                </label>
                <label for="payment-sender-provider">Bank atau e-wallet pengirim (wajib)
                  <input id="payment-sender-provider" type="text" name="sender_provider" value="{{ old('sender_provider') }}" maxlength="120" placeholder="Contoh: BCA, DANA, atau GoPay" required @if($errors->has('sender_provider')) aria-invalid="true" @endif>
                </label>
                <label for="payment-payer-whatsapp">Nomor WhatsApp pembayar (wajib)
                  <input id="payment-payer-whatsapp" type="tel" inputmode="tel" autocomplete="tel" name="payer_whatsapp" value="{{ old('payer_whatsapp', $prefilledPayerWhatsapp) }}" maxlength="32" placeholder="Contoh: 6281234567890" aria-describedby="payment-payer-whatsapp-help" required @if($errors->has('payer_whatsapp')) aria-invalid="true" aria-describedby="payment-payer-whatsapp-help payment-payer-whatsapp-error" @endif>
                  <small id="payment-payer-whatsapp-help">Gunakan nomor WhatsApp aktif agar admin dapat menghubungi kamu jika memerlukan konfirmasi pembayaran.</small>
                  @if($errors->has('payer_whatsapp'))<small id="payment-payer-whatsapp-error" class="form-error" style="color:#b91c1c;">{{ $errors->first('payer_whatsapp') }}</small>@endif
                </label>
              </div>
              <label for="payment-proof-file">File bukti pembayaran (wajib)
                <input id="payment-proof-file" type="file" name="proof" accept="image/jpeg,image/png,image/webp" aria-describedby="payment-proof-format" required data-order-proof-input>
                <small id="payment-proof-format">JPG, JPEG, PNG, atau WebP. Maksimal 5 MB.</small>
              </label>
              <div data-order-proof-preview hidden style="border:1px solid #e2e8f0;border-radius:10px;padding:.75rem;background:#fff;display:grid;gap:.5rem;">
                <img data-order-proof-img alt="Pratinjau bukti pembayaran" style="max-height:240px;width:auto;max-width:100%;border-radius:8px;margin:0 auto;">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;font-size:.82rem;">
                  <span data-order-proof-meta></span>
                  <button type="button" class="text-button" data-order-proof-clear>Hapus / Ganti gambar</button>
                </div>
              </div>
              <p class="form-error" role="alert" data-order-proof-error hidden style="color:#b91c1c;font-size:.82rem;margin:0;"></p>
              <label>Catatan (opsional)
                <input type="text" name="note" value="{{ old('note') }}" maxlength="500">
              </label>
              <button class="button" type="submit">{{ $underReview ? 'Unggah bukti tambahan' : 'Unggah bukti pembayaran' }}</button>
            </form>
            <script>
            (() => {
              const form = document.querySelector('[data-order-proof-form]');
              if (!form) return;
              const input = form.querySelector('[data-order-proof-input]');
              const box = form.querySelector('[data-order-proof-preview]');
              const img = form.querySelector('[data-order-proof-img]');
              const meta = form.querySelector('[data-order-proof-meta]');
              const clearBtn = form.querySelector('[data-order-proof-clear]');
              const errEl = form.querySelector('[data-order-proof-error]');
              const MAX_BYTES = 5 * 1024 * 1024;
              const ALLOWED = ['image/jpeg', 'image/png', 'image/webp'];
              let objUrl = null;
              const reset = () => {
                if (objUrl) { URL.revokeObjectURL(objUrl); objUrl = null; }
                input.value = '';
                box.hidden = true;
                img.removeAttribute('src');
              };
              input.addEventListener('change', () => {
                errEl.hidden = true;
                const file = input.files?.[0];
                if (!file) { reset(); return; }
                if (!ALLOWED.includes(file.type)) {
                  reset();
                  errEl.textContent = 'Format file harus JPG, JPEG, PNG, atau WebP.';
                  errEl.hidden = false;
                  return;
                }
                if (file.size > MAX_BYTES) {
                  reset();
                  errEl.textContent = 'Ukuran gambar maksimal 5 MB.';
                  errEl.hidden = false;
                  return;
                }
                if (objUrl) URL.revokeObjectURL(objUrl);
                objUrl = URL.createObjectURL(file);
                img.src = objUrl;
                meta.textContent = `${file.name} (${Math.max(1, Math.round(file.size / 1024))} KB)`;
                box.hidden = false;
              });
              clearBtn.addEventListener('click', () => { errEl.hidden = true; reset(); });
            })();
            </script>
          @endif
        </article>
      @endif

      @if($allProofs->isNotEmpty())
        <article class="status-box">
          <h2>Riwayat bukti pembayaran</h2>
          <ul style="list-style:none;padding:0;margin:0;display:grid;gap:.5rem;">
            @foreach($allProofs as $row)
              @php $pr = $row['proof']; $pm = $row['payment']; @endphp
              <li style="border:1px solid #e2e8f0;border-radius:8px;padding:.75rem;display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;">
                <div>
                  <strong>{{ $pr->original_filename }}</strong>
                  <div class="muted" style="font-size:.82rem;">{{ $pm->method_snapshot['name'] ?? $pm->method }} · {{ $pr->created_at?->format('d M Y H:i') }} WIB</div>
                  @if($pr->payer_whatsapp)<div class="muted" style="font-size:.82rem;">WhatsApp pembayar: {{ $pr->payer_whatsapp }}</div>@endif
                  @if($pr->rejection_reason)<div style="color:#b91c1c;font-size:.82rem;">Alasan tolak: {{ $pr->rejection_reason }}</div>@endif
                </div>
                <div style="display:flex;align-items:center;gap:.5rem;">
                  <span class="section-one-badge {{ $pr->status === 'approved' ? 'section-one-badge-success' : ($pr->status === 'rejected' ? 'section-one-badge-danger' : 'section-one-badge-info') }}">{{ $pr->statusLabel() }}</span>
                  <a class="text-link" href="{{ route('order.proof.view', [$order, $pr]) }}">Lihat</a>
                </div>
              </li>
            @endforeach
          </ul>
        </article>
      @endif

      @if(!$activePayment && !$underReview && !$rejected)
        <article class="status-box"><h2>Cara membayar</h2><ol class="status-steps"><li>Ikuti instruksi metode pembayaran (QRIS statis atau transfer bank pusat).</li><li>Pastikan nominal pembayaran tepat sesuai total transaksi.</li><li>Unggah bukti pembayaran. Pesanan akan diproses setelah diverifikasi admin.</li></ol></article>
      @endif
      <div class="status-actions">
        <a class="button" href="{{ $orderLink }}">Periksa status pembayaran</a>
        @if(! $underReview && count($availableMethods))
          <a class="button section-one-outline" href="{{ $orderLink }}?metode=1">{{ $rejected ? 'Ganti metode / bayar ulang' : 'Ganti metode pembayaran' }}</a>
        @endif
      </div>
      <a class="text-link" href="{{ $orderLink }}#order-details">Lihat detail pesanan</a>
    </section>
  @endif
  @unless($tracking || $detail)
    <details class="section-one-order-details" id="order-details">
      <summary>Detail pesanan {{ $order->order_number }}</summary>
      <section class="order-status-grid">
        <article class="order-status-card"><h2>Status</h2><p>Pesanan: <span class="{{ \App\Support\StatusPresentation::storefrontOrderBadge($order->order_status) }}">{{ $order->order_status->label() }}</span><br>Pembayaran: <span class="{{ \App\Support\StatusPresentation::storefrontPaymentBadge($order->payment_status) }}">{{ $order->payment_status->label() }}</span></p>@if($order->shipment?->tracking_number)<a class="text-link" href="{{ $orderLink }}?lacak=1">Lacak pengiriman · {{ $order->shipment->tracking_number }}</a>@endif</article>
        <article class="order-status-card"><h2>Penerima</h2><p>{{ $order->recipient_name }}<br>{{ $order->recipient_phone }}<br>{{ $order->address }}<br>{{ $order->district }}, {{ $order->city }}, {{ $order->province }} {{ $order->postal_code }}</p></article>
      </section>
      <section class="order-items"><h2>Produk</h2>
        <div class="order-table-scroll"><table class="admin-table"><thead><tr><th>Produk</th><th>SKU</th><th>Ukuran</th><th>Qty</th><th>Harga</th><th>Total</th></tr></thead><tbody>
          @foreach($order->items as $item)<tr><td>{{ $item->product_name }}</td><td>{{ $item->sku }}</td><td>{{ $item->variant_size }}</td><td>{{ $item->quantity }}</td><td>{{ $money($item->unit_price) }}</td><td>{{ $money($item->line_total) }}</td></tr>@endforeach
        </tbody></table></div>
        <dl class="order-totals"><div><dt>Subtotal</dt><dd>{{ $money($order->subtotal) }}</dd></div><div><dt>Diskon</dt><dd>−{{ $money($order->discount_total) }}</dd></div><div><dt>Ongkir</dt><dd>{{ $money($order->shipping_cost) }}</dd></div><div class="cart-grand"><dt>Grand total</dt><dd>{{ $money($order->grand_total) }}</dd></div></dl>
      </section>
      <section><h2>Histori status</h2><ol class="order-timeline">@foreach($order->histories->sortByDesc('created_at') as $history)<li>{{ \App\Enums\OrderStatus::tryFrom($history->to_status)?->label() ?? $history->to_status }} — {{ $history->note }} <small>{{ $history->created_at->format('d/m/Y H:i') }}</small></li>@endforeach</ol></section>
    </details>
  @endunless
  <p class="muted section-one-order-note">Simpan tautan halaman ini secara pribadi untuk melihat pesanan.</p>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body></html>
