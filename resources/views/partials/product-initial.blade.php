@php($photo = $product->storefront_image)
<div class="product-detail-layout">
  <div class="detail-media-col">
    <div class="detail-gallery {{ $product->is_sold_out ? 'is-sold-out' : '' }}">
      @if($product->is_sold_out)<span class="detail-sold-badge">STOK<br>HABIS</span>@endif
      @if($photo)<img class="detail-main-image is-loaded" src="{{ $photo['src'] }}" @if($photo['srcset']) srcset="{{ $photo['srcset'] }}" sizes="{{ \App\Services\ProductImageDelivery::DETAIL_SIZES }}" @endif alt="{{ $product->name }}" fetchpriority="high" decoding="async">@else @include('partials.product-placeholder')@endif
    </div>
    <div class="detail-thumbnails">
      @if($photo)
        <a class="initial-thumbnail" href="{{ $photo['original'] }}" aria-label="Lihat foto {{ $product->name }}"><img class="is-loaded" src="{{ $photo['thumbnail'] }}" alt="" loading="lazy"></a>
        <a class="initial-thumbnail" href="{{ $photo['original'] }}" aria-label="Perbesar foto {{ $product->name }}"><img class="is-loaded" src="{{ $photo['thumbnail'] }}" alt="" loading="lazy"></a>
      @else
        <span class="initial-thumbnail">@include('partials.product-placeholder', ['compact' => true])</span>
      @endif
    </div>
    <p class="muted gallery-caption">{{ $product->variants->first()?->color ?: $product->name }}</p>
  </div>
  <section class="detail-info">
    <p class="eyebrow">{{ $product->brand?->name }} / {{ $product->category?->name }}</p>
    <h1>{{ $product->name }}</h1>
    <p class="detail-price"><strong>Rp{{ number_format((float) $product->starting_price, 0, ',', '.') }}</strong></p>
    <p>{{ $product->is_sold_out ? 'Stok habis' : 'Tersedia' }}</p>
    <p>{{ $product->description }}</p>
    <p class="muted">Ukuran {{ $product->variants->pluck('size')->unique()->implode(' · ') }}</p>
    <noscript><p>Aktifkan JavaScript untuk memilih varian dan menambahkan produk ke keranjang.</p></noscript>
  </section>
</div>
