@extends('admin.layout')
@section('title','Konten website')
@section('content')
<h1>Konten website</h1><p class="admin-description">Kelola banner Home, produk unggulan, dan profil toko.</p>
<section class="admin-panel"><div class="admin-title-row"><h2>Hero Home &amp; banner</h2><a class="button primary" href="{{ route('admin.banners.create') }}">Tambah banner</a></div>
@forelse($banners as $banner)<div class="admin-content-row"><img class="admin-thumb" src="{{ asset('storage/'.$banner->image_path) }}" alt=""><div><strong>{{ $banner->title }}</strong><small>{{ $banner->is_active ? 'Aktif' : 'Nonaktif' }}</small></div><a href="{{ route('admin.banners.edit',$banner) }}">Edit</a></div>@empty<p class="empty">Belum ada banner yang diatur.</p>@endforelse
<p><a href="{{ route('admin.banners.index') }}">Semua banner</a></p>
</section>
<section class="admin-panel"><h2>Produk unggulan</h2>@forelse($featured as $product)<div class="admin-content-row"><strong>{{ $product->name }}</strong><span class="admin-actions"><a href="{{ route('admin.products.edit',$product) }}">Edit produk</a><form method="post" action="{{ route('admin.content.featured.destroy',$product) }}" class="inline-delete" onsubmit="return confirm('Keluarkan produk ini dari unggulan?')">@csrf @method('delete')<button type="submit">Keluarkan</button></form></span></div>@empty<p class="empty">Belum ada produk unggulan.</p>@endforelse<a class="button" href="{{ route('admin.products.index') }}">Kelola produk</a></section>
<section class="admin-panel"><h2>Profil toko</h2>@forelse($branches as $branch)<div class="admin-content-row"><div><strong>{{ $branch->name }}</strong><small>{{ $branch->opening_hours }} · {{ $branch->address }}</small></div><a href="{{ route('admin.branches.edit',$branch) }}">Edit cabang</a></div>@empty<p class="empty">Belum ada profil cabang.</p>@endforelse
@if(auth()->user()->canManage('manage-branches'))<p><a href="{{ route('admin.branches.index') }}">Semua cabang</a></p>@endif
</section>
<div class="admin-form-actions"><a class="button" href="{{ route('home') }}">Pratinjau Home</a></div>
<p class="admin-note">Banner dan status produk unggulan tersedia melalui tabel yang sudah ada. Konten bilingual, Instagram dan profil editorial memerlukan penyimpanan tambahan.</p>
@endsection
