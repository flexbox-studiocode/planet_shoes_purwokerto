@if($products->hasPages())
  <nav aria-label="Halaman katalog">
    @if($products->previousPageUrl())<a href="{{ $products->previousPageUrl() }}">Sebelumnya</a>@endif
    @if($products->nextPageUrl())<a href="{{ $products->nextPageUrl() }}">Selanjutnya</a>@endif
  </nav>
@endif
