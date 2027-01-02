@extends('admin.layout')
@section('title','Integrasi')
@section('content')
<h1>Integrasi</h1><p class="admin-description">Status penyedia pembayaran dan pengiriman yang tersedia.</p>
@include('admin.partials.settings-tabs')
@php
  $shippingLabel = match ($shippingProvider) {
    'biteship' => 'Biteship',
    'mock' => 'Mock (pengujian)',
    default => 'Belum dipilih',
  };
  $courierConnected = $shippingProvider === 'biteship' ? $biteshipConfigured : in_array($shippingProvider, ['mock'], true);

  // Map DOIT health into one of the 7 states from the spec.
  $doitState = $doitHealth['state'] ?? 'not_configured';
  if (! $doitConfigured && $doitState !== 'connection_failed' && $doitState !== 'config_incomplete') {
    $doitState = 'not_configured';
  }
  $doitStateLabel = match ($doitState) {
    'connected_live' => 'Terhubung production',
    'connected_sandbox' => 'Terhubung sandbox',
    'connection_failed' => 'Koneksi gagal',
    'config_incomplete' => 'Konfigurasi belum lengkap',
    'ready_to_test' => 'Siap diuji',
    default => $doitConfigured ? 'Siap diuji' : 'Belum dikonfigurasi',
  };
  $doitTone = match ($doitState) {
    'connected_live', 'connected_sandbox' => 'green',
    'connection_failed' => '',
    'config_incomplete', 'ready_to_test' => 'yellow',
    default => '',
  };
  $doitWebhookVerified = (bool) ($doitWebhook['verified'] ?? false);
  $doitWebhookLastAt = isset($doitWebhook['last_at']) && $doitWebhook['last_at']
    ? \Illuminate\Support\Carbon::parse($doitWebhook['last_at']) : null;
  $doitWebhookFailures = $doitWebhook['failures'] ?? [];
  $doitMethods = $doitHealth['methods'] ?? [];
  $hasVa = collect($doitMethods)->contains(fn ($m) => stripos($m, 'VA') !== false || stripos($m, 'virtual') !== false || stripos($m, 'mandiri') !== false || stripos($m, 'bni') !== false || stripos($m, 'bri') !== false || stripos($m, 'cimb') !== false || stripos($m, 'permata') !== false || stripos($m, 'maybank') !== false || stripos($m, 'danamon') !== false);
  $hasQris = collect($doitMethods)->contains(fn ($m) => stripos($m, 'qris') !== false);
  $doitCheckedAt = isset($doitHealth['checked_at']) ? \Illuminate\Support\Carbon::parse($doitHealth['checked_at']) : null;
@endphp
<div class="admin-columns equal">
<section class="admin-form">
  <h2>Pembayaran</h2>
  <p class="admin-integration-status"><strong>Payment gateway</strong> <span class="admin-badge {{ $doitTone }}">{{ $doitStateLabel }}</span></p>
  <label>Provider<input readonly value="DOIT.id"></label>
  <label>Lingkungan<input readonly value="{{ $doitEnvironment === 'live' ? 'Production / live' : ($doitEnvironment === 'sandbox' ? 'Sandbox / test' : 'Belum diketahui') }}"></label>
  <label>Konfigurasi kredensial<input readonly value="{{ $doitConfigured ? 'Lengkap' : 'Belum lengkap' }}"></label>
  <label>Webhook secret<input readonly value="{{ $doitWebhookSecret ? 'Tersedia' : 'Belum dikonfigurasi' }}"></label>
  <label>Status webhook<input readonly value="{{ $doitWebhookVerified ? 'Terverifikasi (ada webhook DOIT diterima)' : ($doitWebhookSecret ? 'Belum terverifikasi' : 'Belum dikonfigurasi') }}"></label>
  @if($doitWebhookLastAt)
    <label>Webhook terakhir<input readonly value="{{ $doitWebhookLastAt->format('d M Y H:i') }} WIB{{ !empty($doitWebhook['last_event']) ? ' · ' . $doitWebhook['last_event'] : '' }}"></label>
  @endif
  @if($doitCheckedAt)
    <label>Pemeriksaan terakhir<input readonly value="{{ $doitCheckedAt->format('d M Y H:i') }} WIB"></label>
  @endif
  @if($doitHealth && !empty($doitHealth['message']))
    <p class="admin-note {{ ($doitHealth['ok'] ?? false) ? '' : 'warning' }}">{{ $doitHealth['message'] }}</p>
  @endif
  @if($doitHealth && !($doitHealth['ok'] ?? false) && empty($doitHealth['methods']))
    <p class="admin-note">Metode belum dapat diverifikasi. Jalankan Tes Koneksi setelah kredensial diisi.</p>
  @endif
  @if(!empty($doitWebhookFailures))
    <p class="admin-note warning">Webhook terakhir perlu ditindaklanjuti:
      @foreach($doitWebhookFailures as $failure)
        [{{ $failure['status'] }} · {{ $failure['at'] }}@if($failure['reference']) · {{ $failure['reference'] }}@endif]@if(!$loop->last) @endif
      @endforeach
    </p>
  @endif
  <p class="admin-note">Kredensial DOIT.id dikelola melalui environment server (Coolify). Nilai rahasia tidak pernah ditampilkan di sini.</p>
  <label class="check"><input disabled type="checkbox" @checked($hasVa)> Virtual Account</label>
  <label class="check"><input disabled type="checkbox" @checked($hasQris)> QRIS</label>
  @if($doitMethods !== [])
    <p class="admin-note">Metode aktif dari DOIT: {{ implode(', ', $doitMethods) }}</p>
  @endif
  <p>Transfer manual: {{ $manualAvailable ? 'Dikonfigurasi' : 'Belum dikonfigurasi' }}</p>
  <div class="admin-form-actions">
    <form method="post" action="{{ route('admin.settings.integrations.doit.test') }}">@csrf<button class="button" type="submit">Tes Koneksi</button></form>
    <form method="post" action="{{ route('admin.settings.integrations.doit.webhook') }}">@csrf<button class="button" type="submit">Status Webhook</button></form>
    <form method="post" action="{{ route('admin.settings.integrations.doit.webhook_test') }}">@csrf<button class="button" type="submit">Tes Route &amp; Signature Webhook</button></form>
  </div>
  <p class="admin-note">URL webhook yang harus diisi di portal DOIT.id: <code>{{ route('webhooks.payment', ['provider' => 'doit']) }}</code> (metode POST, HTTPS, tanpa login).</p>
</section>
<section class="admin-panel">
  <h2>Pengiriman per Cabang</h2>
  <p class="admin-integration-status">
    <strong>Agregator / kurir: {{ $shippingLabel }}</strong>
    <span class="admin-badge {{ $courierConnected ? 'yellow' : '' }}">{{ $courierConnected ? 'Provider siap' : 'Provider belum terhubung' }}</span>
  </p>
  <p class="admin-note">Pesanan otomatis mengikuti cabang pembelian pelanggan: pesanan dari <strong>Purwokerto</strong> memotong stok dan dikirim dari alamat Purwokerto; pesanan dari <strong>Purbalingga</strong> memotong stok dan dikirim dari alamat Purbalingga.</p>
  @foreach($shippingBranches as $index => $branch)
    @php
      $bagName = 'shipping_'.$branch->slug;
      $branchErrors = $errors->getBag($bagName);
      $hasErrors = $branchErrors->any();
      $isPurwokerto = $branch->slug === \App\Models\Branch::PURWOKERTO;
      $postalCode = $branch->postalCode();
      $coordsReady = $branch->latitude !== null && $branch->longitude !== null;
      $branchReady = $courierConnected && $coordsReady && filled($branch->address);
      $branchInstantActive = $isPurwokerto && $branch->instant_delivery_enabled && $coordsReady;
    @endphp
    <form method="post" action="{{ route('admin.settings.integrations.shipping.update', $branch) }}" class="admin-form" aria-label="Pengiriman {{ $branch->name }}">
      @csrf
      @method('put')
      <p class="admin-integration-status">
        <strong>{{ $index + 1 }}. Cabang {{ $branch->slug === 'purwokerto' ? 'Purwokerto' : 'Purbalingga' }} ({{ $branch->code() }})</strong>
        <span class="admin-badge {{ $branchReady ? 'yellow' : '' }}">{{ $branchReady ? 'Dikonfigurasi' : ($courierConnected ? 'Data belum lengkap' : 'Belum terhubung') }}</span>
      </p>
      @if($hasErrors)
        <div class="admin-errors" role="alert">
          @foreach($branchErrors->all() as $error)
            <p>{{ $error }}</p>
          @endforeach
        </div>
      @endif
      <div class="admin-grid">
        <label>Provider<input readonly value="{{ $shippingLabel }}"></label>
        <label>Layanan<input readonly value="{{ $courierConnected ? 'Mengikuti konfigurasi provider' : 'Belum tersedia' }}"></label>
      </div>
      <div class="admin-grid">
        <label>Nama pengirim / cabang<input name="name" required maxlength="255" value="{{ $hasErrors ? old('name', $branch->name) : $branch->name }}"></label>
        <label>Telepon pengirim<input name="phone" maxlength="32" value="{{ $hasErrors ? old('phone', $branch->phone) : $branch->phone }}" placeholder="08xxxxxxxxxx"></label>
      </div>
      <label>Alamat pengirim<textarea name="address" maxlength="255" placeholder="Jl. ... Kota/Kabupaten, Provinsi 53114">{{ $hasErrors ? old('address', $branch->address) : $branch->address }}</textarea></label>
      <p class="admin-note {{ $postalCode ? '' : 'warning' }}">
        @if($postalCode)
          Kode pos terdeteksi dari alamat: <strong>{{ $postalCode }}</strong>.
        @else
          Kode pos 5 digit belum terdeteksi pada alamat. Sertakan kode pos 5 digit agar tarif dan pickup kurir akurat.
        @endif
      </p>
      <div class="admin-grid">
        <label>Latitude asal<input name="latitude" type="number" step="any" min="-90" max="90" value="{{ $hasErrors ? old('latitude', $branch->latitude) : $branch->latitude }}" placeholder="-7.4168"></label>
        <label>Longitude asal<input name="longitude" type="number" step="any" min="-180" max="180" value="{{ $hasErrors ? old('longitude', $branch->longitude) : $branch->longitude }}" placeholder="109.2430"></label>
      </div>
      <p class="admin-integration-status">
        <strong>Instant Planet Shoes</strong>
        @if($isPurwokerto)
          <span class="admin-badge {{ $branchInstantActive ? 'yellow' : '' }}">{{ $branchInstantActive ? 'Aktif · '.$branch->instant_delivery_radius_km.' km' : 'Nonaktif' }}</span>
        @else
          <span class="admin-badge">Khusus Purwokerto</span>
        @endif
      </p>
      @if($isPurwokerto)
        <div class="admin-grid">
          <label class="check"><input type="checkbox" name="instant_delivery_enabled" value="1" @checked($hasErrors ? old('instant_delivery_enabled') : $branch->instant_delivery_enabled)> Aktifkan pengiriman instan</label>
          <label>Radius gratis ongkir (km)<input name="instant_delivery_radius_km" type="number" min="1" max="15" value="{{ $hasErrors ? old('instant_delivery_radius_km', $branch->instant_delivery_radius_km ?: 15) : ($branch->instant_delivery_radius_km ?: 15) }}"></label>
        </div>
        <p class="admin-note">Gratis ongkir dalam radius maksimal 15 km dari koordinat cabang Purwokerto, dihitung dengan jarak Haversine.</p>
      @else
        <p class="admin-note">Instant Planet Shoes saat ini khusus cabang Purwokerto. Pesanan cabang Purbalingga menggunakan kurir reguler ({{ $shippingLabel }}) yang dikirim dari alamat cabang Purbalingga.</p>
      @endif
      <div class="admin-form-actions">
        <button class="button primary" type="submit">Simpan Pengiriman {{ $branch->slug === 'purwokerto' ? 'Purwokerto' : 'Purbalingga' }}</button>
      </div>
    </form>
  @endforeach
  <p class="admin-note">Tarif, estimasi, dan resi otomatis mengikuti layanan yang telah terintegrasi. Untuk jam operasional, WhatsApp, dan tautan Maps cabang, buka <a href="{{ route('admin.branches.index') }}">Kelola Cabang</a>.</p>
</section>
</div>
@endsection
