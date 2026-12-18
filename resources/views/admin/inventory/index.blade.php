@extends('admin.layout')
@section('title','Stok & varian')
@section('content')
<div class="admin-title-row"><div><h1>Stok & varian</h1><p class="admin-description">Catat jumlah stok global per SKU dan ukuran. Penyesuaian tersimpan dalam histori.</p></div>@if(auth()->user()->canManage('manage-inventory'))<a class="button" href="{{ route('admin.inventory.movements') }}">Histori perubahan</a>@endif</div>
<div class="admin-cards">
  <article><h2>Varian aktif</h2><p>{{ $activeCount }}</p></article>
  <article><h2>Total stok tersedia</h2><p>{{ $availableCount }}</p></article>
  <article><h2>Stok rendah</h2><p>{{ $lowCount }}</p><small>Kurang dari 5</small></article>
  <article><h2>Stok kosong</h2><p>{{ $emptyCount }}</p></article>
</div>
<section class="admin-list">
<form method="get" class="admin-filters"><input aria-label="Cari SKU atau produk" name="q" type="search" value="{{ request('q') }}" placeholder="Cari SKU atau produk"><select name="condition" aria-label="Kondisi stok"><option value="">Semua stok</option>@foreach(['low'=>'Menipis','empty'=>'Habis','available'=>'Tersedia'] as $value=>$label)<option value="{{ $value }}" @selected(request('condition')===$value)>{{ $label }}</option>@endforeach</select><button class="button" type="submit">Cari</button></form>
<div class="admin-table-scroll"><table class="admin-table"><thead><tr><th>Produk / SKU</th><th>Ukuran</th><th>Tersedia</th><th>Kondisi</th><th>Aksi</th></tr></thead><tbody>
@forelse($variants as $variant)
  @php($stock = $variant->inventory?->quantity_on_hand ?? 0)
  <tr><td><div class="admin-product-cell">@if($variant->product?->primary_image)<img class="admin-thumb" src="{{ asset('storage/'.$variant->product->primary_image) }}" alt="">@endif<div><strong>{{ $variant->product?->name }}</strong><small>{{ $variant->sku }}</small></div></div></td><td>{{ $variant->size }}</td><td>{{ $stock }}</td><td><span class="admin-badge {{ $stock === 0 ? 'red' : ($stock < 5 ? 'yellow' : 'green') }}">{{ $stock===0 ? 'Habis' : ($stock<5 ? 'Menipis' : 'Tersedia') }}</span></td><td>@if(auth()->user()->canManage('manage-inventory'))<a href="{{ route('admin.inventory.adjust.form',$variant) }}">Sesuaikan</a>@else — @endif</td></tr>
@empty<tr><td colspan="5" class="empty">Belum ada varian produk.</td></tr>@endforelse
</tbody></table></div>
@include('admin.partials.pagination',['records'=>$variants])
</section><p class="admin-note">Stok global saat ini tidak memiliki pembagian cabang, minimum per SKU atau reservasi checkout.</p>
@endsection
