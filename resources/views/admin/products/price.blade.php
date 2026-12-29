<strong>Rp{{ number_format((float)$variant->price,0,',','.') }}</strong>
@if($variant->compare_at_price > $variant->price)
  <span class="seller-discount">
    <s>Rp{{ number_format((float)$variant->compare_at_price,0,',','.') }}</s>
    @php $discount = floor(100 * ($variant->compare_at_price - $variant->price) / $variant->compare_at_price); @endphp
    @if($discount > 0)<b>−{{ $discount }}%</b>@endif
  </span>
@endif
