<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="order-status" class="customer-section-one{{ request()->boolean('detail') ? ' customer-section-two' : '' }}" data-cart-cleared="{{ session('success') && str_starts_with(session('success'), 'Pesanan ') ? 'true' : 'false' }}">
@include('partials.header')
@php
  $status = $order->payment_status;
  $payment = $order->payments->sortByDesc('id')->first();
  // A pending attempt whose expires_at is in the past is effectively expired.
  $activePaymentRaw = $order->payments->where('status', \App\Enums\PaymentStatus::Pending)->sortByDesc('id')->first();
  $activePayment = $activePaymentRaw && $activePaymentRaw->expires_at && $activePaymentRaw->expires_at->isPast() ? null : $activePaymentRaw;
  $attemptExpired = $activePaymentRaw !== null && $activePayment === null;
  $paid = $status === \App\Enums\PaymentStatus::Paid;
  $failed = $status === \App\Enums\PaymentStatus::Failed || ($status === \App\Enums\PaymentStatus::Pending && ! $activePayment && ! $attemptExpired && $payment?->status === \App\Enums\PaymentStatus::Failed);
  $expired = $status === \App\Enums\PaymentStatus::Expired || $attemptExpired || ($status === \App\Enums\PaymentStatus::Pending && ! $activePayment && ! $attemptExpired && $payment?->status === \App\Enums\PaymentStatus::Expired);
  $cancelled = $order->order_status === \App\Enums\OrderStatus::Cancelled;
  $canRetry = ! $paid && ($status === \App\Enums\PaymentStatus::Failed || $expired) && ! $cancelled;
  $tracking = request()->boolean('lacak') && ($paid || $order->shipment?->tracking_number);
  $detail = request()->boolean('detail');
  $chooseMethod = ! $paid && ! $expired && ! $cancelled
    && ($status === \App\Enums\PaymentStatus::Pending || $status === \App\Enums\PaymentStatus::Failed)
    && ((! $payment && ! $failed) || request()->boolean('metode'));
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
    @unless($cancelled)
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
            <p>Ikuti perkembangan paket melalui halaman pelacakan resmi kurir.</p><a class="button" href="{{ $trackingLink }}" target="_blank" rel="noopener noreferrer">Buka tracking kurir ↗</a>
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
    <div class="page-heading"><div><h1>Pilih pembayaran</h1><p class="muted">Periksa ringkasan pesanan sebelum melanjutkan.</p></div></div>
    <form method="post" action="{{ route('order.payment', $order) }}" class="checkout-layout section-one-checkout-grid">
      @csrf
      <section class="checkout-payment-col">
        <article class="section-one-panel"><h2>Kirim ke {{ $order->recipient_name }}</h2><p class="muted">{{ $order->address }}, {{ $order->district }}, {{ $order->city }} {{ $order->postal_code }}<br>{{ $order->recipient_phone }} · {{ $order->shipping_service }}</p></article>
        <fieldset class="section-one-payment-methods"><legend>Metode pembayaran</legend>
          @forelse($availableMethods as $method => $label)
            <label class="checkout-option-card checkout-payment-card"><input type="radio" name="method" value="{{ $method }}" required @checked($loop->first)><span class="checkout-option-copy"><strong>{{ $label }}</strong><span>{{ $method === 'manual' ? 'Unggah bukti untuk diverifikasi admin.' : 'Ikuti instruksi dari penyedia pembayaran.' }}</span></span></label>
          @empty
            <p class="checkout-info-banner">Belum ada metode pembayaran aktif. <a href="/kontak" class="text-link">Hubungi admin toko</a>.</p>
          @endforelse
        </fieldset>
        <p class="checkout-info-banner"><strong>Pembayaran di Planet Shoes</strong>Status pembayaran diperbarui setelah diverifikasi sistem atau admin melalui metode resmi.</p>
      </section>
      <aside class="cart-summary">
        <h2>Ringkasan pembayaran</h2>
        <dl><div><dt>Subtotal</dt><dd>{{ $money($order->subtotal) }}</dd></div><div class="cart-discount"><dt>Diskon</dt><dd>−{{ $money($order->discount_total) }}</dd></div><div><dt>Pengiriman</dt><dd>{{ $money($order->shipping_cost) }}</dd></div><div class="cart-grand"><dt>Total</dt><dd>{{ $money($order->grand_total) }}</dd></div></dl>
        <label class="checkout-confirm-check"><input type="checkbox" required> Saya sudah memeriksa alamat, produk, dan ukuran pesanan.</label>
        <button class="button checkout-primary-btn" type="submit" @disabled(empty($availableMethods))>Bayar pesanan</button>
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
        @unless($paid || $expired || $cancelled)
          <form method="post" action="{{ route('order.cancel', $order) }}" onsubmit="return confirm('Pesanan akan dibatalkan dan status pembayaran diselaraskan. Lanjutkan?');" style="display:inline">
            @csrf
            <button class="button checkout-secondary-btn" type="submit">Batal pesanan</button>
          </form>
        @endunless
        <a class="button section-one-outline" href="/katalog">Lanjut belanja</a>
      </div>
      <a class="text-link section-six-desktop-tracking" href="{{ $orderLink }}?lacak=1">Lacak pengiriman</a>
    </section>
  @elseif($failed || $expired || $cancelled || $status === \App\Enums\PaymentStatus::Refunded)
    <section class="checkout-status-card section-one-status">
      <img data-asset="{{ $expired ? '0800837030e49890.svg' : '65ee6d8a736776f0.svg' }}" class="section-one-state-icon" alt="">
      <span class="section-one-badge section-one-badge-danger">{{ $cancelled ? 'DIBATALKAN' : ($expired ? 'KEDALUWARSA' : ($failed ? 'GAGAL' : $status->label())) }}</span>
      <h1>{{ $cancelled ? 'Pesanan dibatalkan' : ($expired ? 'Waktu pembayaran habis' : ($failed ? 'Pembayaran belum berhasil' : 'Pembayaran dikembalikan')) }}</h1>
      <p class="muted">{{ $expired ? 'Batas waktu pembayaran telah lewat. Periksa kembali harga dan stok sebelum membuat pesanan baru.' : 'Periksa status pesanan melalui sistem dan hubungi toko jika membutuhkan bantuan.' }}</p>
      <article class="status-box">
        <dl class="section-one-status-details"><div><dt>Nomor pesanan</dt><dd>{{ $order->order_number }}</dd></div><div><dt>Total</dt><dd>{{ $money($order->grand_total) }}</dd></div><div><dt>Status</dt><dd>{{ $cancelled ? $order->order_status->label() : ($failed ? 'Gagal' : $status->label()) }}</dd></div></dl>
      </article>
      <div class="status-actions"><a class="button" href="{{ $expired || $cancelled ? route('cart') : $orderLink }}">{{ $expired || $cancelled ? 'Periksa keranjang' : 'Periksa status' }}</a><a class="button section-one-outline" href="/kontak">Hubungi bantuan</a></div>
      @if($failed && !$cancelled && count($availableMethods))<a class="text-link" href="{{ $orderLink }}?metode=1">Lihat metode pembayaran yang tersedia</a>@endif
    </section>
  @else
    <section class="checkout-status-card section-one-status">
      <img class="section-one-state-icon" data-asset="9ff9a401289d694c.svg" alt="">
      <h1>{{ $activePayment?->proof_path ? 'Menunggu verifikasi pembayaran' : 'Menunggu pembayaran' }}</h1><p class="muted">Pesanan {{ $order->order_number }} sudah dibuat.<br>{{ $activePayment?->proof_path ? 'Bukti transfer menunggu pemeriksaan admin.' : 'Selesaikan pembayaran sesuai instruksi sistem.' }}</p>
      @if($activePayment?->expires_at)<p class="status-deadline-note">Bayar sebelum <strong>{{ $activePayment->expires_at->format('d M Y, H:i') }} WIB</strong></p>@endif
      @foreach($order->payments->sortByDesc('id') as $record)
        @php
          $methodLabel = preg_replace('/\s*\(DOIT\.id\)/i', '', (string) ($availableMethods[$record->method] ?? $record->method));
          $displayInstructions = null;
          if ($record->instructions) {
            $lines = preg_split('/\r?\n/', (string) $record->instructions) ?: [];
            $cleanLines = [];
            foreach ($lines as $line) {
              if (preg_match('/^Bayar melalui:\s*https?:\/\/[^\s]*doit/i', trim($line))) {
                continue;
              }
              $cleanLines[] = preg_replace('/\s*DOIT\.id\b/i', '', $line);
            }
            $displayInstructions = trim(implode("\n", array_filter($cleanLines, fn ($l) => trim($l) !== '')));
          }
        @endphp
        <article class="status-box">
          <div class="status-box-head"><h2>{{ $methodLabel }}</h2><span class="{{ \App\Support\StatusPresentation::storefrontPaymentBadge($record->status) }}">{{ $record->status->label() }}</span></div>
          @if($displayInstructions)<pre class="payment-instructions" id="payment-instructions-{{ $record->id }}">{{ $displayInstructions }}</pre><button class="text-button" type="button" data-copy-target="payment-instructions-{{ $record->id }}">Salin instruksi pembayaran</button>@endif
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
          @if($record->provider === 'manual' && $record->status === \App\Enums\PaymentStatus::Pending)
            <form method="post" action="{{ route('order.proof', $order) }}" enctype="multipart/form-data" class="checkout-form">
              @csrf
              <input type="hidden" name="payment_id" value="{{ $record->id }}">
              <label>Bukti transfer<input type="file" name="proof" accept="image/jpeg,image/png,application/pdf" required></label>
              <button class="button" type="submit">Unggah bukti</button>
            </form>
            @if($record->proof_path)<p class="status-subnote muted">Bukti sudah diunggah, menunggu verifikasi admin.</p>@endif
          @endif
        </article>
      @endforeach
      <article class="status-box"><h2>Cara membayar</h2><ol class="status-steps"><li>Ikuti instruksi metode pembayaran yang tersedia.</li><li>Periksa nominal pembayaran dan tujuan sebelum menyelesaikan transaksi.</li><li>Periksa status pembayaran setelah transaksi.</li></ol></article>
      <a class="button" href="{{ $orderLink }}">Periksa status pembayaran</a>
      @if(count($availableMethods))<a class="text-link" href="{{ $orderLink }}?metode=1">Pilih metode pembayaran</a>@endif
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
