@extends('admin.layout')
@section('title', 'Produk')
@section('content')
<div class="admin-title-row"><h1>Produk</h1><a class="button" href="{{ route('admin.products.create') }}">Tambah produk</a></div>
<form method="get" class="admin-filters">
  <input name="q" type="search" value="{{ request('q') }}" placeholder="Cari nama atau slug">
  <select name="status">
    <option value="">Semua status</option>
    @foreach(['draft' => 'Draft', 'active' => 'Aktif', 'inactive' => 'Nonaktif'] as $value => $label)
      <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
    @endforeach
  </select>
  <button class="button" type="submit">Filter</button>
</form>
@if($products->isEmpty())
  <p class="empty">Belum ada produk.</p>
@else
<table class="admin-table">
  <thead><tr><th>Nama</th><th>Kategori</th><th>Brand</th><th>Status</th><th>Varian</th><th>Aksi</th></tr></thead>
  <tbody>
  @foreach($products as $product)
    <tr>
      <td><a href="{{ route('admin.products.edit', $product) }}">{{ $product->name }}</a><br><small>{{ $product->slug }}</small></td>
      <td>{{ $product->category?->name }}</td>
      <td>{{ $product->brand?->name }}</td>
      <td>{{ $product->status->value }}</td>
      <td>{{ $product->variants()->count() }}</td>
      <td class="admin-actions"><a href="{{ route('admin.products.edit', $product) }}">Ubah</a>
        <form method="post" action="{{ route('admin.products.destroy', $product) }}" onsubmit="return confirm('Nonaktifkan produk ini?')">@csrf @method('delete')<button class="text-button" type="submit">Arsipkan</button></form>
      </td>
    </tr>
  @endforeach
  </tbody>
</table>
{{ $products->links() }}
@endif
@endsection