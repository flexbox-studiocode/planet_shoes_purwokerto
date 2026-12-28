<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="certificate" class="customer-section-one">@include('partials.header')
<main id="main" class="wrap inner-page editorial-page about-page section-one-page cert-detail-page">
  <nav class="breadcrumbs about-breadcrumbs" aria-label="Breadcrumb">
    <a href="/">Beranda</a><span aria-hidden="true">/</span><a href="/tentang#sertifikat">Tentang Kami</a><span aria-hidden="true">/</span><span aria-current="page">{{ $certificate->name }}</span>
  </nav>
  @include('partials.certificate-detail-content')
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
