@extends('admin.layout')
@section('title','Edit event')
@section('content')
<div class="admin-title-row"><div><h1>Edit event</h1><p class="admin-description">Pengaturan jadwal dan publikasi tersedia setelah penyimpanan event diimplementasikan.</p></div><a class="button" href="{{ route('admin.events.index') }}">Kembali</a></div>
<p class="admin-note warning">Editor belum dapat menyimpan atau menerbitkan event karena belum ada model data.</p>
<div class="admin-columns"><section class="admin-form"><h2>Informasi event</h2><label>Judul · Indonesia<input disabled></label><label>Title · English<input disabled></label><label>Deskripsi<textarea disabled></textarea></label><div class="admin-grid"><label>Mulai<input type="datetime-local" disabled></label><label>Selesai<input type="datetime-local" disabled></label></div><label>Lokasi<input disabled></label><h2>Dokumentasi</h2><label>Tambah foto<input type="file" disabled></label></section><section class="admin-form"><h2>Banner</h2><label>Gambar<input type="file" disabled></label><h2>Publikasi</h2><label>Status kegiatan<select disabled><option>Belum tersedia</option></select></label><label>Status publikasi<select disabled><option>Belum tersedia</option></select></label><button class="button" disabled>Simpan draft</button></section></div>
@endsection
