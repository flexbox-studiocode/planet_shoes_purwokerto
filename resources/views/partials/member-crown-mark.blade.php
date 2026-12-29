@php
  $markSize = (int) ($size ?? 17);
  $markLabel = (string) ($label ?? 'Member Planet Shoes');
  $markDecorative = (bool) ($decorative ?? false);
  $markClass = trim('ps-member-crown-mark '.($class ?? ''));
@endphp
<svg
  class="{{ $markClass }}"
  width="{{ $markSize }}"
  height="{{ $markSize }}"
  viewBox="0 0 24 24"
  fill="none"
  @if ($markDecorative)
    aria-hidden="true"
    focusable="false"
  @else
    role="img"
    aria-label="{{ $markLabel }}"
  @endif
>
  <circle cx="12" cy="12" r="10.75" fill="#ffea00" stroke="#171717" stroke-width="1.6"/>
  <path d="M6.5 16L5.5 9.1l4 2.7L12 7.6l2.5 4.2 4-2.7-1 6.9H6.5Z" fill="#171717"/>
</svg>
