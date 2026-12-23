<div class="product-placeholder{{ !empty($compact) ? ' is-compact' : '' }}" aria-hidden="true">
  <span class="product-placeholder-badge">
    <svg viewBox="0 0 48 48" width="{{ !empty($compact) ? 22 : 34 }}" height="{{ !empty($compact) ? 22 : 34 }}" fill="none" xmlns="http://www.w3.org/2000/svg">
      <path d="M6 31.5c0-3.2 1.8-6.4 4.2-8.2l3.8-2.8c1.1-.8 2.6-.7 3.5.3l2.2 2.4c1.9 2 4.6 3.1 7.4 3.1h3.5c4.7 0 9.4 1.6 11.4 4.3.7 1 1 2.2 1 3.4H6v-2.5Z" fill="#f7f7f2" stroke="#171717" stroke-width="2" stroke-linejoin="round"/>
      <path d="M6 34h37v2.4a2.6 2.6 0 0 1-2.6 2.6H8.6A2.6 2.6 0 0 1 6 36.4V34Z" fill="#ffea00" stroke="#171717" stroke-width="2" stroke-linejoin="round"/>
      <path d="M21 22.8l3.5-2.6M24.8 25.2l3.3-2.5M29 26.8l2.5-2" stroke="#171717" stroke-width="1.8" stroke-linecap="round"/>
    </svg>
  </span>
  @if(empty($compact))
    <span class="product-placeholder-brand">PLANET SHOES</span>
    <span class="product-placeholder-label">{{ $label ?? 'Foto produk segera hadir' }}</span>
  @endif
</div>
