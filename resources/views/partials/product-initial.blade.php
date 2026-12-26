@php
  $photo = $product->storefront_image;
  $price = (float) $product->starting_price;
  $oldPrice = (float) $product->starting_compare_at_price;
  $activeVariants = $product->variants->where('is_active', '!=', false)->values();
  $colors = $activeVariants
      ->map(fn ($v) => ['name' => trim((string) $v->color), 'hex' => $v->color_hex])
      ->filter(fn ($c) => $c['name'] !== '')
      ->unique('name')
      ->values();
  $firstColor = $colors->first()['name'] ?? '';
  $sizes = $activeVariants->pluck('size')->filter(fn ($s) => filled($s))->unique()->values();
  $isOneSize = $sizes->count() === 1 && $sizes->first() === 'One size';
  $firstAvailableSize = null;
  if (! $product->is_sold_out) {
      foreach ($sizes as $size) {
          $matching = $activeVariants->first(function ($v) use ($size, $firstColor) {
              if ((string) $v->size !== (string) $size) {
                  return false;
              }
              if ($firstColor !== '' && trim((string) $v->color) !== $firstColor) {
                  return false;
              }
              return (int) ($v->inventory?->quantity_on_hand ?? 0) > 0;
          });
          if ($matching) {
              $firstAvailableSize = $size;
              break;
          }
      }
  }
  $selectedStock = 0;
  if ($firstAvailableSize !== null) {
      $selectedVariant = $activeVariants->first(function ($v) use ($firstAvailableSize, $firstColor) {
          return (string) $v->size === (string) $firstAvailableSize
              && ($firstColor === '' || trim((string) $v->color) === $firstColor)
              && (int) ($v->inventory?->quantity_on_hand ?? 0) > 0;
      });
      $selectedStock = (int) ($selectedVariant?->inventory?->quantity_on_hand ?? 0);
  }
@endphp
<div class="product-detail-layout">
  <div class="detail-media-col">
    <div class="detail-gallery {{ $product->is_sold_out ? 'is-sold-out' : '' }}">
      @if($product->is_sold_out)<span class="detail-sold-badge">STOK<br>HABIS</span>@endif
      @if($photo)<img class="detail-main-image is-loaded" src="{{ $photo['src'] }}" @if($photo['srcset']) srcset="{{ $photo['srcset'] }}" sizes="{{ \App\Services\ProductImageDelivery::DETAIL_SIZES }}" @endif alt="{{ $product->name }}" width="600" height="600" fetchpriority="high" decoding="async">@else @include('partials.product-placeholder')@endif
    </div>
    <div class="detail-thumbnails">
      @if($photo)
        <a class="initial-thumbnail" href="{{ $photo['original'] }}" aria-label="Lihat foto {{ $product->name }}"><img class="is-loaded" src="{{ $photo['thumbnail'] }}" alt="" width="76" height="76" loading="lazy"></a>
        <a class="initial-thumbnail" href="{{ $photo['original'] }}" aria-label="Perbesar foto {{ $product->name }}"><img class="is-loaded" src="{{ $photo['thumbnail'] }}" alt="" width="76" height="76" loading="lazy"></a>
      @else
        <span class="initial-thumbnail">@include('partials.product-placeholder', ['compact' => true])</span>
      @endif
    </div>
    <p class="muted gallery-caption">{{ $firstColor ?: $product->name }}</p>
  </div>
  <section class="detail-info">
    <p class="eyebrow">{{ collect([$product->brand?->name, $product->category?->name])->filter()->implode(' / ') }}</p>
    <h1>{{ $product->name }}</h1>
    <p class="detail-price"><strong>Rp{{ number_format($price, 0, ',', '.') }}</strong>@if($oldPrice > $price)<del>Rp{{ number_format($oldPrice, 0, ',', '.') }}</del>@endif</p>
    <p class="saving-note"@if(!($oldPrice > $price)) hidden @endif>@if($oldPrice > $price)Hemat Rp{{ number_format($oldPrice - $price, 0, ',', '.') }} dari harga retail.@endif</p>
    <div id="detail-form">
      <div class="detail-variants">
        @if($colors->isNotEmpty())
          <div class="detail-color-block">
            <p class="detail-color-label">{{ $firstColor }}</p>
            @if($colors->count() > 1)
              <div class="detail-colors" role="group" aria-label="Pilih warna">
                @foreach($colors as $color)
                  <button type="button" class="detail-color-swatch" aria-label="Warna {{ $color['name'] }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" style="--swatch:{{ $color['hex'] ?: '#171717' }}" disabled></button>
                @endforeach
              </div>
            @endif
          </div>
        @endif
        <fieldset class="size-options">
          <div class="size-head">
            <legend>{{ $isOneSize ? 'Pilih ukuran' : 'Pilih ukuran (EU)' }}</legend>
            <button type="button" class="text-button size-help" data-size-guide>Panduan ukuran</button>
          </div>
          <div class="size-buttons">
            @foreach($sizes as $size)
              @php
                $isAvail = ! $product->is_sold_out && $activeVariants->contains(function ($v) use ($size, $firstColor) {
                    return (string) $v->size === (string) $size
                        && ($firstColor === '' || trim((string) $v->color) === $firstColor)
                        && (int) ($v->inventory?->quantity_on_hand ?? 0) > 0;
                });
              @endphp
              <label@class(['is-unavailable' => ! $isAvail])><input type="radio" name="size" value="{{ $size }}" @checked($isAvail && $size === $firstAvailableSize) @disabled(! $isAvail)><span>{{ $size }}</span></label>
            @endforeach
          </div>
        </fieldset>
        <p class="muted detail-caption" role="status" aria-live="polite">
          @if($product->is_sold_out)
            Stok habis untuk produk ini.
          @elseif($firstAvailableSize !== null)
            Ukuran dipilih: {{ $firstAvailableSize === 'One size' ? 'One size' : 'EU '.$firstAvailableSize }} · Stok tersedia: {{ $selectedStock }} pasang.
          @else
            Pilih ukuran untuk melihat ketersediaan stok.
          @endif
        </p>
      </div>
      <div class="detail-buy">
        <div class="detail-quantity">
          <button type="button" disabled aria-label="Kurangi jumlah">−</button>
          <label class="sr-only" for="detail-quantity-ssr">Jumlah</label>
          <input id="detail-quantity-ssr" type="number" min="1" value="1" disabled>
          <button type="button" disabled aria-label="Tambah jumlah">+</button>
        </div>
        <button type="button" class="button" data-action="add-to-cart" disabled>{{ $product->is_sold_out ? 'Stok Habis' : 'Tambah ke keranjang' }}</button>
      </div>
      <button type="button" class="button detail-buy-now" data-action="buy-now" disabled>Beli sekarang</button>
    </div>
    <div class="detail-service">
      <p class="detail-service-row"><img class="section-six-service-icon is-loaded" src="/assets/5e57336b3870681c.svg" alt="" width="22" height="22"><span>Pengiriman dihitung saat checkout.</span></p>
      <p class="detail-service-row"><img class="section-six-service-icon is-loaded" src="/assets/676de284f18e522e.svg" alt="" width="22" height="22"><span>Perlu bantuan memilih ukuran?<br><a class="text-link" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Hubungi layanan pelanggan ↗</a></span></p>
    </div>
    <noscript><p>Aktifkan JavaScript untuk memilih varian dan menambahkan produk ke keranjang.</p></noscript>
  </section>
</div>
<section class="detail-description">
  <div class="detail-tabs" role="tablist" aria-label="Informasi produk">
    <button type="button" role="tab" id="tab-description" aria-controls="panel-description" aria-selected="true" tabindex="0">Deskripsi</button>
    <button type="button" role="tab" id="tab-details" aria-controls="panel-details" aria-selected="false" tabindex="-1">Detail produk</button>
    <button type="button" role="tab" id="tab-shipping" aria-controls="panel-shipping" aria-selected="false" tabindex="-1">Pengiriman &amp; retur</button>
  </div>
  <div id="panel-description" class="detail-tab-panel" role="tabpanel" aria-labelledby="tab-description" tabindex="0">
    <div>
      <h2>Tentang produk</h2>
      <p>{{ $product->description ?: 'Informasi produk tersedia melalui layanan pelanggan Planet Shoes.' }}</p>
    </div>
    <dl>
      <div><dt>Brand</dt><dd>{{ $product->brand?->name ?: '-' }}</dd></div>
      <div><dt>Kategori</dt><dd>{{ $product->category?->name ?: '-' }}</dd></div>
      @if($product->sku)<div><dt>Kode produk</dt><dd>{{ $product->sku }}</dd></div>@endif
      <div><dt>Warna</dt><dd>{{ $firstColor ?: '-' }}</dd></div>
    </dl>
  </div>
</section>
