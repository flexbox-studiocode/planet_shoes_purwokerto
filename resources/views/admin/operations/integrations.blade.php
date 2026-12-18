@extends('admin.layout')
@section('title','Integrasi')
@section('content')
<h1>Integrasi</h1><p class="admin-description">Status penyedia pembayaran dan pengiriman yang tersedia.</p>
@include('admin.partials.settings-tabs')
<div class="admin-columns equal">
<section class="admin-form"><h2>Pembayaran</h2><p><strong>Payment gateway</strong> <span class="admin-badge">Belum terhubung</span></p><label>Provider<input readonly value="DOIT.id — kontrak API belum tersedia"></label><label>Konfigurasi kredensial<input readonly value="{{ $doitConfigured ? 'Dikonfigurasi (belum terverifikasi)' : 'Belum lengkap' }}"></label><p class="admin-note">Integrasi DOIT.id saat ini belum mengimplementasikan permintaan transaksi atau verifikasi webhook.</p><label class="check"><input disabled type="checkbox"> Virtual Account</label><label class="check"><input disabled type="checkbox"> QRIS</label><p>Transfer manual: {{ $manualAvailable ? 'Dikonfigurasi' : 'Belum dikonfigurasi' }}</p></section>
<section class="admin-form"><h2>Pengiriman</h2><p><strong>Agregator / kurir</strong> <span class="admin-badge">Belum terhubung</span></p><label>Provider<input readonly value="{{ $shippingProvider === 'mock' ? 'Mock (pengujian)' : 'Belum tersedia' }}"></label><label>Alamat pengirim<textarea readonly>{{ implode(', ',array_filter($origin)) ?: 'Belum dikonfigurasi' }}</textarea></label><label>Layanan<input readonly value="Belum tersedia"></label><p class="admin-note">Tarif, estimasi, dan resi otomatis mengikuti layanan yang telah terintegrasi. Resi manual tersedia pada pesanan yang memenuhi syarat.</p></section>
</div>
@endsection
