<footer class="site-footer">
  <div class="footer-accent footer-accent-left" aria-hidden="true"><img data-asset="b7915770d5f246e6.png" src="/assets/b7915770d5f246e6.webp" alt="" width="864" height="1152" loading="lazy" decoding="async"></div>
  <div class="footer-accent" aria-hidden="true"><img data-asset="b7915770d5f246e6.png" src="/assets/b7915770d5f246e6.webp" alt="" width="864" height="1152" loading="lazy" decoding="async"></div>
  <div class="wrap">
    <div class="footer-grid">
      <div>
        <a class="logo" href="/" aria-label="Planet Shoes, beranda"><span>planet<span>shoes</span></span><img data-asset="551d40425f15fd56.png" src="/assets/551d40425f15fd56.webp" alt="" width="310" height="90" loading="lazy" decoding="async"></a>
        <a class="store-map" data-branch-map href="{{ $activeBranch?->google_maps_url ?? '/cabang' }}" target="_blank" rel="noopener noreferrer">
          <span class="store-map-preview" data-map-branch="{{ $activeBranch?->slug ?? 'purwokerto' }}" aria-hidden="true"></span>
          <strong data-map-name>{{ $activeBranch?->name ?? 'Planet Shoes' }}</strong>
          <span data-map-address>{{ $activeBranch?->address ?? 'Purwokerto & Purbalingga' }}</span>
          <span class="store-map-action">Buka Google Maps <svg class="inline-arrow-icon" viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 11.5 11.5 4.5M6 4.5h5.5V10"/></svg></span>
        </a>
        <p class="footer-contact">
          <a href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">WhatsApp 0898 1103 354</a><br>
          <a href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" data-branch-ig-link>Instagram @planetshoespwt.id</a>
        </p>
      </div>
      <div><h2>Planet Shoes</h2><a href="/tentang">Tentang Kami</a><a href="/katalog">Semua Produk</a><a href="/brand">Daftar Brand</a><a href="/kegiatan">Event &amp; Komunitas</a></div>
      <div><h2>Kategori</h2><a href="/katalog?category=Sepatu%20Bola">Sepatu Bola</a><a href="/katalog?category=Sepatu%20Running">Sepatu Running</a><a href="/katalog?category=Sepatu%20Lifestyle">Sepatu Lifestyle</a><a href="/katalog?category=Sepatu%20Futsal">Sepatu Futsal</a><a href="/katalog?category=Jersey">Jersey</a><a href="/katalog?category=T-shirt">T-shirt</a><a href="/katalog?category=Aksesoris">Aksesoris</a><a href="/kategori">Semua Kategori</a></div>
      <div><h2>Bantuan</h2><a href="/kontak">Hubungi Kami</a><a href="/pengaduan">Pengaduan</a><button type="button" data-size-guide>Panduan Ukuran</button><a href="/akun#pesanan">Pesanan Saya</a><a href="/keranjang">Keranjang Saya</a><a href="/cabang">Informasi Cabang</a></div>
    </div>
    <nav class="footer-policies" aria-label="Kebijakan Planet Shoes">
    <a href="/kebijakan-privasi">Kebijakan Privasi</a>
    <a href="/syarat-dan-ketentuan">Syarat dan Ketentuan</a>
    <a href="/kebijakan-retur">Informasi Return</a>
    <a href="/kebijakan-pengiriman">Informasi Pengiriman</a>
    <a href="/kebijakan-cookie">Kebijakan Cookie</a>
    <a href="/kebijakan-garansi">Informasi Garansi</a>
    <button type="button" data-cookie-settings>Pengaturan Cookie</button>
    </nav>
    <div class="copyright">© 2026 Planet Shoes</div>
    <a class="phase-four-layout-return" href="/" hidden>Tampilan lengkap</a>
  </div>
</footer>
@include('partials.cookieconsent')
@include('partials.chatbot')
<nav class="section-six-bottom-nav" aria-label="Navigasi cepat">
  <a href="/" data-mobile-section="home"><span class="section-six-nav-icon"><img class="is-loaded" src="/assets/afd12b072f58e929.svg" alt="" width="22" height="22" data-asset="afd12b072f58e929.svg"></span><span>Home</span></a>
  <a href="/katalog" data-mobile-section="catalog"><span class="section-six-nav-icon"><img class="is-loaded" src="/assets/88f802caa33bccc5.svg" alt="" width="22" height="22" data-asset="88f802caa33bccc5.svg"></span><span>Katalog</span></a>
  <a href="/kegiatan" data-mobile-section="event"><span class="section-six-nav-icon"><img class="is-loaded" src="/assets/c0060156727f7c5a.svg" alt="" width="22" height="22" data-asset="c0060156727f7c5a.svg"></span><span>Event</span></a>
  <a href="/akun" data-mobile-section="account"><span class="section-six-nav-icon"><img class="is-loaded" src="/assets/02ddccdf7d0c949f.svg" alt="" width="22" height="22" data-asset="02ddccdf7d0c949f.svg"></span><span>Akun</span></a>
</nav>
