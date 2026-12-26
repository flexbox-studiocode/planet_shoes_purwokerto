@extends('admin.layout')
@section('title','Atur benefit member')
@section('content')
<h1>Atur benefit member</h1><p class="admin-description">Kelola diskon aktif dan program benefit member.</p>
<form method="post" action="{{ route('admin.members.discount.save') }}" class="admin-benefit-switch">
 @csrf
 <label>Program yang diedit<select name="program_id"><option value="">Program baru</option>@foreach($programs as $program)<option value="{{ $program->id }}" @selected(old('program_id') == $program->id)>{{ $program->name }} #{{ $program->id }}</option>@endforeach</select></label>
 <label>Nama program<input name="name" required maxlength="100" value="{{ old('name','Diskon member') }}"></label>
 <label>Jenis<select name="type" required><option value="discount_percent">Persentase</option><option value="discount_fixed">Nominal</option><option value="gift">Hadiah</option></select></label>
 <div class="admin-grid"><label>Nilai<input name="value" inputmode="decimal" required value="{{ old('value') }}"></label><label>Maksimum diskon (Rp)<input name="max_discount" inputmode="decimal" value="{{ old('max_discount') }}"></label><label>Minimum pembelian (Rp)<input name="minimum_purchase" inputmode="decimal" value="{{ old('minimum_purchase') }}"></label></div>
 <div class="admin-form-actions"><a class="button" href="{{ route('admin.members.index') }}">Kembali</a><button class="button primary" type="submit">Simpan benefit</button></div>
</form>
@if($programs->isNotEmpty())<table class="admin-table"><thead><tr><th>ID</th><th>Nama</th><th>Tipe</th><th>Status</th></tr></thead><tbody>@foreach($programs as $program)<tr><td>{{ $program->id }}</td><td>{{ $program->name }}</td><td>{{ $program->type }}</td><td>{{ $program->is_active ? 'Aktif' : 'Nonaktif' }}</td></tr>@endforeach</tbody></table>@endif
@endsection