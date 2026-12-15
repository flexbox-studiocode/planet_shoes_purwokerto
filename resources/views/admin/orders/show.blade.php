@extends('admin.layout')
@section('title', 'Pesanan '.$order->order_number)
@section('content')
<div class="admin-title-row"><h1>{{ $order->order_number }}</h1><a class="button" href="{{ route('order.status', $order) }}" target="_blank">Lihat halaman pelanggan</a></div>
<p>{{ $order->placed_at->format('d/m/Y H:i') }} · {{ $order->order_status->label() }} · Pembayaran: {{ $order->payment_status->label() }}</p>

<div class="admin-grid">
  <section class="admin-section"><h2>Penerima</h2>
    <p>{{ $order->recipient_name }}<br>{{ $order->recipient_phone }}<br>{{ $order->address }}<br>{{ $order->district }}, {{ $order->city }}<br>{{ $order->province }} {{ $order->postal_code }}</p>
    @if($order->notes)<p><strong>Catatan:</strong> {{ $order->notes }}</p>@endif
  </section>
  <section class="admin-section"><h2>Ringkasan</h2>
    <p>Subtotal: Rp {{ number_format((float)$order->subtotal, 0, ',', '.') }}<br>Diskon: −Rp {{ number_format((float)$order->discount_total, 0, ',', '.') }} ({{ $order->promotion_code }})<br>Ongkir: Rp {{ number_format((float)$order->shipping_cost, 0, ',', '.') }} — {{ $order->shipping_service }}<br><strong>Grand total: Rp {{ number_format((float)$order->grand_total, 0, ',', '.') }}</strong></p>
  </section>
</div>

<section class="admin-section"><h2>Item</h2>
<table class="admin-table"><thead><tr><th>Produk</th><th>SKU</th><th>Ukuran</th><th>Harga</th><th>Qty</th><th>Total</th></tr></thead><tbody>
@foreach($order->items as $item)<tr><td>{{ $item->product_name }}</td><td>{{ $item->sku }}</td><td>{{ $item->variant_size }}</td><td>Rp {{ number_format((float)$item->unit_price, 0, ',', '.') }}</td><td>{{ $item->quantity }}</td><td>Rp {{ number_format((float)$item->line_total, 0, ',', '.') }}</td></tr>@endforeach
</tbody></table>
</section>

<section class="admin-section"><h2>Pembayaran</h2>
@if($order->payments->isEmpty())<p class="empty">Belum ada pembayaran.</p>@else
<table class="admin-table"><thead><tr><th>Provider</th><th>Metode</th><th>Nominal</th><th>Status</th><th>Referensi</th><th>Bukti</th></tr></thead><tbody>
@foreach($order->payments as $payment)<tr><td>{{ $payment->provider }}</td><td>{{ $payment->method }}</td><td>Rp {{ number_format((float)$payment->amount, 0, ',', '.') }}</td><td>{{ $payment->status->label() }}</td><td>{{ $payment->provider_reference }}</td><td>@if($payment->proof_path)<a href="{{ route('admin.payments.proof', $payment) }}">Unduh</a>@else — @endif</td></tr>@endforeach
</tbody></table>
@endif
</section>

<section class="admin-section"><h2>Ubah status</h2>
<form method="post" action="{{ route('admin.orders.status', $order) }}" class="admin-inline-form">@csrf
  <select name="status" required>@foreach(\App\Enums\OrderStatus::cases() as $status)<option value="{{ $status->value }}" @disabled(!$order->order_status->canTransitionTo($status))>{{ $status->label() }}</option>@endforeach</select>
  <input name="note" placeholder="Catatan (opsional)">
  <button class="button" type="submit">Simpan status</button>
</form>
</section>

<section class="admin-section"><h2>Pengiriman &amp; resi</h2>
<form method="post" action="{{ route('admin.orders.shipment', $order) }}" class="admin-form inline">@csrf
  <label>Kurir <input name="provider" value="{{ $order->shipment?->provider }}" required></label>
  <label>Layanan <input name="service" value="{{ $order->shipment?->service }}" required></label>
  <label>Nomor resi <input name="tracking_number" value="{{ $order->shipment?->tracking_number }}" required></label>
  <label>Tanggal kirim <input type="datetime-local" name="shipped_at" value="{{ $order->shipment?->shipped_at?->format('Y-m-d\TH:i') }}"></label>
  <label>Catatan <input name="notes" value="{{ $order->shipment?->notes }}"></label>
  <button class="button" type="submit">Simpan resi</button>
</form>
<p class="muted">Tracking otomatis tidak termasuk Paket 2. Resi diinput manual.</p>
</section>

<section class="admin-section"><h2>Histori status</h2>
<ol class="order-timeline">@foreach($order->histories->sortBy('created_at') as $history)<li><strong>{{ $history->to_status }}</strong> — {{ $history->note }} <small>{{ $history->created_at->format('d/m/Y H:i') }}</small></li>@endforeach</ol>
</section>
@endsection