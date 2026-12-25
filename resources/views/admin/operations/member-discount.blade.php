@extends('admin.layout')
@section('title','Atur benefit member')
@section('content')
<h1>Atur benefit member</h1><p class="admin-description">Kelola diskon aktif dan program benefit member.</p>
<form method="post" action="{{ route('admin.members.discount.save') }}" class="admin-form">
 @csrf
 <label>Nama program<input name="name" required maxlength="100" value="{{ old('name','Diskon member') }}"></label>
 <label>Jenis<select name="type" required><option value="discount_percent">Persentase</option><option value="discount_fixed">Nominal</option></select></label>
 <div class="admin-grid"><label>Nilai<input name="value" inputmode="decimal" required></label><label>Maksimum diskon (Rp)<input name="max_discount" inputmode="decimal"></label><label>Minimum pembelian (Rp)<input name="minimum_purchase" inputmode="decimal"></label></div>
 <div class="admin-form-actions"><a class="button" href="{{ route('admin.members.index') }}">Kembali</a><button class="button primary" type="submit">Simpan benefit</button></div>
</form>
@endsection