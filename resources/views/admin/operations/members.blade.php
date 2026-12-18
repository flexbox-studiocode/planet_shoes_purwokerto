@extends('admin.layout')
@section('title','Member Planet Shoes')
@section('content')
<div class="admin-title-row"><div><h1>Member Planet Shoes</h1><p class="admin-description">Kelola member, diskon eksklusif, dan hadiah aksesoris.</p></div><a class="button" href="{{ route('admin.members.discount') }}">Konfigurasi benefit</a></div>
<div class="admin-cards"><article><h2>Total member</h2><p>—</p><small>Data belum tersedia</small></article><article><h2>Benefit diskon aktif</h2><p>—</p></article><article><h2>Hadiah tersedia</h2><p>—</p></article></div>
<section class="admin-list"><div class="admin-list-heading admin-title-row"><h2>Benefit khusus member</h2><a href="{{ route('admin.members.accessories') }}">Konfigurasi hadiah</a></div><div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Nama benefit</th><th>Jenis / nilai</th><th>Periode</th><th>Diberikan</th><th>Status</th><th>Aksi</th></tr></thead><tbody><tr><td colspan="6" class="empty">Tidak ada penyimpanan benefit member.</td></tr></tbody></table></div></section>
<section class="admin-list"><h2>Daftar member</h2><div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Member</th><th>ID member</th><th>Bergabung</th><th>Benefit diterima</th></tr></thead><tbody><tr><td colspan="4" class="empty">Sistem member belum tersedia.</td></tr></tbody></table></div></section>
<p class="admin-note warning">Benefit dan hadiah membutuhkan skema member, aturan kelayakan, riwayat alokasi, dan hubungan stok aksesoris yang disetujui terlebih dahulu.</p>
@endsection
