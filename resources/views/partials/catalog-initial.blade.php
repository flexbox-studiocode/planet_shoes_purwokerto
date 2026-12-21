@foreach($products as $item)
  @php($photo = $item->storefront_image)
  <article class="product-card {{ $item->is_sold_out ? 'sold-out' : '' }}" data-product="{{ $item->id }}">
    <div class="product-media">
      @if($photo)<img class="is-loaded" src="{{ $photo['src'] }}" @if($photo['srcset']) srcset="{{ $photo['srcset'] }}" sizes="{{ \App\Services\ProductImageDelivery::CARD_SIZES }}" @endif alt="{{ $item->name }}" loading="lazy" decoding="async">@endif
      <a class="product-image-link" href="{{ route('product', $item->slug) }}" aria-label="Lihat detail {{ $item->name }}"></a>
      @if($item->is_sold_out)<span class="stock">STOK<br>HABIS</span>@endif
    </div>
    <div class="product-body">
      <div class="product-meta"><p>{{ $item->brand?->name }}</p></div>
      <h3><a href="{{ route('product', $item->slug) }}">{{ $item->name }}</a></h3>
      <p class="product-card-detail muted">{{ collect([$item->category?->name, $item->variants->pluck('color')->filter()->unique()->implode(' / ')])->filter()->implode(' · ') }}</p>
      <p class="product-card-detail muted">Ukuran {{ $item->variants->pluck('size')->unique()->implode(' · ') }}</p>
      <p class="prices"><strong>Rp{{ number_format((float) $item->starting_price, 0, ',', '.') }}</strong></p>
      @if(!request()->filled('q'))
        <div class="product-actions">
          @if($item->is_sold_out)
            <button type="button" class="button" disabled>Tambah Keranjang</button><button type="button" class="button dark" disabled>Beli Sekarang</button>
          @else
            <a class="button" href="{{ route('product', $item->slug) }}">Tambah Keranjang</a><a class="button dark" href="{{ route('product', ['product' => $item->slug, 'action' => 'buy']) }}">Beli Sekarang</a>
          @endif
        </div>
      @endif
    </div>
  </article>
@endforeach
