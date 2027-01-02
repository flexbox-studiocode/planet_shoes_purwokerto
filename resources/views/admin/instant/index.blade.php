@extends('admin.layout')
@section('title', 'Instant Planet Shoes (Purwokerto)')
@section('content')
@php
  $canManageInstant = auth()->user()?->canManage('manage-instant-delivery') ?? false;
  $enabledVal = (bool) old('instant_delivery_enabled', $branch->instant_delivery_enabled);
  $radiusVal = (int) old('instant_delivery_radius_km', $branch->instant_delivery_radius_km ?? 15);
  $openVal = old('instant_open_time', $branch->instant_open_time ?: '09:00');
  $closeVal = old('instant_close_time', $branch->instant_close_time ?: '21:00');
  $cutoffVal = old('instant_cutoff_time', $branch->instant_cutoff_time ?? '');
  $etaVal = old('instant_eta_text', $branch->instant_eta_text ?: 'Estimasi 1–3 jam pada jam operasional toko');
  $originLat = $branch->latitude !== null ? number_format((float) $branch->latitude, 8, '.', '') : '';
  $originLng = $branch->longitude !== null ? number_format((float) $branch->longitude, 8, '.', '') : '';
@endphp

<div class="instant-cms">
  <header class="instant-cms-head">
    <div>
      <h1>Instant Planet Shoes</h1>
      <p class="admin-description">Pengantaran internal gratis khusus wilayah {{ $branch->name }} ({{ $branch->code() }}). Cabang Purbalingga selalu nonaktif.</p>
      <div class="instant-cms-head-meta">
        <span class="instant-status-pill {{ $branch->instant_delivery_enabled ? 'is-active' : 'is-inactive' }}">
          {{ $branch->instant_delivery_enabled ? 'Layanan Aktif' : 'Layanan Nonaktif' }}
        </span>
        <span class="instant-config-badge">Versi Konfigurasi #{{ $branch->instant_config_version ?? 1 }}</span>
        <span class="instant-config-badge">Zona Waktu: Asia/Jakarta (WIB)</span>
      </div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <a class="button" href="{{ route('admin.shipments.history', ['type' => 'instant']) }}">Histori Instant</a>
    </div>
  </header>

  {{-- 1. Dashboard Overview (data nyata dari database) --}}
  <section class="instant-kpi-grid" aria-label="Ringkasan layanan Instant">
    <article class="instant-kpi-card is-accent">
      <span class="instant-kpi-label">Status Layanan</span>
      <span class="instant-kpi-value">{{ $branch->instant_delivery_enabled ? 'Aktif' : 'Nonaktif' }}</span>
      <span class="instant-kpi-sub">{{ $branch->name }} · Rp0</span>
    </article>
    <article class="instant-kpi-card">
      <span class="instant-kpi-label">Radius Maksimal</span>
      <span class="instant-kpi-value">{{ (int) ($branch->instant_delivery_radius_km ?? 15) }} km</span>
      <span class="instant-kpi-sub">Garis lurus (Haversine)</span>
    </article>
    <article class="instant-kpi-card">
      <span class="instant-kpi-label">Jam Operasional</span>
      <span class="instant-kpi-value">{{ $branch->instant_open_time && $branch->instant_close_time ? $branch->instant_open_time.'–'.$branch->instant_close_time : 'Belum diatur' }}</span>
      <span class="instant-kpi-sub">Batas proses hari ini {{ $branch->instant_cutoff_time ? $branch->instant_cutoff_time.' WIB' : 'mengikuti jam tutup' }}</span>
    </article>
    <article class="instant-kpi-card">
      <span class="instant-kpi-label">Total Pesanan Instant</span>
      <span class="instant-kpi-value">{{ number_format($stats['total'] ?? 0, 0, ',', '.') }}</span>
      <span class="instant-kpi-sub">Sepanjang waktu</span>
    </article>
    <article class="instant-kpi-card">
      <span class="instant-kpi-label">Menunggu Diproses</span>
      <span class="instant-kpi-value">{{ number_format($stats['waiting'] ?? 0, 0, ',', '.') }}</span>
      <span class="instant-kpi-sub">Pending &amp; disiapkan</span>
    </article>
    <article class="instant-kpi-card">
      <span class="instant-kpi-label">Sedang Diantar</span>
      <span class="instant-kpi-value">{{ number_format($stats['in_transit'] ?? 0, 0, ',', '.') }}</span>
      <span class="instant-kpi-sub">Kurir ditugaskan / jalan</span>
    </article>
    <article class="instant-kpi-card">
      <span class="instant-kpi-label">Selesai Diantar</span>
      <span class="instant-kpi-value">{{ number_format($stats['delivered'] ?? 0, 0, ',', '.') }}</span>
      <span class="instant-kpi-sub">Telah diterima pelanggan</span>
    </article>
    <article class="instant-kpi-card">
      <span class="instant-kpi-label">Batas Proses Hari Ini</span>
      <span class="instant-kpi-value">{{ $branch->instant_cutoff_time ? $branch->instant_cutoff_time.' WIB' : '—' }}</span>
      <span class="instant-kpi-sub">Batas terima pesanan harian</span>
    </article>
  </section>

  {{-- 2. Pengaturan Operasional Terstruktur --}}
  <form method="post" action="{{ route('admin.instant.settings.update') }}" id="instant-settings-form" data-instant-settings-form>
    @csrf
    <div class="instant-settings-grid">
      {{-- Card Status Layanan --}}
      <article class="instant-card">
        <div class="instant-card-head">
          <div>
            <h2>Status Layanan</h2>
            <p>Aktifkan atau jeda pengantaran internal di halaman checkout.</p>
          </div>
          <span class="instant-status-pill {{ $enabledVal ? 'is-active' : 'is-inactive' }}" data-instant-preview-pill>
            {{ $enabledVal ? 'Aktif' : 'Nonaktif' }}
          </span>
        </div>
        <label class="instant-toggle-row">
          <div>
            <strong>Aktifkan Instant Planet Shoes</strong>
            <span>Gratis ongkir (Rp0) khusus cabang {{ $branch->name }}.</span>
          </div>
          <span class="instant-switch">
            <input type="checkbox" name="instant_delivery_enabled" value="1" @checked($enabledVal) @disabled(! $canManageInstant) data-instant-input="enabled">
            <span class="instant-switch-track" aria-hidden="true"></span>
          </span>
        </label>
        <p class="instant-info-note">
          Cabang <strong>Planet Shoes Purbalingga</strong> dikunci permanen sebagai <strong>nonaktif</strong> dan tidak akan pernah menampilkan tarif Instant.
          Setiap penyimpanan akan menaikkan versi konfigurasi sehingga cache tarif checkout otomatis disegarkan.
        </p>
      </article>

      {{-- Card Radius Pengantaran --}}
      <article class="instant-card">
        <div class="instant-card-head">
          <div>
            <h2>Radius Pengantaran</h2>
            <p>Tentukan jarak jangkauan maksimal dari toko Purwokerto.</p>
          </div>
          <span class="instant-config-badge">Maks. 15 km</span>
        </div>
        <label class="instant-field">
          <span>Radius maksimal (km)</span>
          <input type="number" name="instant_delivery_radius_km" min="1" max="15" required value="{{ $radiusVal }}" @disabled(! $canManageInstant) data-instant-input="radius">
          <small>Atur jangkauan antara 1 dan 15 km.</small>
        </label>
        <p class="instant-info-note">
          Perhitungan jarak menggunakan metode geografis garis lurus <strong>Haversine</strong> dari koordinat origin resmi ke pin alamat pelanggan, bukan jarak rute jalan raya.
        </p>
      </article>

      {{-- Card Jam Operasional (Format 24 Jam HH:mm) --}}
      <article class="instant-card">
        <div class="instant-card-head">
          <div>
            <h2>Jam Operasional (24 Jam WIB)</h2>
            <p>Pelanggan dalam radius dapat memesan di luar jam layanan. Pesanan mulai diproses pada jam buka berikutnya setelah pembayaran terverifikasi.</p>
          </div>
          <span class="instant-config-badge">Asia/Jakarta</span>
        </div>
        <div class="instant-field-grid is-3">
          <label class="instant-field">
            <span>Jam buka</span>
            <input type="text" class="instant-time-input" name="instant_open_time" inputmode="numeric" maxlength="5" pattern="^([01]\d|2[0-3]):[0-5]\d$" placeholder="09:00" required value="{{ $openVal }}" @disabled(! $canManageInstant) data-instant-input="open">
            @error('instant_open_time')<small style="color:#b91c1c;">{{ $message }}</small>@enderror
          </label>
          <label class="instant-field">
            <span>Jam tutup</span>
            <input type="text" class="instant-time-input" name="instant_close_time" inputmode="numeric" maxlength="5" pattern="^([01]\d|2[0-3]):[0-5]\d$" placeholder="21:00" required value="{{ $closeVal }}" @disabled(! $canManageInstant) data-instant-input="close">
            @error('instant_close_time')<small style="color:#b91c1c;">{{ $message }}</small>@enderror
          </label>
          <label class="instant-field">
            <span>Batas proses hari yang sama</span>
            <input type="text" class="instant-time-input" name="instant_cutoff_time" inputmode="numeric" maxlength="5" pattern="^([01]\d|2[0-3]):[0-5]\d$" placeholder="20:00" value="{{ $cutoffVal }}" @disabled(! $canManageInstant) data-instant-input="cutoff">
            @error('instant_cutoff_time')<small style="color:#b91c1c;">{{ $message }}</small>@enderror
          </label>
        </div>
        <label class="instant-field">
          <span>Estimasi pengantaran (tampil di checkout)</span>
          <input type="text" name="instant_eta_text" maxlength="120" value="{{ $etaVal }}" placeholder="Contoh: Estimasi 1–3 jam pada jam operasional toko" @disabled(! $canManageInstant) data-instant-input="eta">
          <small>Ditampilkan saat checkout pada jam layanan. Di luar jam tersebut, checkout menampilkan jadwal buka berikutnya.</small>
        </label>
      </article>

      {{-- Card Lokasi Asal Resmi (Protected) --}}
      <article class="instant-card">
        <div class="instant-card-head">
          <div>
            <h2>Lokasi Asal (Origin Resmi)</h2>
            <p>Titik acuan resmi {{ $branch->name }} yang dilindungi dari perubahan acak.</p>
          </div>
          <span class="instant-verified-badge">✓ Terverifikasi</span>
        </div>
        <div class="instant-field-grid">
          <label class="instant-field">
            <span>Latitude</span>
            <input type="text" value="{{ $originLat }}" readonly aria-label="Latitude origin resmi">
          </label>
          <label class="instant-field">
            <span>Longitude</span>
            <input type="text" value="{{ $originLng }}" readonly aria-label="Longitude origin resmi">
          </label>
        </div>
        <div class="instant-field">
          <span>Alamat toko</span>
          <p class="muted" style="font-size:12px;margin:0;">{{ $branch->address }}</p>
        </div>
        @if($originLat && $originLng)
          <div class="instant-map-box" data-instant-origin-map data-lat="{{ $originLat }}" data-lng="{{ $originLng }}" data-label="{{ $branch->name }}" data-radius-km="{{ $radiusVal }}"></div>
        @endif
      </article>

      {{-- Card Pratinjau Informasi Checkout --}}
      <article class="instant-card is-full">
        <div class="instant-card-head">
          <div>
            <h2>Pratinjau Tampilan Checkout</h2>
            <p>Gambaran langsung kartu Instant Planet Shoes yang dilihat pelanggan di halaman checkout.</p>
          </div>
          <span class="instant-config-badge">Live Preview</span>
        </div>
        <div class="instant-preview-card" data-instant-preview-card>
          <div class="instant-preview-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8Z"/></svg>
          </div>
          <div class="instant-preview-body">
            <strong>Instant Planet Shoes</strong>
            <span data-instant-preview-meta>Pengantaran internal khusus wilayah Purwokerto · Maks. radius {{ $radiusVal }} km</span>
            <span data-instant-preview-hours>{{ $etaVal }} · Jam operasional {{ $openVal }} – {{ $closeVal }} WIB @if($cutoffVal)· Batas proses hari yang sama {{ $cutoffVal }} WIB @endif</span>
          </div>
          <div class="instant-preview-price">
            <strong>Rp 0 (Gratis)</strong>
            <small data-instant-preview-state>{{ $enabledVal ? 'Tersedia sesuai radius' : 'Sedang nonaktif' }}</small>
          </div>
        </div>
      </article>
    </div>

    @if($canManageInstant)
      <div class="instant-save-bar" style="margin-top:16px;">
        <p>Perubahan langsung berlaku di checkout dan menyegarkan cache tarif secara otomatis.</p>
        <button type="submit" class="button primary">Simpan Pengaturan</button>
      </div>
    @endif
  </form>

  {{-- 3. Daftar Pesanan Instant --}}
  <section class="instant-card" aria-labelledby="instant-orders-heading">
    <div class="instant-card-head">
      <div>
        <h2 id="instant-orders-heading">Pengelolaan Pesanan Instant</h2>
        <p>Daftar seluruh pesanan cabang Purwokerto yang menggunakan kurir internal.</p>
      </div>
    </div>

    <form method="get" class="instant-filter-bar">
      <label class="instant-field">
        <span>Cari pesanan</span>
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Nomor pesanan, nama, WA, atau kurir…">
      </label>
      <label class="instant-field">
        <span>Status pengiriman</span>
        <select name="instant_status">
          <option value="">Semua status</option>
          @foreach($statusLabels as $code => $label)
            <option value="{{ $code }}" @selected(request('instant_status') === $code)>{{ $label }}</option>
          @endforeach
        </select>
      </label>
      <label class="instant-field">
        <span>Dari tanggal</span>
        <input type="date" name="date_from" value="{{ request('date_from') }}">
      </label>
      <label class="instant-field">
        <span>Sampai tanggal</span>
        <input type="date" name="date_to" value="{{ request('date_to') }}">
      </label>
      <div style="display:flex;gap:8px;">
        <button type="submit" class="button primary">Filter</button>
        @if(request()->hasAny(['q', 'instant_status', 'date_from', 'date_to']))
          <a href="{{ route('admin.instant.index') }}" class="button">Reset</a>
        @endif
      </div>
    </form>

    @if($orders->isEmpty())
      <div class="instant-empty">
        <strong>Belum ada pesanan Instant Planet Shoes</strong>
        <span>Pesanan dengan layanan kurir internal Purwokerto akan muncul di sini.</span>
      </div>
    @else
      <div class="admin-table-scroll">
        <table class="admin-table">
          <thead>
            <tr>
              <th>Pesanan &amp; Tanggal</th>
              <th>Penerima &amp; WhatsApp</th>
              <th>Alamat &amp; Jarak</th>
              <th>Kurir Internal</th>
              <th>Status Instant</th>
              <th>Pembayaran</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            @foreach($orders as $order)
              @php
                $ship = $order->shipment;
                $st = $ship?->shipping_status ?: \App\Models\Shipment::INSTANT_PENDING;
                $dist = $order->shipping_rate_snapshot['distance_km'] ?? null;
              @endphp
              <tr>
                <td>
                  <strong>{{ $order->order_number }}</strong>
                  <small style="display:block;">{{ $order->placed_at?->format('d M Y, H:i') }} WIB</small>
                </td>
                <td>
                  <strong>{{ $order->recipient_name }}</strong>
                  <small style="display:block;">{{ $order->recipient_phone }}</small>
                </td>
                <td>
                  <span>{{ \Illuminate\Support\Str::limit($order->address, 48) }}</span>
                  <small style="display:block;">{{ $order->district }}, {{ $order->city }}@if($dist !== null) · <strong>{{ number_format((float) $dist, 1, ',', '.') }} km</strong>@endif</small>
                </td>
                <td>
                  {{ $ship?->assigned_courier_name ?? 'Belum ditugaskan' }}
                  @if($ship?->assigned_courier_phone)<small style="display:block;">{{ $ship->assigned_courier_phone }}</small>@endif
                </td>
                <td>
                  <span class="instant-status-badge is-{{ $st }}">{{ $statusLabels[$st] ?? $st }}</span>
                </td>
                <td>
                  <span class="{{ \App\Support\StatusPresentation::adminPaymentBadge($order->payment_status) }}">{{ $order->payment_status->label() }}</span>
                </td>
                <td>
                  <a class="button" href="{{ route('admin.instant.show', $order) }}">Detail</a>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
    @include('admin.partials.pagination', ['records' => $orders])
  </section>
</div>

<script>
(() => {
  const form = document.querySelector('[data-instant-settings-form]');
  if (!form) return;
  const get = key => form.querySelector(`[data-instant-input="${key}"]`);
  const pill = form.querySelector('[data-instant-preview-pill]');
  const meta = form.querySelector('[data-instant-preview-meta]');
  const hours = form.querySelector('[data-instant-preview-hours]');
  const state = form.querySelector('[data-instant-preview-state]');

  const sync = () => {
    const enabled = Boolean(get('enabled')?.checked);
    const radius = get('radius')?.value || '15';
    const open = get('open')?.value || '09:00';
    const close = get('close')?.value || '21:00';
    const cutoff = get('cutoff')?.value || '';
    const eta = get('eta')?.value || 'Estimasi 1–3 jam pada jam operasional toko';
    if (pill) {
      pill.textContent = enabled ? 'Aktif' : 'Nonaktif';
      pill.classList.toggle('is-active', enabled);
      pill.classList.toggle('is-inactive', !enabled);
    }
    if (meta) meta.textContent = `Pengantaran internal khusus wilayah Purwokerto · Maks. radius ${radius} km`;
    if (hours) hours.textContent = `${eta} · Jam operasional ${open} – ${close} WIB${cutoff ? ` · Batas proses hari yang sama ${cutoff} WIB` : ''}`;
    if (state) state.textContent = enabled ? 'Tersedia sesuai radius' : 'Sedang nonaktif';
  };
  form.addEventListener('input', sync);
  form.addEventListener('change', sync);
})();
</script>
@endsection
