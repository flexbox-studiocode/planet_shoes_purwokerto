@extends('admin.layout')
@section('title','Detail pengaduan')
@section('content')
<div class="admin-title-row"><div><h1>Detail pengaduan</h1><p class="admin-description">Penanganan dan riwayat percakapan pelanggan.</p></div><a class="button" href="{{ route('admin.complaints.index') }}">Kembali</a></div>
<p class="admin-note warning">Tidak ada tiket yang tersimpan. Balasan dan perubahan status belum diaktifkan.</p>
<div class="admin-columns"><section class="admin-form"><h2>Percakapan</h2><p class="empty">Tidak ada percakapan yang tersedia.</p><label>Balasan untuk pelanggan<textarea disabled></textarea></label><label>Catatan internal<textarea disabled></textarea></label><div class="admin-form-actions"><button disabled class="button">Simpan draft</button><button disabled class="button">Kirim balasan</button></div></section><section class="admin-form"><h2>Pengelolaan tiket</h2><label>Status<select disabled><option>Belum tersedia</option></select></label><label>Penanggung jawab<select disabled><option>Belum tersedia</option></select></label><label>Kategori<input disabled></label><label>Pesanan terkait<input disabled></label></section></div>
@endsection
