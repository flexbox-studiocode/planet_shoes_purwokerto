<div class="admin-pagination">
  <span>Menampilkan {{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} dari {{ $records->total() }} data</span>
  @if($records->hasPages())
  <nav aria-label="Halaman data">
    @if($records->previousPageUrl())<a href="{{ $records->previousPageUrl() }}">Sebelumnya</a>@endif
    <span aria-current="page">{{ $records->currentPage() }}</span>
    @if($records->nextPageUrl())<a href="{{ $records->nextPageUrl() }}">Berikutnya</a>@endif
  </nav>
  @endif
</div>
