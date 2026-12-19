@extends('admin.layout')
@section('title', $title)
@section('content')
@php
  $canEdit = str_contains($routeName,'categories') || str_contains($routeName,'brands') ? auth()->user()->canManage('manage-catalog') : true;
  $isCategory = $routeName === 'admin.categories';
  $description = match($routeName) {
    'admin.categories'=>'Struktur utama untuk memudahkan pelanggan menemukan produk.',
    'admin.brands'=>'Publikasikan hanya brand yang katalog dan logonya tersedia.',
    'admin.promotions'=>'Atur periode dan syarat penggunaan diskon.',
    default=>'Kelola profil cabang toko.'
  };
@endphp
<div class="admin-title-row"><div><h1>{{ $routeName==='admin.promotions' ? 'Promo & voucher' : $title }}</h1><p class="admin-description">{{ $description }}</p></div>@if($canEdit && !$isCategory)<a class="button primary" href="{{ route($routeName.'.create') }}">Tambah {{ strtolower($title) }}</a>@endif</div>
<section class="admin-list">
<form method="get" class="admin-filters">
  <input aria-label="Cari {{ strtolower($title) }}" name="q" type="search" value="{{ request('q') }}" placeholder="Cari {{ strtolower($title) }}...">
  <select aria-label="Status" name="active"><option value="">Semua status</option><option value="1" @selected(request('active')==='1')>Aktif</option><option value="0" @selected(request('active')==='0')>Nonaktif</option></select>
  <button class="button">Filter</button>
</form>
<div class="admin-table-scroll"><table class="admin-table"><thead><tr>@foreach($columns as $label)<th>{{ $label }}</th>@endforeach @if($canEdit)<th>Aksi</th>@endif</tr></thead><tbody>
@forelse($records as $record)
<tr>
  @foreach($columns as $key=>$label)
    <td>
    @if(is_bool($record->{$key}))<span class="admin-badge {{ $record->{$key} ? 'green' : '' }}">{{ $record->{$key} ? 'Aktif' : 'Nonaktif' }}</span>
    @elseif($routeName==='admin.promotions' && $key==='value'){{ $record->type==='percent' ? $record->value.'%' : 'Rp'.number_format((float)$record->value,0,',','.') }}
    @elseif($routeName==='admin.promotions' && $key==='used_count'){{ $record->used_count }} / {{ $record->usage_limit ?? '∞' }}
    @elseif($record->{$key} instanceof \DateTimeInterface){{ $record->{$key}->format('d M Y') }}
    @else{{ $record->{$key} ?? '—' }}@endif
    </td>
  @endforeach
  @if($canEdit)<td class="admin-actions">
    <a href="{{ route($routeName.'.edit',$record) }}">Edit</a>
    <form method="post" action="{{ route($routeName.'.destroy',$record) }}" class="inline-delete" onsubmit="return confirm('Arsipkan {{ strtolower($title) }} ini?')">@csrf @method('delete')<button type="submit">Arsip</button></form>
  </td>@endif
</tr>
@empty<tr><td colspan="{{ count($columns)+1 }}" class="empty">Belum ada data {{ strtolower($title) }}.</td></tr>@endforelse
</tbody></table></div>
@include('admin.partials.pagination')
</section>
@if($isCategory && $canEdit)
<form method="post" action="{{ route('admin.categories.store') }}" class="admin-form">@csrf
  <h2>Tambah kategori</h2>
  <div class="admin-grid"><label>Nama kategori<input name="name" required value="{{ old('name') }}"></label><label>Slug<input name="slug" value="{{ old('slug') }}" placeholder="nama-kategori"></label><label>Deskripsi<input name="description" value="{{ old('description') }}"></label><label>Status<select name="is_active"><option value="0">Nonaktif</option><option value="1">Aktif</option></select></label></div>
  <div class="admin-form-actions"><button class="button primary">Simpan kategori</button></div>
</form>
@endif
@endsection
