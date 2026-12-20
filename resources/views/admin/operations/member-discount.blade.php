@extends('admin.layout')
@section('title','Atur diskon member')
@section('content')
<h1>Atur diskon member</h1><p class="admin-description">Atur nilai diskon, periode, dan batas penggunaan khusus member Planet Shoes.</p>
<p class="admin-note warning">Penyimpanan dan verifikasi kelayakan member belum tersedia.</p>
<div class="admin-columns">
<div><section class="admin-form"><h2>Detail benefit</h2><div class="admin-benefit-switch"><a class="button primary" href="{{ route('admin.members.discount') }}">Diskon member</a><a class="button" href="{{ route('admin.members.accessories') }}">Hadiah aksesoris</a></div><label>Nama benefit<input disabled></label><div class="admin-grid"><label>Jenis diskon<select disabled><option>Persentase</option><option>Nominal</option></select></label><label>Nilai diskon<input disabled></label><label>Maksimum diskon (Rp)<input disabled></label><label>Minimum pembelian (Rp)<input disabled></label></div></section>
<section class="admin-form"><h2>Penerima &amp; batas penggunaan</h2><label>Penerima benefit<select disabled><option>Member aktif</option></select></label><div class="admin-grid"><label>Kuota penggunaan total<input disabled></label><label>Batas per member<input disabled></label></div></section>
<section class="admin-form"><h2>Periode &amp; status</h2><div class="admin-grid"><label>Mulai<input type="date" disabled></label><label>Berakhir<input type="date" disabled></label></div><label>Status benefit<select disabled><option>Belum tersedia</option></select></label></section>
<div class="admin-form-actions"><a class="button" href="{{ route('admin.members.index') }}">Kembali ke member</a><button class="button" disabled>Simpan perubahan</button></div></div>
<section class="admin-panel"><h2>Pratinjau benefit</h2><span class="admin-badge yellow">Khusus member</span><p class="empty">Belum ada benefit yang dapat dipratinjau.</p></section>
</div>
@endsection
