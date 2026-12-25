@extends('admin.layout')
@section('title','Hadiah aksesoris member')
@section('content')
<h1>Hadiah aksesoris member</h1>
<p class="admin-description">Program hadiah memakai stok aksesoris dan mencatat setiap alokasi.</p>
<form method="post" action="{{ route('admin.members.discount.save') }}" class="admin-benefit-switch">
 @csrf
 <input type="hidden" name="type" value="gift">
 <label>Nama program<input name="name" required maxlength="100" value="{{ old('name','Hadiah aksesoris member') }}"></label>
 <label>Varian aksesoris ID<input name="gift_product_variant_id" type="number" min="1" required></label>
 <label>Jumlah per member<input name="gift_quantity" type="number" min="1" value="1" required></label>
 <div class="admin-form-actions"><a class="button" href="{{ route('admin.members.index') }}">Kembali</a><button class="button primary" type="submit">Simpan program hadiah</button></div>
</form>
@endsection