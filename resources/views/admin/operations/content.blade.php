@extends('admin.layout')
@section('title','Konten website')
@section('content')
<h1>Konten website</h1><p class="admin-description">Kelola banner Home, produk unggulan, dan profil toko.</p>
<section class="admin-panel" data-bulk-scope data-bulk-endpoint="{{ route('admin.banners.bulk-archive') }}" data-bulk-resource="banner">
  <div class="admin-title-row"><h2>Hero Home &amp; banner</h2><a class="button primary" href="{{ route('admin.banners.create') }}">Tambah banner</a></div>
  @if($banners->isNotEmpty())
    @include('admin.partials.bulk-bar', ['endpoint' => route('admin.banners.bulk-archive'), 'resource' => 'banner'])
    <label class="check admin-content-check"><input type="checkbox" data-bulk-all aria-label="Pilih semua banner"> Pilih semua banner</label>
    @foreach($banners as $banner)
    <div class="admin-content-row">
      <input type="checkbox" data-bulk-item value="{{ $banner->id }}" aria-label="Pilih {{ $banner->title }}">
      <img class="admin-thumb" src="{{ asset('storage/'.$banner->image_path) }}" alt="" width="46" height="46" loading="lazy" decoding="async"><div><strong>{{ $banner->title }}</strong><small>{{ $banner->is_active ? 'Aktif' : 'Nonaktif' }}</small></div>
      <span class="admin-actions"><a href="{{ route('admin.banners.edit',$banner) }}">Edit</a>
        <form method="post" action="{{ route('admin.banners.destroy',$banner) }}" class="inline-delete" data-confirm="Arsipkan banner ini?" data-confirm-message="Banner tidak akan tampil lagi di halaman Home. File gambarnya tetap tersimpan." data-confirm-label="Ya, Arsipkan">@csrf @method('delete')<button type="submit">Hapus</button></form>
      </span>
    </div>
    @endforeach
  @else
    <p class="empty">Belum ada banner yang diatur.</p>
  @endif
  <p><a href="{{ route('admin.banners.index') }}">Semua banner</a></p>
</section>
<section class="admin-panel" data-bulk-scope data-bulk-endpoint="{{ route('admin.content.featured.bulk-destroy') }}" data-bulk-resource="produk unggulan">
  <h2>Produk unggulan</h2>
  @if($featured->isNotEmpty())
    @include('admin.partials.bulk-bar', ['endpoint' => route('admin.content.featured.bulk-destroy'), 'resource' => 'produk unggulan', 'bulkActionLabel' => 'Keluarkan item terpilih'])
    <label class="check admin-content-check"><input type="checkbox" data-bulk-all aria-label="Pilih semua produk unggulan"> Pilih semua produk unggulan</label>
    @foreach($featured as $product)
    <div class="admin-content-row">
      <input type="checkbox" data-bulk-item value="{{ $product->id }}" aria-label="Pilih {{ $product->name }}">
      <strong>{{ $product->name }}</strong>
      <span class="admin-actions"><a href="{{ route('admin.products.edit',$product) }}">Edit produk</a>
        <form method="post" action="{{ route('admin.content.featured.destroy',$product) }}" class="inline-delete" data-confirm="Keluarkan produk ini dari unggulan?" data-confirm-message="Produk tetap aktif di katalog, hanya tidak lagi ditampilkan sebagai produk unggulan." data-confirm-label="Ya, Keluarkan">@csrf @method('delete')<button type="submit">Keluarkan</button></form>
      </span>
    </div>
    @endforeach
  @else
    <p class="empty">Belum ada produk unggulan.</p>
  @endif
  <a class="button" href="{{ route('admin.products.index') }}">Kelola produk</a>
</section>
<section class="admin-panel"><h2>Profil toko</h2>@forelse($branches as $branch)<div class="admin-content-row"><div><strong>{{ $branch->name }}</strong><small>{{ $branch->opening_hours }} · {{ $branch->address }}</small></div><a href="{{ route('admin.branches.edit',$branch) }}">Edit cabang</a></div>@empty<p class="empty">Belum ada profil cabang.</p>@endforelse
@if(auth()->user()->canManage('manage-branches'))<p><a href="{{ route('admin.branches.index') }}">Semua cabang</a></p>@endif
</section>
<div class="admin-form-actions"><a class="button" href="{{ route('home') }}">Pratinjau Home</a></div>
<p class="admin-note">Banner dan status produk unggulan tersedia melalui tabel yang sudah ada. Konten bilingual, Instagram dan profil editorial memerlukan penyimpanan tambahan.</p>
@endsection
