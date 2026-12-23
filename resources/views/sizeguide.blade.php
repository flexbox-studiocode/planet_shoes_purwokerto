<!doctype html>
<html lang="id"><head>@include('partials.head')</head>
<body data-page="sizeguide" class="customer-section-one customer-section-two">@include('partials.header')
<main id="main" class="wrap inner-page section-two-page">
  <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="/">Beranda</a><span>/</span><a href="/kontak">Bantuan</a><span>/</span><span aria-current="page">Panduan ukuran</span></nav>
  <div class="page-heading"><div><h1>Panduan ukuran</h1><p class="muted">Ukur panjang kaki sebelum memilih ukuran sepatu.</p></div></div>
  <div class="section-two-size-grid">
    <section aria-labelledby="size-table-title">
      <h2 class="sr-only" id="size-table-title">Contoh tabel ukuran sepatu</h2>
      <div class="size-table-card">
        <table class="section-two-size-table">
          <thead><tr><th scope="col">EU</th><th scope="col">UK</th><th scope="col">US</th><th scope="col">Panjang kaki (cm)</th></tr></thead>
          <tbody>
            <tr><td>38</td><td>5</td><td>5.5</td><td>23.3</td></tr>
            <tr><td>39⅓</td><td>6</td><td>6.5</td><td>24.2</td></tr>
            <tr><td>40</td><td>6.5</td><td>7</td><td>24.6</td></tr>
            <tr><td>41⅓</td><td>7.5</td><td>8</td><td>25.5</td></tr>
            <tr><td>42</td><td>8</td><td>8.5</td><td>25.9</td></tr>
            <tr><td>43⅓</td><td>9</td><td>9.5</td><td>26.7</td></tr>
            <tr><td>44</td><td>9.5</td><td>10</td><td>27.1</td></tr>
          </tbody>
        </table>
      </div>
      <p class="section-two-size-note muted">Contoh tabel referensi desain. Ukuran tiap model dapat berbeda; periksa panduan resmi produk atau tanyakan kepada toko sebelum membeli.</p>
    </section>
    <aside class="section-one-panel size-guide-aside">
      <h2>Cara mengukur kaki</h2>
      <figure class="size-measure-diagram" aria-hidden="true">
        <svg viewBox="0 0 320 132" width="320" height="132" fill="none" xmlns="http://www.w3.org/2000/svg">
          <rect x="18" y="14" width="6" height="82" rx="3" fill="#171717"/>
          <rect x="24" y="88" width="276" height="8" rx="4" fill="#e6e6de"/>
          <path d="M40 88c-3-16 0-34 8-48 5-9 13-11 22-7 8 4 14 14 18 26 4 12 12 20 26 20h102c22 0 38-6 44-16 5-8-1-16-12-18-16-3-30 2-46 5-14 2-24-4-32-12" stroke="#171717" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
          <path d="M40 88h220c14 0 22-8 22-18 0-12-12-20-26-22-12-2-22 1-30 4" stroke="#171717" stroke-width="2.4" stroke-linecap="round" fill="#ffea0026"/>
          <line x1="24" y1="98" x2="24" y2="114" stroke="#171717" stroke-width="1.6" stroke-dasharray="3 3"/>
          <line x1="282" y1="74" x2="282" y2="114" stroke="#171717" stroke-width="1.6" stroke-dasharray="3 3"/>
          <rect x="24" y="106" width="258" height="6" rx="3" fill="#ffea00"/>
          <path d="M24 109h258" stroke="#171717" stroke-width="1.4"/>
          <circle cx="24" cy="109" r="3" fill="#171717"/>
          <circle cx="282" cy="109" r="3" fill="#171717"/>
          <text x="34" y="26" font-family="Poppins, Arial, sans-serif" font-size="10" font-weight="600" fill="#55554d">Tumit</text>
          <text x="234" y="34" font-family="Poppins, Arial, sans-serif" font-size="10" font-weight="600" fill="#55554d">Ujung jari</text>
          <rect x="132" y="114" width="42" height="16" rx="8" fill="#171717"/>
          <text x="153" y="125" text-anchor="middle" font-family="Poppins, Arial, sans-serif" font-size="9.5" font-weight="700" fill="#ffea00">cm</text>
        </svg>
      </figure>
      <ol class="size-steps-list"><li>Letakkan kertas di lantai yang rata.</li><li>Berdiri di atas kertas dan tandai tumit serta ujung jari terpanjang.</li><li>Ukur jaraknya dengan penggaris.</li><li>Ukur kedua kaki dan gunakan ukuran yang lebih panjang.</li></ol>
      <a class="button section-one-outline" id="size-guide-return" href="/katalog">Kembali ke produk</a>
      <a class="text-link" href="/kontak">Tanya ukuran ke toko</a>
    </aside>
  </div>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
