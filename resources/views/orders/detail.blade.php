@php
  $confirmedPayment = $order->payments->where('status', \App\Enums\PaymentStatus::Paid)->sortByDesc('paid_at')->first();
  $shippedHistory = $order->histories->where('to_status', \App\Enums\OrderStatus::Shipped->value)->sortByDesc('created_at')->first();
  $completedHistory = $order->histories->where('to_status', \App\Enums\OrderStatus::Completed->value)->sortByDesc('created_at')->first();
  $steps = [
    ['Pesanan dibuat', $order->placed_at, true, 'Pesanan tercatat'],
    ['Pembayaran diterima', $confirmedPayment?->paid_at, $paid, $paid ? 'Terverifikasi' : 'Menunggu pembayaran'],
    ['Dikirim', $order->shipment?->shipped_at ?? $shippedHistory?->created_at, (bool) ($order->shipment?->shipped_at || $shippedHistory), 'Menunggu pengiriman'],
    ['Selesai', $completedHistory?->created_at, $order->order_status === \App\Enums\OrderStatus::Completed, 'Menunggu penerimaan'],
  ];
@endphp
<nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><a href="/akun#pesanan">Pesanan saya</a><span>/</span><span aria-current="page">{{ $order->order_number }}</span></nav>
<div class="page-heading"><div><h1>Detail pesanan</h1><p class="muted">{{ $order->order_number }} · {{ $order->placed_at->format('d M Y') }}@if($order->branch_id) · {{ $order->branchName() }}@endif</p></div><span class="section-one-badge {{ $paid ? 'section-one-badge-success' : '' }}">{{ $order->order_status->label() }}</span></div>
<div class="section-two-order-progress" aria-label="Progres pesanan">
  @foreach($steps as [$label, $date, $complete, $fallback])
    <article @class(['is-complete' => $complete])><strong>{{ $label }}</strong><span>{{ $date ? $date->format('d M · H:i').' WIB' : $fallback }}</span></article>
  @endforeach
</div>
<div class="section-two-order-grid">
  <div class="section-two-order-left">
    <article class="section-one-panel">
      <h2>Produk pesanan</h2>
      <ul class="checkout-summary-items">
        @foreach($order->items as $item)
          <li class="checkout-summary-item">
            <div class="checkout-summary-thumb">@if($item->variant?->product?->primary_image)<img class="is-loaded" src="{{ $item->variant->product->storefront_thumbnail }}" alt="">@else @include('partials.product-placeholder', ['compact' => true])@endif</div>
            <div class="checkout-summary-meta"><strong>{{ $item->product_name }}</strong><span>{{ collect([$item->variant_size, $item->variant_color, $item->quantity . ' item'])->filter(fn ($part) => filled($part))->implode(' · ') }}</span>@if($order->order_status === \App\Enums\OrderStatus::Completed && $item->variant?->product?->slug)<br><a class="text-link" href="/produk/{{ urlencode($item->variant->product->slug) }}#ulasan">Tulis ulasan</a>@endif</div>
            <strong class="checkout-summary-price">{{ $money($item->line_total) }}</strong>
          </li>
        @endforeach
      </ul>
    </article>
    <article class="section-one-panel">
      <h2>Alamat pengiriman</h2>
      <p class="muted"><strong>{{ $order->recipient_name }}</strong> · {{ $order->recipient_phone }}<br>{{ $order->address }}, {{ $order->district }}, {{ $order->city }} {{ $order->postal_code }}</p>
      <div class="checkout-info-banner">{{ $order->shipping_service }}<br>@if($order->shipment?->tracking_number)Nomor resi {{ $order->shipment->tracking_number }} · <a class="text-link" href="{{ $orderLink }}?lacak=1">Lacak pengiriman</a>@else Nomor resi akan tampil setelah tersedia.@endif</div>
    </article>
  </div>
  <aside class="cart-summary">
    <h2>Rincian pembayaran</h2>
    <dl>
      <div><dt>Subtotal produk</dt><dd>{{ $money($order->subtotal) }}</dd></div>
      <div class="cart-discount"><dt>Diskon</dt><dd>−{{ $money($order->discount_total) }}</dd></div>
      <div><dt>Pengiriman</dt><dd>{{ $money($order->shipping_cost) }}</dd></div>
      <div class="cart-grand"><dt>Total</dt><dd>{{ $money($order->grand_total) }}</dd></div>
      @if (($earnedPoints ?? 0) > 0)
        <div>
          <dt>Poin member</dt>
          <dd>
            @if (!empty($earnedPointsReversed))
              Dibatalkan (−{{ number_format((int) $earnedPoints, 0, ',', '.') }} poin)
            @else
              +{{ number_format((int) $earnedPoints, 0, ',', '.') }} poin
            @endif
          </dd>
        </div>
      @endif
    </dl>
    <p class="muted">{{ $confirmedPayment?->method ?? $payment?->method ?? 'Metode belum dipilih' }} · {{ $order->payment_status->label() }}</p>
    @unless($paid)<a class="button" href="{{ $orderLink }}">Periksa pembayaran</a>@endunless
    <a class="button section-one-outline" href="/pengaduan?pesanan={{ urlencode($order->order_number) }}&amp;topik=refund">Bantuan pesanan &amp; refund</a>
    <p class="muted">Pengajuan retur dan refund diproses manual oleh admin melalui pengaduan dan WhatsApp.</p>
  </aside>
</div>
