@extends('admin.layout')
@section('title', 'Kelola Instant — '.$order->order_number)
@section('content')
@php
  $destLat = $order->shipping_rate_snapshot['destination_latitude'] ?? null;
  $destLng = $order->shipping_rate_snapshot['destination_longitude'] ?? null;
  $distKm = $order->shipping_rate_snapshot['distance_km'] ?? null;
  $latestPayment = $order->payments?->sortByDesc('id')->first();
  $canManageInstant = auth()->user()?->canManage('manage-instant-delivery') ?? false;
@endphp
<div class="instant-cms">
  <header class="instant-cms-head">
    <div>
      <h1>Pengantaran Instant · {{ $order->order_number }}</h1>
      <p class="admin-description">{{ $order->recipient_name }} · {{ $order->recipient_phone }} · Ditempatkan {{ $order->placed_at?->format('d M Y, H:i') }} WIB</p>
      <div class="instant-cms-head-meta">
        <span class="instant-status-badge is-{{ $currentStatus }}">{{ $statusLabels[$currentStatus] ?? $currentStatus }}</span>
        <span class="{{ \App\Support\StatusPresentation::adminPaymentBadge($order->payment_status) }}">{{ $order->payment_status->label() }}</span>
        @if($distKm !== null)
          <span class="instant-config-badge">Jarak: {{ number_format((float) $distKm, 1, ',', '.') }} km</span>
        @endif
      </div>
    </div>
    <div class="admin-actions" style="display:flex;gap:8px;flex-wrap:wrap;">
      <a class="button" href="{{ route('admin.orders.show', $order) }}">Detail Pesanan</a>
      <a class="button" href="{{ route('admin.instant.index') }}">← Kembali ke Instant</a>
    </div>
  </header>

  <div class="instant-settings-grid">
    <div style="display:grid;gap:16px;align-content:start;">
      {{-- Ringkasan Pesanan & Pembayaran --}}
      <article class="instant-card">
        <div class="instant-card-head">
          <div>
            <h2>Ringkasan Pesanan &amp; Pembayaran</h2>
            <p>Total transaksi dan status verifikasi pembayaran pelanggan.</p>
          </div>
        </div>
        <div class="instant-field-grid">
          <div>
            <small>Total Pesanan</small>
            <p style="font-size:18px;font-weight:800;">Rp {{ number_format((float) $order->grand_total, 0, ',', '.') }}</p>
          </div>
          <div>
            <small>Metode Pembayaran</small>
            <p style="font-weight:700;">{{ $latestPayment?->method_snapshot['name'] ?? $latestPayment?->method ?? 'Belum dipilih' }}</p>
          </div>
        </div>
        @if(filled($order->shipping_rate_snapshot['etd'] ?? null))
          <p class="muted">Perkiraan saat checkout · {{ $order->shipping_rate_snapshot['etd'] }}</p>
        @endif
        <ul style="list-style:none;padding:0;margin:0;display:grid;gap:6px;font-size:12px;">
          @foreach($order->items as $item)
            <li style="display:flex;justify-content:space-between;gap:10px;padding:6px 0;border-bottom:1px solid #f0f0ea;">
              <span><strong>{{ $item->product_name }}</strong> · {{ collect([$item->variant_size, $item->variant_color])->filter()->implode(' / ') }} × {{ $item->quantity }}</span>
              <strong>Rp {{ number_format((float) $item->line_total, 0, ',', '.') }}</strong>
            </li>
          @endforeach
        </ul>
      </article>

      {{-- Alamat & Titik Lokasi --}}
      <article class="instant-card">
        <div class="instant-card-head">
          <div>
            <h2>Alamat &amp; Titik Lokasi Tujuan</h2>
            <p>Koordinat pelanggan yang digunakan saat evaluasi radius Instant.</p>
          </div>
        </div>
        <p style="font-size:13px;">
          <strong>{{ $order->recipient_name }}</strong> ({{ $order->recipient_phone }})<br>
          {{ $order->address }}, {{ $order->district }}, {{ $order->city }}, {{ $order->province }} {{ $order->postal_code }}
          @if($order->notes)<br><small>Catatan: {{ $order->notes }}</small>@endif
        </p>
        @if($destLat !== null && $destLng !== null)
          <div class="instant-map-box is-tall" data-instant-origin-map data-lat="{{ number_format((float) $destLat, 8, '.', '') }}" data-lng="{{ number_format((float) $destLng, 8, '.', '') }}" data-label="{{ $order->recipient_name }}"></div>
          <p class="admin-note" style="margin:0;">
            Koordinat: <code>{{ number_format((float) $destLat, 6, '.', '') }}, {{ number_format((float) $destLng, 6, '.', '') }}</code>
            @if($distKm !== null) · Jarak {{ number_format((float) $distKm, 1, ',', '.') }} km dari {{ $branch->name }} @endif
            · <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($destLat.','.$destLng) }}" target="_blank" rel="noopener noreferrer">Buka di Google Maps ↗</a>
          </p>
        @endif
      </article>

      {{-- Bukti Serah Terima (Privat) --}}
      @if($shipment?->handover_proof_path)
        <article class="instant-card">
          <div class="instant-card-head">
            <div>
              <h2>Bukti Serah Terima</h2>
              <p>Disimpan secara privat ({{ $shipment->handover_at?->format('d M Y, H:i') ?? 'tercatat' }} WIB).</p>
            </div>
          </div>
          <div class="instant-proof-box">
            <img src="{{ route('admin.instant.proof', $order) }}" alt="Bukti serah terima pesanan {{ $order->order_number }}">
            <a class="button" style="width:fit-content;" href="{{ route('admin.instant.proof', $order) }}" target="_blank" rel="noopener">Buka ukuran penuh ↗</a>
          </div>
        </article>
      @endif
    </div>

    <div style="display:grid;gap:16px;align-content:start;">
      {{-- Form Transisi Status & Petugas --}}
      @if($canManageInstant)
        <article class="instant-card">
          <div class="instant-card-head">
            <div>
              <h2>Perbarui Status &amp; Petugas</h2>
              <p>Transisi mengikuti state machine: pending → preparing → courier_assigned → picked_up → in_transit → delivered.</p>
            </div>
          </div>
          <form method="post" action="{{ route('admin.instant.status', $order) }}" enctype="multipart/form-data" style="display:grid;gap:12px;">
            @csrf
            <label class="instant-field">
              <span>Status pengiriman Instant</span>
              <select name="status" required>
                <option value="{{ $currentStatus }}">{{ $statusLabels[$currentStatus] ?? $currentStatus }} (saat ini)</option>
                @foreach($allowedTransitions as $nextCode)
                  <option value="{{ $nextCode }}" @selected(old('status') === $nextCode)>→ {{ $statusLabels[$nextCode] ?? $nextCode }}</option>
                @endforeach
              </select>
            </label>
            <div class="instant-field-grid">
              <label class="instant-field">
                <span>Nama petugas internal</span>
                <input type="text" name="assigned_courier_name" maxlength="120" value="{{ old('assigned_courier_name', $shipment?->assigned_courier_name) }}" placeholder="Contoh: Mas Andi (Kurir PWT)">
              </label>
              <label class="instant-field">
                <span>Nomor HP petugas</span>
                <input type="text" name="assigned_courier_phone" maxlength="32" value="{{ old('assigned_courier_phone', $shipment?->assigned_courier_phone) }}" placeholder="0812xxxxxxxx">
              </label>
            </div>
            <label class="instant-field">
              <span>Catatan operasional</span>
              <textarea name="note" rows="3" maxlength="500" placeholder="Catatan petugas, kondisi paket, atau penerima">{{ old('note') }}</textarea>
            </label>
            <label class="instant-field">
              <span>Bukti serah terima (JPG/PNG/WebP, maks. 5 MB)</span>
              <input type="file" name="handover_proof" accept="image/jpeg,image/png,image/webp">
              <small>File disimpan di storage privat dan hanya dapat dibuka admin berwenang.</small>
            </label>
            <div style="display:flex;justify-content:flex-end;">
              <button type="submit" class="button primary">Simpan Pembaruan</button>
            </div>
          </form>
        </article>
      @endif

      {{-- Timeline Pengiriman --}}
      <article class="instant-card">
        <div class="instant-card-head">
          <div>
            <h2>Timeline Pengantaran</h2>
            <p>Riwayat perubahan status dan catatan operasional.</p>
          </div>
        </div>
        <ul class="admin-timeline">
          @forelse(($shipment?->trackingHistories?->sortByDesc('occurred_at') ?? collect()) as $row)
            <li>
              <strong>{{ $statusLabels[$row->status] ?? $row->status }}</strong>
              <small>{{ $row->occurred_at?->format('d M Y, H:i') }} WIB · {{ $row->actor_name ?? $row->actor?->name ?? 'Sistem' }}</small>
              @if($row->note)<p>{{ $row->note }}</p>@endif
            </li>
          @empty
            <li class="muted">Belum ada catatan timeline pengantaran Instant.</li>
          @endforelse
        </ul>
      </article>
    </div>
  </div>
</div>
@endsection
