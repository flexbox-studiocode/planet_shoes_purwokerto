@php
  $cartLines = collect($cartTotals['lines'] ?? []);
  $unavailableLines = collect($cartTotals['unavailable_items'] ?? []);
  $hasCartItems = $cartLines->isNotEmpty() || $unavailableLines->isNotEmpty();
  $totalQuantity = (int) ($cartTotals['quantity'] ?? 0) + (int) $unavailableLines->sum(fn ($item) => (int) $item->quantity);
  $stockChanged = $cartLines->contains(fn ($line) => (int) $line['item']->quantity > min(99, (int) ($line['variant']->inventory?->quantity_on_hand ?? 0)))
    || $unavailableLines->isNotEmpty();
  $formatCartMoney = fn (int $cents) => \App\Support\Money::rupiah($cents);
@endphp
@if($hasCartItems)
  <div class="page-heading"><div><h1>{{ $stockChanged ? 'Periksa kembali keranjangmu' : 'Keranjang belanja' }}</h1><p id="cart-page-count" class="muted">{{ $totalQuantity }} item dalam keranjangmu.</p></div><a class="text-link" href="/katalog">Lanjut belanja</a></div>
  <div id="cart-page">
    <div class="cart-layout">
      <section>
        <div id="page-cart-items">
          @foreach($cartLines as $line)
            @php
              $product = $line['variant']->product;
              $productHref = route('product', $product->slug);
              $thumb = $line['thumbnail'];
              $sizeText = is_numeric($line['size']) ? 'EU '.$line['size'] : $line['size'];
              $variantMeta = collect([$line['color'] ?: $product->brand?->name, $sizeText])->filter()->implode(' · ');
              $maxQty = min(99, (int) ($line['variant']->inventory?->quantity_on_hand ?? 0));
              $oldPriceCents = (int) round(((float) ($line['variant']->compare_at_price ?: $line['variant']->price)) * 100);
            @endphp
            <article class="cart-item" data-cart-key="{{ $line['item']->id }}">
              <a class="cart-item-image" href="{{ $productHref }}" aria-label="{{ $line['product_name'] }}">@if($thumb)<img class="is-loaded" src="{{ $thumb }}" alt="{{ $line['product_name'] }}" loading="lazy" decoding="async">@else @include('partials.product-placeholder', ['compact' => true])@endif</a>
              <div class="cart-item-info">
                <h2><a href="{{ $productHref }}">{{ $line['product_name'] }}</a></h2>
                <p class="muted">{{ $variantMeta }}</p>
                <div class="quantity">
                  <button type="button" data-change="-1" aria-label="Kurangi {{ $line['product_name'] }}"@if($maxQty === 0) disabled @endif>&minus;</button>
                  <span>{{ $line['item']->quantity }}</span>
                  <button type="button" data-change="1" aria-label="Tambah {{ $line['product_name'] }}"@if($line['item']->quantity >= $maxQty) disabled @endif>+</button>
                </div>
                @if($line['item']->quantity > $maxQty)
                  <p class="section-one-stock-warning">{{ $maxQty === 0 ? 'Ukuran habis atau tidak tersedia' : 'Stok berubah · tersedia '.$maxQty }}</p>
                  <a href="{{ $productHref }}" class="button section-one-change-size">Pilih ukuran lain</a>
                @endif
              </div>
              <div class="cart-item-price">
                <div class="cart-item-price-row">
                  <strong>{{ $formatCartMoney($line['line_total_cents']) }}</strong>
                  @if($oldPriceCents > $line['unit_price_cents'])
                    <del>{{ $formatCartMoney($oldPriceCents * $line['item']->quantity) }}</del>
                  @endif
                </div>
                <button type="button" class="text-button" data-remove="">Hapus</button>
              </div>
            </article>
          @endforeach
        </div>
        <p class="cart-reminder">Periksa ukuran dan jumlah sebelum melanjutkan. Produk di keranjang belum dipesan.</p>
        <button type="button" class="button cart-guide-button" data-size-guide="">Lihat panduan ukuran</button>
      </section>
      <aside class="cart-summary">
        <h2>{{ $stockChanged ? 'Ringkasan sementara' : 'Ringkasan belanja' }}</h2>
        @php
          $cartRetailCents = (int) ($cartTotals['retail_cents'] ?? 0);
          $cartDiscountCents = (int) ($cartTotals['discount_cents'] ?? 0);
          $cartDiscountPercent = (int) ($cartTotals['discount_percent'] ?? ($cartRetailCents > 0 && $cartDiscountCents > 0 ? intdiv($cartDiscountCents * 100, $cartRetailCents) : 0));
        @endphp
        <dl>
          <div><dt>Harga retail ({{ $totalQuantity }} item)</dt><dd>{{ $formatCartMoney($cartRetailCents) }}</dd></div>
          <div class="cart-discount"><dt>Diskon produk{{ $cartDiscountPercent > 0 ? ' ('.$cartDiscountPercent.'%)' : '' }}</dt><dd>&minus;{{ $formatCartMoney($cartDiscountCents) }}</dd></div>
          <div><dt>Subtotal</dt><dd>{{ $formatCartMoney((int) ($cartTotals['subtotal_cents'] ?? 0)) }}</dd></div>
          <div><dt>Pengiriman</dt><dd>Dihitung saat checkout</dd></div>
          <div class="cart-grand"><dt>Total</dt><dd>{{ $formatCartMoney((int) ($cartTotals['subtotal_cents'] ?? 0)) }}</dd></div>
        </dl>
        @if(!$stockChanged)
          <a class="button cart-checkout-cta" href="{{ auth('customer')->check() ? '/checkout' : '/checkout/masuk' }}" @if(!auth('customer')->check()) data-requires-login @endif>Lanjut checkout</a>
          <p class="muted cart-guest-note">{{ auth('customer')->check() ? 'Periksa kembali ukuran dan jumlah produkmu.' : 'Masuk atau buat akun untuk melanjutkan ke checkout. Keranjangmu tersimpan.' }}</p>
        @else
          <a class="button section-six-stock-review" href="#page-cart-items">Selesaikan perubahan stok</a>
          <p class="cart-reminder">Sesuaikan jumlah atau hapus produk yang stoknya berubah sebelum checkout.</p>
        @endif
      </aside>
    </div>
  </div>
@else
  <div class="page-heading" hidden><div><h1>Keranjang belanja</h1><p id="cart-page-count" class="muted"></p></div><a class="text-link" href="/katalog">Lanjut belanja</a></div>
  <div id="cart-page">
    <div class="cart-empty">
      <div class="cart-empty-badge" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l1 12H5L6 7Z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>
      </div>
      <h1>Keranjang masih kosong</h1>
      <p>Pilih produk dan ukuran yang kamu perlukan, lalu tambahkan ke keranjang.</p>
      <a class="button cart-empty-cta" href="/katalog">Mulai belanja</a>
      <nav class="cart-empty-shortcuts" aria-label="Kategori populer">
        <a href="/katalog?category=Sepatu%20Running">Running</a>
        <a href="/katalog?category=Sepatu%20Futsal">Futsal</a>
        <a href="/katalog?category=Sepatu%20Lifestyle">Lifestyle</a>
        <a href="/katalog?category=Sepatu%20Bola">Sepak Bola</a>
      </nav>
    </div>
  </div>
@endif
