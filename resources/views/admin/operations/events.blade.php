@extends('admin.layout')
@section('title','Event')
@section('content')
<div class="admin-title-row"><div><h1>Event</h1><p class="admin-description">Kelola jadwal, banner, lokasi, dan status publikasi.</p></div><a class="button" href="{{ route('admin.events.editor') }}">Lihat editor</a></div>
<section class="admin-list"><table class="admin-table"><thead><tr><th>Event</th><th>Jadwal</th><th>Lokasi</th><th>Status kegiatan</th><th>Publikasi</th></tr></thead><tbody><tr><td colspan="5" class="empty">Penyimpanan event belum tersedia.</td></tr></tbody></table></section>
<p class="admin-note warning">Halaman kegiatan saat ini berasal dari konten tetap di storefront. Membuat dan menerbitkan event membutuhkan tabel dan aturan publikasi yang disetujui.</p><a class="button" href="{{ route('events') }}">Lihat halaman kegiatan</a>
@endsection
