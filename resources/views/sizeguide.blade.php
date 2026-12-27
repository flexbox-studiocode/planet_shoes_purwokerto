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
        <svg viewBox="0 0 320 144" width="320" height="144" fill="none" xmlns="http://www.w3.org/2000/svg">
          <rect x="28" y="14" width="6" height="86" rx="2" fill="#171717"/>
          <rect x="34" y="94" width="262" height="6" rx="2" fill="#dfdfd6"/>
          <path d="M52 24v40c0 11 1 20 8 25 6 4 14 5 26 5h146c15 0 24-4 24-11 0-8-10-13-24-16-24-5-56-13-84-27-15-8-26-14-34-16H52Z" fill="#ffea0038" stroke="#171717" stroke-width="2.4" stroke-linejoin="round"/>
          <path d="M40 94h216" stroke="#171717" stroke-width="2.4" stroke-linecap="round"/>
          <path d="M52 30h60" stroke="#171717" stroke-width="1.6" stroke-dasharray="3 3" opacity=".5"/>
          <line x1="34" y1="100" x2="34" y2="119" stroke="#171717" stroke-width="1.6" stroke-dasharray="3 3"/>
          <line x1="256" y1="84" x2="256" y2="119" stroke="#171717" stroke-width="1.6" stroke-dasharray="3 3"/>
          <rect x="34" y="112" width="222" height="7" rx="3.5" fill="#ffea00"/>
          <line x1="34" y1="115.5" x2="256" y2="115.5" stroke="#171717" stroke-width="1.5"/>
          <circle cx="34" cy="115.5" r="3" fill="#171717"/>
          <circle cx="256" cy="115.5" r="3" fill="#171717"/>
          <text x="12" y="60" font-family="Montserrat, Arial, sans-serif" font-size="9.5" font-weight="600" fill="#55554d" transform="rotate(-90 12 60)" text-anchor="middle">Tumit</text>
          <text x="256" y="56" font-family="Montserrat, Arial, sans-serif" font-size="10" font-weight="600" fill="#55554d" text-anchor="middle">Ujung jari</text>
          <line x1="256" y1="62" x2="256" y2="78" stroke="#171717" stroke-width="1.4" stroke-linecap="round"/>
          <rect x="122" y="124" width="46" height="17" rx="8.5" fill="#171717"/>
          <text x="145" y="136" text-anchor="middle" font-family="Montserrat, Arial, sans-serif" font-size="9.5" font-weight="700" fill="#ffea00">cm</text>
        </svg>
      </figure>
      <ol class="size-steps-list"><li>Letakkan kertas di lantai yang rata.</li><li>Berdiri di atas kertas dan tandai tumit serta ujung jari terpanjang.</li><li>Ukur jaraknya dengan penggaris.</li><li>Ukur kedua kaki dan gunakan ukuran yang lebih panjang.</li></ol>
      <a class="button section-one-outline" id="size-guide-return" href="/katalog">Kembali ke produk</a>
      <a class="text-link" href="/kontak">Tanya ukuran ke toko</a>
    </aside>
  </div>
</main>@include('partials.footer')@include('partials.dialogs')</body></html>
