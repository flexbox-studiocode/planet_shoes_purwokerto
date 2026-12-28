<section class="cert-detail" aria-labelledby="cert-detail-title">
  <p class="cert-detail-section-title">Sertifikat &amp; Penghargaan</p>

  <article class="cert-detail-card">
    <div class="cert-detail-media">
      @if($certificate->imageUrl())
        <img class="is-loaded cert-detail-photo" src="{{ $certificate->imageUrl() }}" alt="{{ $certificate->name }}" width="480" height="250" decoding="async">
      @else
        <div class="cert-detail-placeholder">
          <strong>Foto sertifikat</strong>
          <span>Dokumentasi resmi Planet Shoes</span>
        </div>
      @endif
    </div>

    <div class="cert-detail-copy">
      <h1 id="cert-detail-title" class="cert-detail-title"><span>{{ $certificate->name }}</span></h1>
      <p class="cert-detail-desc">{{ $certificate->description }}</p>
      <hr class="cert-detail-divider">
      <dl class="cert-detail-meta">
        <div>
          <dd>{{ $certificate->issuer }}</dd>
          <dt>Penerbit</dt>
        </div>
        <div>
          <dd>{{ $certificate->year }}</dd>
          <dt>Tahun</dt>
        </div>
        <div>
          <dd>{{ $certificate->type }}</dd>
          <dt>Jenis</dt>
        </div>
      </dl>
    </div>
  </article>

  <nav class="cert-detail-nav" aria-label="Navigasi sertifikat">
    <a class="cert-detail-back" href="/tentang#sertifikat">&larr; Kembali ke Tentang Kami</a>
    <div class="cert-detail-pager">
      @if($previousCertificate)
        <a class="cert-detail-pager-link is-prev" href="/sertifikat/{{ $previousCertificate->slug }}" rel="prev">
          <span class="cert-detail-pager-label">&larr; Sebelumnya</span>
          <strong>{{ $previousCertificate->name }}</strong>
        </a>
      @endif
      @if($nextCertificate)
        <a class="cert-detail-pager-link is-next" href="/sertifikat/{{ $nextCertificate->slug }}" rel="next">
          <span class="cert-detail-pager-label">Berikutnya &rarr;</span>
          <strong>{{ $nextCertificate->name }}</strong>
        </a>
      @endif
    </div>
  </nav>

  @if($certificates->count() > 1)
    <section class="cert-detail-more" aria-labelledby="cert-detail-more-title">
      <h2 id="cert-detail-more-title">Sertifikat &amp; penghargaan lainnya</h2>
      <ul class="cert-detail-list">
        @foreach($certificates as $item)
          <li>
            <a href="/sertifikat/{{ $item->slug }}" @if($item->slug === $certificate->slug) aria-current="page" class="is-current" @endif>
              <strong>{{ $item->name }}</strong>
              <span>{{ $item->issuer }} · {{ $item->year }}</span>
            </a>
          </li>
        @endforeach
      </ul>
    </section>
  @endif
</section>
