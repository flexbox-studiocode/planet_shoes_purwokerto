<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
{!! $seoHead !!}
<link rel="icon" href="/favicon.ico?v=2" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="/assets/favicon-32.png?v=2">
<link rel="apple-touch-icon" sizes="180x180" href="/assets/apple-touch-icon.png?v=2">
<meta name="theme-color" content="#111111">
<meta name="csrf-token" content="{{ csrf_token() }}">
@if(request()->routeIs('home'))
  @vite(['resources/css/home-app.css', 'resources/js/app.js'])
@elseif(request()->routeIs('customer.profile'))
  @vite(['resources/css/profile.css', 'resources/js/app.js'])
@else
  @vite(['resources/css/app.css', 'resources/js/app.js'])
@endif
<script id="asset-manifest" type="application/json">@json($availableAssets)</script>
@isset($mapClientConfig)
<script id="map-config" type="application/json">@json($mapClientConfig)</script>
@endisset
