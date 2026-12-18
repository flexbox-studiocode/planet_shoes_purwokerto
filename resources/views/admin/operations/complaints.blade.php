@extends('admin.layout')
@section('title','Pengaduan')
@section('content')
<div class="admin-title-row"><div><h1>Pengaduan</h1><p class="admin-description">Tindak lanjuti kendala pelanggan dan catat perkembangan.</p></div><a class="button" href="{{ route('admin.complaints.editor') }}">Lihat penanganan tiket</a></div>
<section class="admin-list"><table class="admin-table"><thead><tr><th>Tiket</th><th>Pelanggan</th><th>Kategori / pesanan</th><th>Masuk</th><th>Status</th><th>Penanggung jawab</th></tr></thead><tbody><tr><td colspan="6" class="empty">Modul tiket belum memiliki penyimpanan.</td></tr></tbody></table></section>
<p class="admin-note warning">Tidak ada tiket, histori percakapan, atau layanan pengiriman balasan yang tersambung ke database saat ini.</p>
<a class="button" href="{{ route('admin.reviews.index') }}">Kelola ulasan produk</a>
@endsection
