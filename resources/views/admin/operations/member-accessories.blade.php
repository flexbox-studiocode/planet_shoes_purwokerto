@extends('admin.layout')
@section('title','Berikan aksesoris member')
@section('content')
<h1>Berikan aksesoris member</h1><p class="admin-description">Pilih hadiah dan member penerima sebelum mengonfirmasi pemberian.</p>
<p class="admin-note warning">Alokasi hadiah membutuhkan program member dan ledger alokasi yang terhubung ke stok aksesoris.</p>
<div class="admin-columns"><div>
<section class="admin-form"><h2>Detail benefit</h2><div class="admin-benefit-switch"><a class="button" href="{{ route('admin.members.discount') }}">Diskon member</a><a class="button primary" href="{{ route('admin.members.accessories') }}">Hadiah aksesoris</a></div><label>Program hadiah<select disabled><option>Belum tersedia</option></select></label><label>Aksesoris yang diberikan<select disabled><option>Belum tersedia</option></select></label><div class="admin-grid"><label>Jumlah per member<input disabled></label><label>Total pemberian<input disabled></label></div></section>
<section class="admin-form"><h2>Member penerima</h2><label>Cari member aktif<select disabled><option>Belum tersedia</option></select></label></section>
<section class="admin-form"><h2>Penyerahan hadiah</h2><div class="admin-grid"><label>Tanggal pemberian<input type="date" disabled></label><label>Metode penyerahan<select disabled><option>Belum tersedia</option></select></label></div><label>Catatan admin<textarea disabled></textarea></label></section>
<div class="admin-form-actions"><a class="button" href="{{ route('admin.members.index') }}">Kembali ke member</a><button class="button" disabled>Berikan hadiah</button></div>
</div><section class="admin-panel"><h2>Ringkasan pemberian</h2><span class="admin-badge yellow">Khusus member</span><p class="empty">Belum ada pemberian yang dapat dikonfirmasi.</p></section></div>
@endsection
