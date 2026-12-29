@php
  $archived = $product->status->value === 'inactive';
  $editLabel = $canEdit ? 'Ubah' : 'Lihat';
  $archiveLabel = $archived ? 'Pulihkan' : 'Arsipkan';
@endphp
<div class="seller-product-actions">
  <a href="{{ route($canEdit ? 'admin.products.edit' : 'admin.products.show', $product) }}"
    aria-label="{{ $editLabel }} produk {{ $product->name }}">
    @if($canEdit)
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 16 16 4a2.8 2.8 0 0 1 4 4L8 20l-5 1zM14 6l4 4"/></svg>
    @endif
    {{ $editLabel }}
  </a>
  @if($canEdit)
    <form method="post" action="{{ route($archived ? 'admin.products.restore' : 'admin.products.destroy', $product) }}"
      data-confirm="{{ $archiveLabel }} “{{ $product->name }}”?"
      data-confirm-message="{{ $archived ? 'Produk akan kembali aktif dan tampil di katalog.' : 'Produk disembunyikan dari toko. Riwayat transaksi tetap tersimpan.' }}"
      data-confirm-label="Ya, {{ $archiveLabel }}">
      @csrf
      @unless($archived) @method('delete') @endunless
      <button type="submit" aria-label="{{ $archiveLabel }} produk {{ $product->name }}">
        <svg viewBox="0 0 24 24" aria-hidden="true">
          @if($archived)
            <path d="M4 10a8 8 0 1 1 2 8M4 4v6h6"/>
          @else
            <path d="M3 4h18v5H3zM5 9v11h14V9M10 13h4"/>
          @endif
        </svg>
        {{ $archiveLabel }}
      </button>
    </form>
    <form method="post" action="{{ route('admin.products.force-destroy', $product) }}"
      data-confirm="Hapus “{{ $product->name }}” secara permanen?"
      data-confirm-message="Produk, foto, variasi, dan stoknya akan dihapus. Tindakan ini tidak bisa dibatalkan."
      data-confirm-label="Ya, hapus permanen">
      @csrf
      <button type="submit" class="seller-delete" aria-label="Hapus produk {{ $product->name }}"
        @if($product->has_order_history) disabled title="Produk pernah dipesan. Riwayat pesanan harus tetap tersimpan." @endif>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>
        Hapus
      </button>
    </form>
    @if($product->has_order_history)
      <small class="seller-delete-note">Produk pernah dipesan. {{ $archived ? 'Riwayat tetap tersimpan.' : 'Gunakan Arsipkan.' }}</small>
    @endif
  @endif
</div>
