@extends('admin.layout')
@section('title', 'Detail Histori Pengiriman')
@section('content')
@php
  $isInstant = $shipment->isInstant();
  $statusLabels = $isInstant ? \App\Models\Shipment::INSTANT_STATUS_LABELS : \App\Models\Shipment::EXTERNAL_STATUS_LABELS;
  $shippingCost = $shipment->shipping_fee ?? $order?->shipping_cost;
  $timeline = $shipment->trackingHistories->sortByDesc('occurred_at');
@endphp
<div class="admin-title-row">
  <div>
    <h1>Detail Histori Pengiriman</h1>
    <p class="admin-description">{{ $order?->order_number ?? '—' }} · {{ $shipment->branch?->name ?? '—' }} · {{ $isInstant ? 'Instant Planet Shoes' : 'Biteship / Ekspedisi' }}</p>
  </div>
  <div class="admin-actions">
    <a class="button" href="{{ route('admin.shipments.history') }}">← Kembali ke histori</a>
    @if($order)
      <a class="button" href="{{ route('admin.orders.show', $order) }}">Detail Pesanan</a>
      @if($isInstant && auth()->user()?->canManage('view-instant-delivery'))
        <a class="button" href="{{ route('admin.instant.show', $order) }}">Kelola Instant</a>
      @endif
    @endif
  </div>
</div>

<div class="admin-columns">
  <div>
    <section class="admin-panel">
      <h2>Ringkasan Pengiriman</h2>
      <dl class="admin-totals">
        <div><dt>Nomor pesanan</dt><dd>@if($order)<a href="{{ route('admin.orders.show', $order) }}">{{ $order->order_number }}</a>@else — @endif</dd></div>
        <div><dt>Pelanggan</dt><dd>{{ $order?->recipient_name ?? $order?->customer?->name ?? '—' }}</dd></div>
        <div><dt>WhatsApp / telepon pelanggan</dt><dd>{{ $order?->recipient_phone ?? '—' }}</dd></div>
        <div><dt>Cabang</dt><dd>{{ $shipment->branch?->name ?? '—' }}</dd></div>
        <div><dt>Jenis pengiriman</dt><dd>{{ $isInstant ? 'Instant Planet Shoes (kurir internal)' : 'Biteship / Ekspedisi' }}</dd></div>
        <div><dt>Provider</dt><dd>{{ $shipment->provider ?: '—' }}</dd></div>
        <div><dt>Kurir</dt><dd>{{ $shipment->courier_name ?: ($isInstant ? 'Planet Shoes' : '—') }}@if($shipment->courier_code) · {{ $shipment->courier_code }}@endif</dd></div>
        <div><dt>Layanan</dt><dd>{{ $shipment->service ?: $shipment->courier_service_name ?: '—' }}@if($shipment->courier_service_code) · {{ $shipment->courier_service_code }}@endif</dd></div>
        <div>
          <dt>{{ $isInstant ? 'Petugas internal' : 'Nomor resi / waybill' }}</dt>
          <dd>
            @if($isInstant)
              {{ $shipment->assigned_courier_name ?: 'Kurir internal' }}
              @if($shipment->assigned_courier_phone) · {{ $shipment->assigned_courier_phone }}@endif
            @else
              {{ $shipment->tracking_number ?: $shipment->waybill_id ?: '—' }}
              @if($shipment->waybill_id && $shipment->tracking_number && $shipment->waybill_id !== $shipment->tracking_number)
                · Waybill {{ $shipment->waybill_id }}
              @endif
            @endif
          </dd>
        </div>
        <div><dt>Ongkir dibayar pelanggan</dt><dd>Rp{{ number_format((float) ($shippingCost ?? 0), 0, ',', '.') }}</dd></div>
        <div><dt>Ongkir aktual</dt><dd>{{ $shipment->actual_shipping_cost !== null ? 'Rp'.number_format((float) $shipment->actual_shipping_cost, 0, ',', '.') : '—' }}</dd></div>
        <div>
          <dt>Status pengiriman</dt>
          <dd>
            <span class="{{ \App\Support\StatusPresentation::adminShipmentBadge($shipment->statusGroup()) }}">{{ $shipment->statusLabel() }}</span>
            <small style="display:block;margin-top:4px;">Kode {{ $isInstant ? 'Instant' : 'Biteship' }}: {{ $shipment->rawStatus() }}</small>
          </dd>
        </div>
        <div><dt>Status pembuatan</dt><dd>{{ $shipment->creation_status ?: '—' }}@if($shipment->creation_error)<small style="display:block;color:#b91c1c;">{{ $shipment->creation_error }}</small>@endif</dd></div>
        <div><dt>Dibuat</dt><dd>{{ $shipment->created_at?->format('d M Y H:i') ?? '—' }} WIB</dd></div>
        <div><dt>Diperbarui</dt><dd>{{ $shipment->updated_at?->format('d M Y H:i') ?? '—' }} WIB</dd></div>
        <div><dt>Dikirim</dt><dd>{{ $shipment->shipped_at?->format('d M Y H:i') ?? '—' }}</dd></div>
        <div><dt>Terkirim</dt><dd>{{ $shipment->delivered_at?->format('d M Y H:i') ?? '—' }}</dd></div>
        <div><dt>Sync tracking terakhir</dt><dd>{{ $shipment->tracking_synced_at?->format('d M Y H:i') ?? '—' }}</dd></div>
      </dl>
      @if($shipment->notes)<p><strong>Catatan pengiriman:</strong> {{ $shipment->notes }}</p>@endif
      @if($order?->address)
        <p><strong>Alamat tujuan:</strong><br>{{ $order->recipient_name }} · {{ $order->recipient_phone }}<br>{{ $order->address }}@if($order->village), {{ $order->village }}@endif, {{ $order->district }}, {{ $order->city }}, {{ $order->province }} {{ $order->postal_code }}</p>
      @endif
      @if($shipment->tracking_link)
        <p><a class="button" href="{{ $shipment->tracking_link }}" target="_blank" rel="noopener noreferrer">Buka tracking kurir →</a></p>
      @endif
      @if(! $isInstant && $shipment->creation_status === \App\Models\Shipment::CREATION_FAILED && auth()->user()?->canManage('manage-orders') && $order)
        <form method="post" action="{{ route('admin.orders.shipment.retry', $order) }}">
          @csrf
          <button class="button primary" type="submit">Retry buat pengiriman Biteship</button>
        </form>
      @endif
    </section>

    <section class="admin-panel">
      <h2>Timeline &amp; Histori Pengiriman</h2>
      <ul class="admin-timeline shipment-timeline">
        @forelse($timeline as $row)
          <li>
            <strong>{{ $statusLabels[$row->status] ?? ($row->status ?: 'Pembaruan pengiriman') }}</strong>
            <small>{{ $row->occurred_at?->format('d M Y · H:i') }} WIB · {{ $row->actor_name ?? $row->actor?->name ?? 'Sistem' }}@if($row->location) · {{ $row->location }}@endif</small>
            @if($row->status)<small>Kode status: {{ $row->status }}</small>@endif
            @if($row->note)<p>{{ $row->note }}</p>@endif
          </li>
        @empty
          <li>
            <strong>Pengiriman dibuat · {{ $shipment->statusLabel() }}</strong>
            <small>{{ $shipment->created_at?->format('d M Y · H:i') }} WIB · {{ $isInstant ? 'Sistem Instant Planet Shoes' : 'Sistem/Biteship' }}</small>
            <p>Belum ada riwayat pembaruan tracking tambahan.</p>
          </li>
        @endforelse
      </ul>
    </section>
  </div>

  <div>
    <section class="admin-panel">
      <h2>Log API Pengiriman</h2>
      @if($shipment->apiLogs->isNotEmpty())
        <ul class="admin-timeline shipment-api-logs">
          @foreach($shipment->apiLogs as $log)
            <li>
              <strong>{{ $log->action ?: 'API call' }} · {{ $log->is_success ? 'Berhasil' : 'Gagal' }}</strong>
              <small>{{ $log->created_at?->format('d M Y · H:i') }} WIB · {{ $log->method }} {{ $log->endpoint }}@if($log->http_status) · HTTP {{ $log->http_status }}@endif</small>
              @if($log->error_message)<p class="shipment-error-text">{{ $log->error_message }}</p>@endif
            </li>
          @endforeach
        </ul>
      @else
        <p class="muted">Belum ada log API untuk pengiriman ini.</p>
      @endif
    </section>
    <section class="admin-panel">
      <h2>Status Terkait</h2>
      <dl class="admin-totals">
        <div><dt>Status pesanan</dt><dd><span class="{{ \App\Support\StatusPresentation::adminOrderBadge($order?->order_status) }}">{{ $order?->order_status?->label() ?? '—' }}</span></dd></div>
        <div><dt>Status pembayaran</dt><dd><span class="{{ \App\Support\StatusPresentation::adminPaymentBadge($order?->payment_status) }}">{{ $order?->payment_status?->label() ?? '—' }}</span></dd></div>
        <div><dt>Status pengiriman</dt><dd><span class="{{ \App\Support\StatusPresentation::adminShipmentBadge($shipment->statusGroup()) }}">{{ $shipment->statusLabel() }}</span></dd></div>
      </dl>
    </section>
  </div>
</div>
@endsection
