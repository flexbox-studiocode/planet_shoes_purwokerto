<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="product" class="customer-section-one" data-customer-authenticated="{{ auth('customer')->check() ? 'true' : 'false' }}">@include('partials.header')
<script>window.__PLANET_SHOES_PRODUCT__ = @json($product->toArray() + ['description_blocks' => \App\Support\ProductDescription::blocks($product->description)]);</script>
<script>window.__PLANET_SHOES_PRODUCT_REVIEWS__ = @json($productReviews ?? null);</script>
<main id="main" class="wrap inner-page section-one-page">
  @if($errors->any())<div class="admin-errors" role="alert">{{ $errors->first() }}</div>@endif
  @include('partials.product-breadcrumb')
  <div id="product-page">@include('partials.product-initial')</div>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
