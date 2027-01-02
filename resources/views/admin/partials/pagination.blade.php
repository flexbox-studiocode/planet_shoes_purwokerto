<div class="admin-pagination">
  <span>Menampilkan {{ number_format($records->firstItem() ?? 0, 0, ',', '.') }}–{{ number_format($records->lastItem() ?? 0, 0, ',', '.') }} dari {{ number_format($records->total(), 0, ',', '.') }} data</span>
  @if($records->hasPages())
  <nav aria-label="Halaman data">
    @if($records->previousPageUrl())<a href="{{ $records->previousPageUrl() }}">‹ Sebelumnya</a>@endif
    <span aria-current="page">Halaman {{ $records->currentPage() }} / {{ $records->lastPage() }}</span>
    @if($records->nextPageUrl())<a href="{{ $records->nextPageUrl() }}">Berikutnya ›</a>@endif
  </nav>
  @endif
</div>
