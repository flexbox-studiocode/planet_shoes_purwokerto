@extends('admin.layout')
@section('title', 'Detail pesanan')
@section('content')
<div class="admin-title-row"><div><h1>Detail pesanan</h1><p class="admin-description">{{ $order->order_number }} · {{ $order->placed_at->format('d M Y, H:i') }}</p></div><a class="button" href="{{ route('admin.orders.index') }}">Kembali</a></div>
<div class="admin-columns">
<div>
<section class="admin-panel"><h2>Produk pesanan</h2>
  <div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Produk / SKU</th><th>Ukuran</th><th>Jumlah</th><th>Total</th></tr></thead><tbody>
  @foreach($order->items as $item)<tr><td><strong>{{ $item->product_name }}</strong><small>{{ $item->sku }}</small></td><td>{{ $item->variant_size }} · {{ $item->variant_color ?? '—' }}</td><td>{{ $item->quantity }}</td><td>Rp{{ number_format((float)$item->line_total,0,',','.') }}</td></tr>@endforeach
  </tbody></table></div><p class="admin-note">Harga dan nama produk tersimpan sebagai snapshot transaksi.</p>
</section>
<section class="admin-panel"><h2>Pengiriman</h2>
  <p><strong>{{ $order->recipient_name }}</strong> · {{ $order->recipient_phone }}<br>{{ $order->address }}, {{ $order->district }}, {{ $order->city }} {{ $order->postal_code }}</p>
  @php
    $destLat = $order->shipping_rate_snapshot['destination_latitude'] ?? null;
    $destLng = $order->shipping_rate_snapshot['destination_longitude'] ?? null;
    $instantDist = $order->shipping_rate_snapshot['distance_km'] ?? null;
  @endphp
  @if($destLat !== null && $destLng !== null)
    <p class="admin-note">
      Titik lokasi tujuan: <code>{{ number_format((float) $destLat, 6, '.', '') }}, {{ number_format((float) $destLng, 6, '.', '') }}</code>
      @if($instantDist !== null) · Jarak {{ number_format((float) $instantDist, 1, ',', '.') }} km @endif
      · <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($destLat.','.$destLng) }}" target="_blank" rel="noopener noreferrer">Buka di Google Maps</a>
    </p>
  @endif
  <p class="admin-note">Status: <span class="{{ \App\Support\StatusPresentation::adminOrderBadge($order->order_status) }}">{{ $order->order_status->label() }}</span> · <span class="{{ \App\Support\StatusPresentation::adminPaymentBadge($order->payment_status) }}">{{ $order->payment_status->label() }}</span></p>
  @php($isInstant = ($order->shipping_provider ?? '') === 'planet-shoes-instant' || ($order->shipping_rate_snapshot['provider'] ?? '') === 'planet-shoes-instant')
  @if($isInstant)
    <p class="admin-note">Instant Planet Shoes · kurir internal (tanpa resi kurir). @if($order->shipment?->shipping_status) Status pengiriman: {{ $order->shipment->shipping_status }}. @endif</p>
  @endif
  @if($order->isPaid() && in_array($order->order_status->value,['processing','ready_to_ship','shipped']) && ! $isInstant)
    <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin:.75rem 0;">
      @if(! $order->shipment?->biteship_order_id)
        <form method="post" action="{{ route('admin.orders.shipment.retry', $order) }}">
          @csrf
          <button class="button primary" type="submit">{{ $order->shipment?->creation_status === 'failed' ? 'Retry buat pengiriman Biteship' : 'Buat pengiriman Biteship' }}</button>
        </form>
      @elseif($order->shipment)
        <form method="post" action="{{ route('admin.shipments.sync', $order->shipment) }}">
          @csrf
          <button class="button" type="submit">Sinkronkan tracking</button>
        </form>
      @endif
    </div>
    @if($order->shipment?->actual_shipping_cost !== null)
      <p class="admin-note">Ongkir dibayar pelanggan: <strong>Rp{{ number_format((float)$order->shipping_cost,0,',','.') }}</strong> · Biaya aktual Biteship: <strong>Rp{{ number_format((float)$order->shipment->actual_shipping_cost,0,',','.') }}</strong></p>
    @endif
    @if($order->shipment?->creation_error)
      <p class="admin-note" style="color:#b91c1c;">Error pengiriman terakhir: {{ $order->shipment->creation_error }}</p>
    @endif
  @endif
  @if($order->isPaid() && in_array($order->order_status->value,['ready_to_ship','shipped']))
  <form method="post" action="{{ route('admin.orders.shipment',$order) }}" class="admin-form">@csrf
    <div class="admin-grid"><label>Kurir<input name="provider" required value="{{ old('provider',$order->shipment?->provider ?? $order->shipping_provider) }}"></label><label>Layanan<input name="service" required value="{{ old('service',$order->shipment?->service ?? $order->shipping_service) }}"></label></div>
    <label>Nomor resi{{ $isInstant ? ' (opsional untuk kurir internal)' : '' }}<input name="tracking_number" @unless($isInstant) required @endunless value="{{ old('tracking_number',$order->shipment?->tracking_number) }}"></label>
    <label>Tanggal kirim<input type="datetime-local" name="shipped_at" value="{{ old('shipped_at',$order->shipment?->shipped_at?->format('Y-m-d\TH:i')) }}"></label>
    <label>Catatan pengiriman<textarea name="notes">{{ old('notes',$order->shipment?->notes) }}</textarea></label>
    <div class="admin-form-actions"><button class="button primary">Simpan resi</button></div>
  </form>
  @else
    <p class="muted">Resi: {{ $order->shipment?->tracking_number ?? 'Belum tersedia' }}. Pesanan harus lunas dan siap dikirim sebelum resi bisa diperbarui.</p>
  @endif
  @php($transitions = collect($order->order_status->allowedTransitions())->filter(fn($state) => $state->value !== 'shipped' && ($order->isPaid() || $state->value === 'cancelled')))
  @if($transitions->isNotEmpty())
    <form method="post" action="{{ route('admin.orders.status',$order) }}" class="admin-form">@csrf
      <label>Status pesanan<select name="status" required>@foreach($transitions as $status)<option value="{{ $status->value }}">{{ $status->label() }}</option>@endforeach</select></label>
      <label>Catatan status<textarea name="note">{{ old('note') }}</textarea></label>
      <div class="admin-form-actions"><button class="button primary">Simpan status</button></div>
    </form>
  @endif
</section>
</div>
<div>
<section class="admin-panel"><h2>Pembayaran</h2>
@forelse($order->payments as $payment)
  <p><strong>{{ $payment->method }}</strong> <span class="{{ \App\Support\StatusPresentation::adminPaymentBadge($payment->status) }}">{{ $payment->status->label() }}</span></p>
  <p class="muted">Ref: {{ $payment->provider_reference ?? '—' }}<br>{{ $payment->paid_at?->format('d M Y H:i') ?? 'Belum diterima' }}</p>
@empty<p class="muted">Belum ada transaksi pembayaran.</p>@endforelse
<dl class="admin-totals">
  <div><dt>Subtotal produk</dt><dd>Rp{{ number_format((float)$order->subtotal,0,',','.') }}</dd></div>
  <div><dt>Diskon</dt><dd>−Rp{{ number_format((float)$order->discount_total,0,',','.') }}</dd></div>
  <div><dt>Pengiriman</dt><dd>Rp{{ number_format((float)$order->shipping_cost,0,',','.') }}</dd></div>
  <div><dt>Total</dt><dd>Rp{{ number_format((float)$order->grand_total,0,',','.') }}</dd></div>
</dl>
</section>
<section class="admin-panel"><h2>Riwayat status</h2><ul class="admin-timeline">@forelse($order->histories as $history)<li><strong>{{ \App\Enums\OrderStatus::tryFrom($history->to_status)?->label() ?? $history->to_status }}</strong><small>{{ $history->created_at->format('d M Y H:i') }} · {{ $history->note }}</small></li>@empty<li>Belum ada riwayat status.</li>@endforelse</ul></section>
</div>
</div>
@endsection
