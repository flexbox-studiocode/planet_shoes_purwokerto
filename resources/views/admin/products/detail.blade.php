@extends('admin.layout')
@section('title', 'Detail produk')
@section('content')
@php
  $canManage = auth()->user()->canManage('manage-catalog');
  $active = $record->variants->where('is_active', true);
  $groups = $record->variants->sortBy('size', SORT_NATURAL)->groupBy(fn ($variant) => trim((string) $variant->color));
  $available = (int) $active->sum(fn ($variant) => $variant->inventory?->availableQuantity() ?? 0);
  $reserved = (int) $active->sum(fn ($variant) => $variant->inventory?->quantity_reserved ?? 0);
  $sizes = $active->pluck('size')->unique()->sort(SORT_NATURAL)->values();
  $photos = $record->images->where('is_active', true)->sortByDesc('is_primary')->values();
  $imageDelivery = app(\App\Services\ProductImageDelivery::class);
  $primary = $photos->first() ? $imageDelivery->presentation($photos->first()) : null;
  $status = ['active' => 'Ditampilkan', 'draft' => 'Draft', 'inactive' => 'Diarsipkan'][$record->status->value];
@endphp
<div class="product-detail">
  <header class="admin-title-row">
    <div><a class="seller-back" href="{{ route('admin.products.index') }}">← Produk</a><h1>Detail produk</h1></div>
    @if($canManage)<a class="button primary" href="{{ route('admin.products.edit', $record) }}">Ubah produk</a>@endif
  </header>

  <section class="admin-panel product-detail-overview" aria-label="Ringkasan produk">
    <div class="product-detail-photo">
      @if($primary)
        <a href="{{ $primary['original'] }}" target="_blank" rel="noopener" aria-label="Buka foto utama {{ $record->name }}">
          <img src="{{ $primary['src'] }}" alt="{{ $photos->first()->alt ?: $record->name }}" width="240" height="240">
        </a>
      @else<span>Belum ada foto</span>@endif
    </div>
    <div class="product-detail-info">
      <span class="product-detail-status" data-status="{{ $record->status->value }}">{{ $status }}</span>
      <h2>{{ $record->name }}</h2>
      <p class="admin-note">{{ collect([$record->brand?->name, $record->category?->name, $record->branch?->name])->filter()->implode(' · ') }}</p>
      <dl class="product-detail-summary">
        <div><dt>Harga jual</dt><dd>@if($active->isEmpty())—@else Rp{{ number_format((float) $active->min('price'), 0, ',', '.') }}@if($active->min('price') != $active->max('price'))<span> – Rp{{ number_format((float) $active->max('price'), 0, ',', '.') }}</span>@endif @endif</dd></div>
        <div><dt>Total stok tersedia</dt><dd>{{ number_format($available, 0, ',', '.') }} <small>pcs</small></dd>@if($reserved > 0)<small>{{ $reserved }} pcs sedang dipesan</small>@endif</div>
      </dl>
      @if($sizes->isNotEmpty())<div class="product-detail-sizes" aria-label="Ukuran aktif"><span>Ukuran</span>@foreach($sizes as $size)<span class="product-size-chip">{{ $size }}</span>@endforeach</div>@endif
    </div>
    @if($photos->count() > 1)
      <details class="product-detail-photos"><summary>Lihat semua foto ({{ $photos->count() }})</summary><div>
        @foreach($photos as $photo)
          @php $image = $imageDelivery->presentation($photo); @endphp
          <a href="{{ $image['original'] }}" target="_blank" rel="noopener" aria-label="Buka foto {{ $loop->iteration }} {{ $record->name }}"><img src="{{ $image['thumbnail'] }}" alt="{{ $photo->alt ?: 'Foto '.$loop->iteration }}" width="88" height="88" loading="lazy"></a>
        @endforeach
      </div></details>
    @endif
  </section>

  <section class="admin-panel product-detail-variants" aria-labelledby="product-sizes-title">
    <header class="product-detail-section-head"><div><h2 id="product-sizes-title">Ukuran, warna &amp; stok</h2><p class="admin-note">Semua ukuran di bawah ini milik produk yang sama. Stok dihitung per ukuran dan warna.</p></div>@if($canManage)<a class="button" href="{{ route('admin.products.edit', $record) }}#product-variants">Kelola ukuran &amp; stok</a>@endif</header>
    @forelse($groups as $color => $variants)
      @php
        $activeInGroup = $variants->where('is_active', true);
        $groupStock = (int) $activeInGroup->sum(fn ($variant) => $variant->inventory?->availableQuantity() ?? 0);
      @endphp
      <section class="product-color-group" aria-label="{{ $color !== '' ? 'Warna '.$color : 'Tanpa pilihan warna' }}">
        <header>
          <div>@if($variants->first()->color_hex)<span class="seller-color-dot" style="--swatch:{{ $variants->first()->color_hex }}" aria-hidden="true"></span>@endif<strong>{{ $color !== '' ? $color : 'Tanpa pilihan warna' }}</strong><small>{{ $variants->pluck('size')->unique()->count() }} ukuran</small></div>
          <span>{{ number_format($groupStock, 0, ',', '.') }} pcs tersedia</span>
        </header>
        <table class="admin-table product-size-table">
          <caption class="sr-only">Ukuran dan stok {{ $color ?: 'tanpa warna' }}</caption>
          <thead><tr><th scope="col">Ukuran / SKU</th><th scope="col">Harga jual</th><th scope="col">Stok tersedia</th><th scope="col">Status</th></tr></thead>
          <tbody>
          @foreach($variants as $variant)
            @php $stock = $variant->inventory?->availableQuantity() ?? 0; @endphp
            <tr @unless($variant->is_active) class="product-size-inactive" @endunless>
              <th scope="row"><strong class="product-size-chip">{{ $variant->size }}</strong><small class="product-size-sku">{{ $variant->sku }}</small></th>
              <td data-label="Harga jual">@include('admin.products.price', ['variant' => $variant])</td>
              <td data-label="Stok tersedia"><strong>{{ number_format($stock, 0, ',', '.') }} pcs</strong>@if(($variant->inventory?->quantity_reserved ?? 0) > 0)<small>{{ $variant->inventory->quantity_reserved }} pcs sedang dipesan</small>@endif</td>
              <td data-label="Status"><span class="product-size-status" data-state="{{ !$variant->is_active ? 'inactive' : ($stock > 0 ? 'available' : 'empty') }}">{{ !$variant->is_active ? 'Nonaktif' : ($stock > 0 ? 'Tersedia' : 'Stok habis') }}</span></td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </section>
    @empty
      <div class="product-detail-empty"><strong>Belum ada ukuran</strong><p>Tambahkan ukuran, harga, dan stok untuk produk ini.</p>@if($canManage)<a class="button" href="{{ route('admin.products.edit', $record) }}#product-variants">Tambah ukuran</a>@endif</div>
    @endforelse
    @if($groups->isNotEmpty())<p class="admin-note product-stock-note">Stok tersedia sudah dikurangi stok yang sedang dipesan. Ukuran nonaktif tidak masuk total stok produk.</p>@endif
  </section>

  <section class="admin-panel product-detail-description"><h2>Deskripsi produk</h2><p>{{ filled($record->description) ? $record->description : 'Belum ada deskripsi.' }}</p></section>
</div>
@endsection