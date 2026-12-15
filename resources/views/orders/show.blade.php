<!doctype html>
<html lang="id"><head>
@include('partials.head')
</head>
<body data-page="order-status">
@include('partials.header')
<main id="main" class="wrap inner-page order-status-page">
  @if(session('success'))<p class="admin-flash" role="status">{{ session('success') }}</p>@endif
  @if($errors->any())<div class="admin-errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
  <div class="page-heading"><div><p class="eyebrow">STATUS PESANAN</p><h1>{{ $order->order_number }}</h1><p class="muted">Dibuat {{ $order->placed_at->format('d/m/Y H:i') }} WIB</p></div></div>

  <section class="order-status-grid">
    <article class="order-status-card"><h2>Status</h2>
      <p>Pesanan: <strong>{{ $order->order_status->label() }}</strong></p>
      <p>Pembayaran: <strong>{{ $order->payment_status->label() }}</strong></p>
      @if($order->shipment?->tracking_number)<p>Kurir: {{ $order->shipment->provider }} {{ $order->shipment->service }}<br>Resi: <strong>{{ $order->shipment->tracking_number }}</strong></p>@endif
    </article>
    <article class="order-status-card"><h2>Penerima</h2>
      <p>{{ $order->recipient_name }}<br>{{ $order->recipient_phone }}<br>{{ $order->address }}<br>{{ $order->district }}, {{ $order->city }}<br>{{ $order->province }} {{ $order->postal_code }}</p>
    </article>
  </section>

  <section class="order-items"><h2>Produk</h2>
    <table class="admin-table"><thead><tr><th>Produk</th><th>SKU</th><th>Ukuran</th><th>Qty</th><th>Harga</th><th>Total</th></tr></thead><tbody>
      @foreach($order->items as $item)<tr><td>{{ $item->product_name }}</td><td>{{ $item->sku }}</td><td>{{ $item->variant_size }}</td><td>{{ $item->quantity }}</td><td>Rp {{ number_format((float)$item->unit_price, 0, ',', '.') }}</td><td>Rp {{ number_format((float)$item->line_total, 0, ',', '.') }}</td></tr>@endforeach
    </tbody></table>
    <dl class="order-totals">
      <div><dt>Subtotal</dt><dd>Rp {{ number_format((float)$order->subtotal, 0, ',', '.') }}</dd></div>
      <div><dt>Diskon</dt><dd>−Rp {{ number_format((float)$order->discount_total, 0, ',', '.') }}</dd></div>
      <div><dt>Ongkir ({{ $order->shipping_service }})</dt><dd>Rp {{ number_format((float)$order->shipping_cost, 0, ',', '.') }}</dd></div>
      <div class="cart-grand"><dt>Grand total</dt><dd>Rp {{ number_format((float)$order->grand_total, 0, ',', '.') }}</dd></div>
    </dl>
  </section>

  @if($order->payment_status !== \App\Enums\PaymentStatus::Paid && $order->order_status !== \App\Enums\OrderStatus::Cancelled)
  <section class="order-payment"><h2>Pembayaran</h2>
    @if($availableMethods)
      <form method="post" action="{{ route('order.payment', $order) }}" class="admin-inline-form">
        @csrf
        <select name="method" required>
          @foreach($availableMethods as $method => $label)<option value="{{ $method }}">{{ $label }}</option>@endforeach
        </select>
        <button class="button" type="submit">Buat instruksi pembayaran</button>
      </form>
    @else
      <p class="notice">Belum ada metode pembayaran aktif. Hubungi admin toko.</p>
    @endif
    @foreach($order->payments as $payment)
      <article class="payment-record">
        <h3>{{ $payment->provider }} / {{ $payment->method }} — {{ $payment->status->label() }}</h3>
        @if($payment->instructions)<pre class="payment-instructions">{{ $payment->instructions }}</pre>@endif
        @if($payment->expires_at)<p>Berlaku hingga {{ $payment->expires_at->format('d/m/Y H:i') }} WIB</p>@endif
        @if($payment->provider === 'manual' && $payment->status === \App\Enums\PaymentStatus::Pending)
          <form method="post" action="{{ route('order.proof', $order) }}" enctype="multipart/form-data" class="admin-form inline">
            @csrf
            <input type="hidden" name="payment_id" value="{{ $payment->id }}">
            <label>Bukti transfer <input type="file" name="proof" accept="image/jpeg,image/png,application/pdf" required></label>
            <button class="button" type="submit">Unggah bukti</button>
          </form>
          @if($payment->proof_path)<p class="muted">Bukti sudah diunggah, menunggu verifikasi admin.</p>@endif
        @endif
      </article>
    @endforeach
  </section>
  @endif

  <section><h2>Histori status</h2>
    <ol class="order-timeline">@foreach($order->histories->sortBy('created_at') as $history)<li><strong>{{ $history->to_status }}</strong> — {{ $history->note }} <small>{{ $history->created_at->format('d/m/Y H:i') }}</small></li>@endforeach</ol>
  </section>
  <p class="muted">Simpan tautan halaman ini; tautan berisi token akses rahasia untuk melihat pesanan.</p>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body></html>
