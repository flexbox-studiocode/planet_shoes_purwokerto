@extends('admin.layout')
@section('title','Integrasi')
@section('content')
<h1>Integrasi</h1><p class="admin-description">Status penyedia pembayaran dan pengiriman yang tersedia.</p>
@include('admin.partials.settings-tabs')
@php
  $shippingLabel = match ($shippingProvider) {
    'biteship' => 'Biteship',
    'instant' => 'Instant Delivery (lokal)',
    'mock' => 'Mock (pengujian)',
    default => 'Belum dipilih',
  };
  $shippingConnected = in_array($shippingProvider, ['biteship', 'instant'], true);
@endphp
<div class="admin-columns equal">
<section class="admin-form">
  <h2>Pembayaran</h2>
  <p class="admin-integration-status"><strong>Payment gateway</strong> <span class="admin-badge {{ $doitConfigured ? 'yellow' : '' }}">{{ $doitConfigured ? 'Dikonfigurasi' : 'Belum terhubung' }}</span></p>
  <label>Provider<input readonly value="DOIT.id"></label>
  <label>Konfigurasi kredensial<input readonly value="{{ $doitConfigured ? 'Dikonfigurasi (perlu verifikasi staging/produksi)' : 'Belum lengkap' }}"></label>
  <p class="admin-note">Kredensial DOIT.id dan verifikasi webhook produksi mengikuti konfigurasi environment server.</p>
  <label class="check"><input disabled type="checkbox" @checked($doitConfigured)> Virtual Account</label>
  <label class="check"><input disabled type="checkbox" @checked($doitConfigured)> QRIS</label>
  <p>Transfer manual: {{ $manualAvailable ? 'Dikonfigurasi' : 'Belum dikonfigurasi' }}</p>
</section>
<section class="admin-form">
  <h2>Pengiriman</h2>
  <p class="admin-integration-status"><strong>Agregator / kurir</strong> <span class="admin-badge {{ $shippingConnected ? 'yellow' : '' }}">{{ $shippingConnected ? 'Dikonfigurasi' : 'Belum terhubung' }}</span></p>
  <label>Provider<input readonly value="{{ $shippingLabel }}"></label>
  <label>Alamat pengirim<textarea readonly>{{ implode(', ',array_filter($origin)) ?: 'Belum dikonfigurasi' }}</textarea></label>
  <label>Layanan<input readonly value="{{ $shippingConnected ? 'Mengikuti konfigurasi provider' : 'Belum tersedia' }}"></label>
  <p class="admin-note">Tarif, estimasi, dan resi otomatis mengikuti layanan yang telah terintegrasi. Resi manual tersedia pada pesanan yang memenuhi syarat.</p>
</section>
</div>
@endsection
