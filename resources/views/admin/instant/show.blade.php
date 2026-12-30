@extends('admin.layout')
@section('title', 'Kelola Instant — '.$order->order_number)
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Pengantaran Instant · {{ $order->order_number }}</h1>
    <p class="admin-description">{{ $order->recipient_name }} · {{ $order->recipient_phone }} · Status saat ini: <strong>{{ $statusLabels[$currentStatus] ?? $currentStatus }}</strong></p>
  </div>
  <div class="admin-actions">
    <a class="button" href="{{ route('admin.orders.show', $order) }}">Detail Pesanan</a>
    <a class="button" href="{{ route('admin.instant.index') }}">Kembali</a>
  </div>
</div>

<div class="admin-columns">
  <div>
    <section class="admin-panel">
      <h2>Alamat &amp; Koordinat Tujuan</h2>
      <p><strong>{{ $order->recipient_name }}</strong> ({{ $order->recipient_phone }})<br>{{ $order->address }}, {{ $order->district }}, {{ $order->city }}, {{ $order->province }} {{ $order->postal_code }}</p>
      @php
        $destLat = $order->shipping_rate_snapshot['destination_latitude'] ?? null;
        $destLng = $order->shipping_rate_snapshot['destination_longitude'] ?? null;
        $distKm = $order->shipping_rate_snapshot['distance_km'] ?? null;
      @endphp
      @if($destLat !== null && $destLng !== null)
        <p class="admin-note">
          Koordinat: <code>{{ number_format((float)$destLat, 6, '.', '') }}, {{ number_format((float)$destLng, 6, '.', '') }}</code>
          @if($distKm !== null) · Jarak {{ number_format((float)$distKm, 1, ',', '.') }} km dari {{ $branch->name }} @endif
          · <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($destLat.','.$destLng) }}" target="_blank" rel="noopener noreferrer">Buka Google Maps</a>
        </p>
      @endif
      @if($shipment?->handover_proof_path)
        <p class="admin-note">
          Bukti serah terima tersimpan ({{ $shipment->handover_at?->format('d M Y H:i') ?? 'tercatat' }}):
          <a href="{{ route('admin.instant.proof', $order) }}" target="_blank" rel="noopener">Lihat bukti serah terima</a>
        </p>
      @endif
    </section>

    @if(auth()->user()?->canManage('manage-instant-delivery'))
    <section class="admin-panel">
      <h2>Perbarui Status &amp; Petugas Instant</h2>
      <form method="post" action="{{ route('admin.instant.status', $order) }}" enctype="multipart/form-data" class="admin-form">
        @csrf
        <label>Status pengiriman Instant
          <select name="status" required>
            <option value="{{ $currentStatus }}">{{ $statusLabels[$currentStatus] ?? $currentStatus }} (saat ini)</option>
            @foreach($allowedTransitions as $nextCode)
              <option value="{{ $nextCode }}" @selected(old('status') === $nextCode)>→ {{ $statusLabels[$nextCode] ?? $nextCode }}</option>
            @endforeach
          </select>
        </label>
        <div class="admin-grid">
          <label>Nama petugas internal
            <input type="text" name="assigned_courier_name" maxlength="120" value="{{ old('assigned_courier_name', $shipment?->assigned_courier_name) }}" placeholder="Contoh: Mas Andi (Kurir PWT)">
          </label>
          <label>Nomor HP petugas
            <input type="text" name="assigned_courier_phone" maxlength="32" value="{{ old('assigned_courier_phone', $shipment?->assigned_courier_phone) }}" placeholder="0812xxxxxxxx">
          </label>
        </div>
        <label>Catatan pengantaran
          <textarea name="note" rows="3" maxlength="500" placeholder="Catatan petugas, kondisi paket, atau penerima">{{ old('note') }}</textarea>
        </label>
        <label>Bukti serah terima (foto JPG/PNG/WebP, maks. 5 MB)
          <input type="file" name="handover_proof" accept="image/jpeg,image/png,image/webp">
        </label>
        <div class="admin-form-actions">
          <button type="submit" class="button primary">Simpan pembaruan Instant</button>
        </div>
      </form>
    </section>
    @endif
  </div>

  <div>
    <section class="admin-panel">
      <h2>Histori Pengantaran Instant</h2>
      <ul class="admin-timeline">
        @forelse(($shipment?->trackingHistories?->sortByDesc('occurred_at') ?? collect()) as $row)
          <li>
            <strong>{{ $statusLabels[$row->status] ?? $row->status }}</strong>
            <small>{{ $row->occurred_at?->format('d M Y, H:i') }} WIB · {{ $row->actor_name ?? $row->actor?->name ?? 'Sistem' }}</small>
            @if($row->note)<p>{{ $row->note }}</p>@endif
          </li>
        @empty
          <li class="muted">Belum ada catatan histori pengantaran Instant.</li>
        @endforelse
      </ul>
    </section>
  </div>
</div>
@endsection
