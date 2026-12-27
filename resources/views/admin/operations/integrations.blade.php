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
<section class="admin-form">
  <h2>Pengiriman</h2>
  <p class="admin-integration-status"><strong>Agregator / kurir</strong> <span class="admin-badge {{ $courierConnected ? 'yellow' : '' }}">{{ $courierConnected ? 'Dikonfigurasi' : 'Belum terhubung' }}</span></p>
  <label>Provider<input readonly value="{{ $shippingLabel }}"></label>
  <label>Alamat pengirim<textarea readonly>{{ implode(', ',array_filter($origin)) ?: 'Belum dikonfigurasi' }}</textarea></label>
  <label>Layanan<input readonly value="{{ $courierConnected ? 'Mengikuti konfigurasi provider' : 'Belum tersedia' }}"></label>
  <p class="admin-integration-status"><strong>Instant Planet Shoes</strong> <span class="admin-badge {{ $instantBranch ? 'yellow' : '' }}">{{ $instantBranch ? 'Aktif · '.$instantBranch->instant_delivery_radius_km.' km' : ($instantEnabled ? 'Nonaktif (data cabang belum lengkap)' : 'Nonaktif') }}</span></p>
  @if($instantBranch)
    <label>Cabang asal<input readonly value="{{ $instantBranch->name }} ({{ $instantBranch->latitude }}, {{ $instantBranch->longitude }})"></label>
    <p class="admin-note">Gratis ongkir dalam radius {{ $instantBranch->instant_delivery_radius_km }} km dari cabang, dihitung dengan jarak Haversine.</p>
  @else
    <p class="admin-note">Aktifkan koordinat cabang Purwokerto dan tanda <em>instant_delivery_enabled</em> pada menu Cabang untuk menyalakan Instant Planet Shoes.</p>
  @endif
  <p class="admin-note">Tarif, estimasi, dan resi otomatis mengikuti layanan yang telah terintegrasi. Resi manual tersedia pada pesanan yang memenuhi syarat.</p>
</section>
</div>
@endsection
