@inject('catalogSeo', 'App\Services\SeoManager')
@php
  $catalogBranchSlug = $catalogSeo->canonicalBranchSlug($activeBranch ?? null);
@endphp
@foreach($products as $item)
  @php
    $productPath = $catalogSeo->productPath($item->slug, $catalogBranchSlug);
    $buyPath = $productPath.(str_contains($productPath, '?') ? '&' : '?').'action=buy';
    $photo = $item->storefront_image;
    $price = (float) $item->starting_price;
    $oldPrice = (float) $item->starting_compare_at_price;
    $swatches = isset($item->card_swatches)
      ? collect($item->card_swatches)
      : $item->variants->pluck('color')->filter()->unique()->map(fn ($c) => \App\Support\ProductColor::background($c))->filter(fn ($bg) => $bg !== 'transparent')->unique()->take(6);
    $colorText = isset($item->color_summary)
      ? (string) $item->color_summary
      : $item->variants->pluck('color')->filter()->unique()->implode(' / ');
    $sizeText = is_array($item->sizes ?? null)
      ? implode(' · ', $item->sizes)
      : $item->variants->pluck('size')->unique()->implode(' · ');
  @endphp
  <article class="product-card {{ $item->is_sold_out ? 'sold-out' : '' }}" data-product="{{ $item->id }}">
    <div class="product-media">
      @if($photo)<img class="is-loaded" src="{{ $photo['src'] }}" @if($photo['srcset']) srcset="{{ $photo['srcset'] }}" sizes="{{ \App\Services\ProductImageDelivery::CARD_SIZES }}" @endif alt="{{ $photo['alt'] ?? $item->name }}" width="{{ $photo['width'] ?? 640 }}" height="{{ $photo['height'] ?? 640 }}" loading="lazy" decoding="async">@else @include('partials.product-placeholder')@endif
      <a class="product-image-link" href="{{ url($productPath) }}" aria-label="Lihat detail {{ $item->name }}"></a>
      @if($item->is_sold_out)<span class="stock">STOK<br>HABIS</span>@elseif($oldPrice > $price && $price > 0)<span class="discount">−{{ floor(($oldPrice - $price) / $oldPrice * 100) }}%</span>@endif
    </div>
    <div class="product-body">
      <div class="product-meta"><p>{{ $item->brand?->name }}@if(request()->routeIs('home') && $item->category) · {{ $item->category->name }}@endif</p>@if($swatches->isNotEmpty())<div class="swatches" aria-hidden="true">@foreach($swatches as $color)<span style="--swatch:{{ $color }}"></span>@endforeach</div>@endif</div>
      <h3><a href="{{ url($productPath) }}">{{ $item->name }}</a></h3>
      <p class="product-card-detail muted">{{ collect([$item->category?->name, $colorText])->filter()->implode(' · ') }}</p>
      <p class="product-card-detail muted">Ukuran {{ $sizeText }}</p>
      <div class="product-price-row">
        <p class="prices">@if($oldPrice > $price)<del>Rp{{ number_format($oldPrice, 0, ',', '.') }}</del>@endif<strong>Rp{{ number_format($price, 0, ',', '.') }}</strong></p>
        <div class="product-metrics"><span class="product-sales">Terjual {{ number_format((int) $item->sold_units, 0, ',', '.') }}</span>@if($item->rating_average !== null)<span class="product-rating" aria-label="Rating {{ number_format((float) $item->rating_average, 1, '.', '') }} / 5"><img class="is-loaded" src="/assets/aff6a3b94c2387d9.png" width="9" height="9" alt="" loading="lazy">{{ number_format((float) $item->rating_average, 1, '.', '') }}</span>@endif</div>
      </div>
      @if(!request()->filled('q'))
        <div class="product-actions">
          @if($item->is_sold_out)
            <button type="button" class="button" disabled>Tambah Keranjang</button><button type="button" class="button dark" disabled>Beli Sekarang</button>
          @else
            <a class="button" href="{{ url($productPath) }}">Tambah Keranjang</a><a class="button dark" href="{{ url($buyPath) }}">Beli Sekarang</a>
          @endif
        </div>
      @endif
    </div>
  </article>
@endforeach
