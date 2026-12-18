<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
{!! $seoHead !!}
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="/assets/favicon-32.png">
<link rel="apple-touch-icon" sizes="180x180" href="/assets/apple-touch-icon.png">
<meta name="theme-color" content="#111111">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Bebas+Neue&amp;family=Montserrat:ital,wght@1,800&amp;family=Poppins:wght@400;500;600;700;800&amp;display=swap" onload="this.onload=null;this.rel='stylesheet'">
<noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bebas+Neue&amp;family=Montserrat:ital,wght@1,800&amp;family=Poppins:wght@400;500;600;700;800&amp;display=swap"></noscript>
<script id="asset-manifest" type="application/json">@json($availableAssets)</script>
@vite(['resources/css/app.css', 'resources/js/app.js'])
