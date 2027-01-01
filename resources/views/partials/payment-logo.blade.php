@php $logoKey = strtolower((string) ($methodKey ?? '')); @endphp
@if(in_array($logoKey, ['qris', 'bca', 'bni', 'bri'], true))
  <span class="payment-method-logo">
    <img class="is-loaded" src="{{ asset('assets/payment/'.$logoKey.'.svg') }}" width="56" height="24" alt="" decoding="async">
  </span>
@endif
