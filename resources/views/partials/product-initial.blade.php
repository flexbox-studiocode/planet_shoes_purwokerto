@php
  $photo = $product->storefront_image;
  $galleryImages = collect($product->storefront_images ?? []);
  if ($galleryImages->isEmpty() && $photo) {
      $galleryImages = collect([$photo + ['alt' => $product->name]]);
  }
  $price = (float) $product->starting_price;
  $oldPrice = (float) $product->starting_compare_at_price;
  $activeVariants = $product->variants->where('is_active', '!=', false)->sortBy('sort_order')->values();
  $colors = $activeVariants
      ->map(fn ($v) => ['name' => trim((string) $v->color), 'hex' => $v->color_hex])
      ->filter(fn ($c) => $c['name'] !== '')
      ->unique('name')
      ->values();
  $firstColor = trim((string) ($activeVariants->first(fn ($v) => $v->inventory?->quantity_on_hand > 0)?->color ?? $colors->first()['name'] ?? ''));
  if ($firstColor !== '') {
      $photo = $galleryImages->first(fn ($image) => strcasecmp($image['color'] ?? '', $firstColor) === 0)
          ?? $galleryImages->first(fn ($image) => empty($image['color']));
  }
  $sizes = $activeVariants->pluck('size')->filter(fn ($s) => filled($s))->unique()->values();
  $euSizes = $sizes->isNotEmpty() && $sizes->every(fn ($size) => preg_match('/^\d+(?:[.,]\d+)?$/', $size));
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
      $price = (float) $selectedVariant->price;
      $oldPrice = (float) $selectedVariant->compare_at_price;
  }
@endphp
<div class="product-detail-layout">
  <div class="detail-media-col">
    <div class="detail-gallery {{ $product->is_sold_out ? 'is-sold-out' : '' }}">
      @if($product->is_sold_out)<span class="detail-sold-badge">STOK<br>HABIS</span>@endif
      @if($photo)<img class="detail-main-image is-loaded" src="{{ $photo['src'] }}" @if($photo['srcset']) srcset="{{ $photo['srcset'] }}" sizes="{{ \App\Services\ProductImageDelivery::DETAIL_SIZES }}" @endif alt="{{ $photo['alt'] }}" width="{{ $photo['width'] ?? 600 }}" height="{{ $photo['height'] ?? 600 }}" fetchpriority="high" decoding="async">@else @include('partials.product-placeholder')@endif
    </div>
    <div class="detail-thumbnails">
      @if($galleryImages->count() > 1)
        @foreach($galleryImages as $galleryImage)
          <a class="initial-thumbnail" href="{{ $galleryImage['original'] }}" aria-label="Lihat foto {{ $loop->iteration }} {{ $product->name }}"><img class="is-loaded" src="{{ $galleryImage['thumbnail'] }}" alt="" width="76" height="76" loading="lazy"></a>
        @endforeach
      @elseif(!$photo)
        <span class="initial-thumbnail">@include('partials.product-placeholder', ['compact' => true])</span>
      @endif
    </div>
    <p class="muted gallery-caption">{{ $product->name }}</p>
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
                  @php $swatchBg = \App\Support\ProductColor::background($color['name']); @endphp
                  <button type="button" class="detail-color-swatch" aria-label="Warna {{ $color['name'] }}" aria-pressed="{{ $color['name'] === $firstColor ? 'true' : 'false' }}" disabled>@if($swatchBg !== 'transparent')<span aria-hidden="true" style="--swatch:{{ $swatchBg }}"></span>@endif{{ $color['name'] }}</button>
                @endforeach
              </div>
            @endif
          </div>
        @endif
        <fieldset class="size-options">
          <div class="size-head">
            <legend>{{ $euSizes ? 'Pilih ukuran (EU)' : 'Pilih ukuran' }}</legend>
            @if($euSizes)<button type="button" class="text-button size-help" data-size-guide>Panduan ukuran</button>@endif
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
            Ukuran dipilih: {{ $euSizes ? 'EU '.$firstAvailableSize : $firstAvailableSize }} · Stok tersedia: {{ $selectedStock }} pasang.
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
      <p class="detail-service-row"><img class="section-six-service-icon is-loaded" src="/assets/676de284f18e522e.svg" alt="" width="22" height="22"><span>Perlu bantuan memilih ukuran?<br><a class="text-link" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Hubungi layanan pelanggan <svg class="inline-arrow-icon" viewBox="0 0 16 16" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 11.5 11.5 4.5M6 4.5h5.5V10"/></svg></a></span></p>
    </div>
    <noscript><p>Aktifkan JavaScript untuk memilih varian dan menambahkan produk ke keranjang.</p></noscript>
  </section>
</div>
<section class="detail-review-strip" aria-label="Ringkasan ulasan pelanggan">
  @php
    $reviewPayload = is_array($productReviews ?? null) ? $productReviews : [];
    $approvedReviews = collect($reviewPayload['items'] ?? []);
    $reviewCount = (int) ($reviewPayload['summary']['count'] ?? $approvedReviews->count());
  @endphp
  @if($approvedReviews->isNotEmpty())
    <div class="review-strip-grid">
      @foreach($approvedReviews->take(3) as $review)
        <article class="review-card">
          <div class="review-card-head">
            <span class="review-avatar" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor"><circle cx="12" cy="8.5" r="4"/><path d="M4.5 19.5c0-3.5 3.4-6 7.5-6s7.5 2.5 7.5 6"/></svg>
            </span>
            <div class="review-card-author">
              <strong>{{ $review['author_name'] ?? 'Pelanggan' }}</strong>
              <span>{{ $review['created_label'] ?? '' }}</span>
            </div>
            <span class="review-card-dots" aria-hidden="true">
              <svg viewBox="0 0 16 16" width="16" height="16" fill="currentColor"><circle cx="8" cy="3" r="1.4"/><circle cx="8" cy="8" r="1.4"/><circle cx="8" cy="13" r="1.4"/></svg>
            </span>
          </div>
          <div class="review-stars" aria-label="Rating {{ (int) ($review['rating'] ?? 0) }} dari 5">
            @for($star = 1; $star <= 5; $star++)
              <svg viewBox="0 0 20 20" width="13" height="13" class="{{ $star <= (int) ($review['rating'] ?? 0) ? 'is-filled' : '' }}" aria-hidden="true"><path d="M10 1.8l2.5 5.1 5.6.8-4.05 3.95.95 5.6L10 14.6l-5 2.65.95-5.6L1.9 7.7l5.6-.8L10 1.8z"/></svg>
            @endfor
          </div>
          <p class="review-card-comment">{{ $review['comment'] ?? '' }}</p>
        </article>
      @endforeach
    </div>
  @else
    <div class="review-strip-empty">
      <p>Belum ada ulasan yang dipublikasikan untuk produk ini.</p>
      <a class="text-link" href="#ulasan">Lihat cara memberi ulasan</a>
    </div>
  @endif
</section>
<section class="detail-description">
  <div class="detail-tabs" role="tablist" aria-label="Informasi produk">
    <button type="button" role="tab" id="tab-description" aria-controls="panel-description" aria-selected="true" tabindex="0">Deskripsi</button>
    <button type="button" role="tab" id="tab-details" aria-controls="panel-details" aria-selected="false" tabindex="-1">Detail produk</button>
    <button type="button" role="tab" id="tab-shipping" aria-controls="panel-shipping" aria-selected="false" tabindex="-1">Pengiriman &amp; retur</button>
    <button type="button" role="tab" id="tab-reviews" aria-controls="panel-reviews" aria-selected="false" tabindex="-1">Ulasan{{ $reviewCount > 0 ? ' ('.$reviewCount.')' : '' }}</button>
  </div>
  <div id="panel-description" class="detail-tab-panel" role="tabpanel" aria-labelledby="tab-description" tabindex="0">
    <div>
      <h2>Tentang produk</h2>
      <div class="product-description-copy">
        @foreach(\App\Support\ProductDescription::blocks($product->description) as $block)
          @if($block['type'] === 'heading')
            <h3>{{ $block['text'] }}</h3>
          @elseif($block['type'] === 'list')
            <ul>@foreach($block['items'] as $item)<li>{{ $item }}</li>@endforeach</ul>
          @else
            <p>{{ $block['text'] }}</p>
          @endif
        @endforeach
      </div>
    </div>
    <dl>
      <div><dt>Brand</dt><dd>{{ $product->brand?->name ?: '-' }}</dd></div>
      <div><dt>Kategori</dt><dd>{{ $product->category?->name ?: '-' }}</dd></div>
      @if($product->sku)<div><dt>Kode produk</dt><dd>{{ $product->sku }}</dd></div>@endif
      <div><dt>Warna</dt><dd>{{ $firstColor ?: '-' }}</dd></div>
    </dl>
  </div>
  <div id="panel-details" class="detail-tab-panel" role="tabpanel" aria-labelledby="tab-details" tabindex="0" hidden>
    <div>
      <h2>Spesifikasi produk</h2>
      <p>Pilihan ukuran tersedia: {{ $sizes->isNotEmpty() ? $sizes->implode(', ') : 'Hubungi admin' }}. Hubungi layanan pelanggan Planet Shoes untuk detail bahan dan kecocokan ukuran.</p>
    </div>
    <dl>
      <div><dt>Brand</dt><dd>{{ $product->brand?->name ?: '-' }}</dd></div>
      <div><dt>Kategori</dt><dd>{{ $product->category?->name ?: '-' }}</dd></div>
      <div><dt>Varian warna</dt><dd>{{ $colors->isNotEmpty() ? $colors->pluck('name')->implode(', ') : '-' }}</dd></div>
      <div><dt>Ukuran</dt><dd>{{ $sizes->isNotEmpty() ? $sizes->implode(', ') : '-' }}</dd></div>
    </dl>
  </div>
  <div id="panel-shipping" class="detail-tab-panel" role="tabpanel" aria-labelledby="tab-shipping" tabindex="0" hidden>
    <div>
      <h2>Pengiriman &amp; retur</h2>
      <p>Ongkos kirim dihitung berdasarkan alamat dan layanan pengiriman pada halaman checkout. Pengajuan retur atau pengembalian dana diproses manual oleh admin melalui halaman pengaduan dan WhatsApp resmi.</p>
    </div>
    <dl>
      <div><dt>Pengiriman</dt><dd><a class="text-link" href="/kebijakan-pengiriman">Informasi Pengiriman</a></dd></div>
      <div><dt>Retur</dt><dd><a class="text-link" href="/kebijakan-retur">Informasi Return</a></dd></div>
      <div><dt>Garansi</dt><dd><a class="text-link" href="/kebijakan-garansi">Informasi Garansi</a></dd></div>
      <div><dt>Bantuan admin</dt><dd><a class="text-link" href="/pengaduan?topik=refund">Ajukan pengaduan</a></dd></div>
    </dl>
  </div>
  <div id="panel-reviews" class="detail-tab-panel detail-reviews-panel" role="tabpanel" aria-labelledby="tab-reviews" tabindex="0" hidden>
    <h2>Ulasan pelanggan</h2>
    @if($approvedReviews->isEmpty())
      <p class="muted">Belum ada ulasan yang dipublikasikan untuk produk ini.</p>
    @else
      <p class="muted">Menampilkan {{ $reviewCount }} ulasan terverifikasi dari pembeli.</p>
    @endif
  </div>
</section>
