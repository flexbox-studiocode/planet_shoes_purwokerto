@php
  $statusBucket = function ($order): string {
    return match ($order->order_status?->value) {
      'pending_payment' => 'pending_payment',
      'processing', 'ready_to_ship' => 'processing',
      'shipped' => 'shipped',
      'completed' => 'completed',
      default => 'cancelled',
    };
  };
  $counts = [
    'all' => $orders->count(),
    'pending_payment' => $orders->filter(fn ($order) => $statusBucket($order) === 'pending_payment')->count(),
    'processing' => $orders->filter(fn ($order) => $statusBucket($order) === 'processing')->count(),
    'shipped' => $orders->filter(fn ($order) => $statusBucket($order) === 'shipped')->count(),
    'completed' => $orders->filter(fn ($order) => $statusBucket($order) === 'completed')->count(),
  ];
  $filterTabs = [
    ['key' => 'all', 'label' => 'Semua'],
    ['key' => 'pending_payment', 'label' => 'Belum bayar'],
    ['key' => 'processing', 'label' => 'Diproses'],
    ['key' => 'shipped', 'label' => 'Dikirim'],
    ['key' => 'completed', 'label' => 'Selesai'],
  ];
@endphp
<section class="account-panel" data-account-panel="pesanan" aria-labelledby="heading-pesanan" @if ($initialSection !== 'pesanan') hidden @endif>
  <header class="account-panel-header">
    <h1 id="heading-pesanan">Pesanan saya</h1>
    <p>Pantau status dan lihat kembali detail pesananmu.</p>
  </header>

  <div class="account-orders-toolbar">
    <input
      type="search"
      class="account-search-input"
      placeholder="Cari nomor pesanan atau nama produk…"
      data-order-search
      aria-label="Cari pesanan"
    >

    <div class="account-filter-pills" role="tablist" aria-label="Filter status pesanan">
      @foreach ($filterTabs as $tab)
        <button
          type="button"
          class="account-pill{{ $tab['key'] === 'all' ? ' is-active' : '' }}"
          role="tab"
          aria-selected="{{ $tab['key'] === 'all' ? 'true' : 'false' }}"
          data-order-filter="{{ $tab['key'] }}"
        ><span>{{ $tab['label'] }}</span> <span class="account-order-tab-count">({{ $counts[$tab['key']] }})</span></button>
      @endforeach
    </div>
  </div>

  <div class="account-order-list" data-order-list>
    @foreach ($orders as $order)
      @php
        $bucket = $statusBucket($order);
        $firstItem = $order->items->first();
        $extraCount = max(0, $order->items->count() - 1);
        $thumbPath = $firstItem?->variant?->product?->primary_image;
        $thumbUrl = $firstItem?->variant?->product?->storefront_thumbnail ?? asset('assets/d8afb3b78adaf270.svg');
        $isPlaceholderThumb = ! $thumbPath;
        $itemNames = $order->items->pluck('product_name')->filter()->implode(' ');
        $placedSource = $order->placed_at ?? $order->created_at;
        $placedDate = $placedSource ? $placedSource->locale('id')->translatedFormat('j M Y') : '—';
        $variantParts = array_filter([
          $firstItem?->variant_size ? 'EU '.$firstItem->variant_size : null,
          $firstItem?->variant_color ?: null,
          $firstItem ? $firstItem->quantity.' item' : null,
        ]);
        $badgeMuted = in_array($bucket, ['completed', 'cancelled'], true);
        $orderTone = \App\Support\StatusPresentation::orderTone($order->order_status);
        $badgeToneClass = match ($orderTone) {
          'green' => ' is-success',
          'red' => ' is-danger',
          'yellow' => ' is-accent',
          'blue' => ' is-info',
          'purple' => ' is-refund',
          default => $badgeMuted ? ' is-muted' : '',
        };
      @endphp
      <article
        class="account-order-card"
        data-order-card
        data-order-status="{{ $bucket }}"
        data-order-search-text="{{ mb_strtolower($order->order_number.' '.$itemNames) }}"
      >
        <div class="account-order-head">
          <div>
            <p class="account-order-number">{{ $order->order_number }}</p>
            <p class="account-order-date">{{ $placedDate }}</p>
          </div>
          <span class="account-soft-badge{{ $badgeToneClass }}">{{ $order->order_status?->label() ?? 'Pesanan' }}</span>
        </div>

        <div class="account-order-item">
          <div class="account-order-thumb{{ $isPlaceholderThumb ? ' is-placeholder' : '' }}">
            <img src="{{ $thumbUrl }}" alt="{{ $firstItem?->product_name ?? 'Produk pesanan' }}" width="{{ $isPlaceholderThumb ? 32 : 96 }}" height="{{ $isPlaceholderThumb ? 32 : 96 }}" loading="lazy">
          </div>
          <div class="account-order-item-info">
            <p class="account-order-item-title">{{ $firstItem?->product_name ?? 'Pesanan Planet Shoes' }}</p>
            <p class="account-order-item-meta">{{ $variantParts ? implode(' · ', $variantParts) : 'Rincian produk tersedia di detail pesanan' }}</p>
            @if ($extraCount > 0)
              <p class="account-order-item-extra">+{{ $extraCount }} produk lainnya</p>
            @endif
          </div>
          <p class="account-order-item-price">Rp{{ number_format((float) ($firstItem?->line_total ?? $order->subtotal), 0, ',', '.') }}</p>
        </div>

        <div class="account-order-footer">
          <div>
            <p class="account-order-total-label">Total pesanan</p>
            <p class="account-order-total-value">Rp{{ number_format((float) $order->grand_total, 0, ',', '.') }}</p>
          </div>
          <div class="account-order-actions">
            <a href="{{ route('order.status', $order) }}?detail=1" class="account-btn account-btn-outline account-btn-sm">Lihat detail</a>
            @if ($bucket === 'completed')
              <a href="{{ route('catalog') }}" class="account-btn account-btn-primary account-btn-sm">Belanja lagi</a>
            @else
              <a href="#pengaduan" class="account-btn account-btn-primary account-btn-sm" data-account-nav="pengaduan" data-complaint-order="{{ $order->order_number }}">Hubungi admin</a>
            @endif
          </div>
        </div>
      </article>
    @endforeach
  </div>

  <div class="account-card account-empty-card" data-orders-empty @if ($orders->isNotEmpty()) hidden @endif>
    <h2>{{ $orders->isEmpty() ? 'Belum ada pesanan' : 'Pesanan tidak ditemukan' }}</h2>
    <p>{{ $orders->isEmpty() ? 'Saat kamu menyelesaikan checkout, riwayat dan status pesananmu akan muncul di sini.' : 'Coba gunakan kata kunci lain atau pilih tab status yang berbeda.' }}</p>
    <a href="{{ route('catalog') }}" class="account-btn account-btn-primary">Mulai belanja</a>
  </div>

  <p class="account-footnote" data-orders-summary>Menampilkan {{ $orders->count() }} pesanan</p>
</section>
