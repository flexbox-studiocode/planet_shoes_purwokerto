<section class="about-certificates" id="sertifikat" aria-labelledby="about-certificates-title" data-reveal>
  <h2 id="about-certificates-title" class="about-certificates-heading"><span>Sertifikat Dan Penghargaan</span></h2>

  <div class="about-cert-carousel" data-certificate-carousel aria-roledescription="carousel" aria-label="Sertifikat dan penghargaan Planet Shoes">
    <button class="about-cert-arrow is-prev" type="button" data-carousel-prev aria-label="Sertifikat sebelumnya">
      <img class="is-loaded" src="/assets/0031565c4a10c411.svg" data-asset="0031565c4a10c411.svg" alt="" width="57" height="57" decoding="async">
    </button>

    <div class="about-cert-viewport" data-carousel-viewport tabindex="0" aria-label="Daftar sertifikat dan penghargaan">
      <div class="about-cert-track" data-carousel-track>
        @foreach($certificates as $certificate)
          @php
            $imageUrl = $certificate->imageUrl();
          @endphp
          <article class="about-cert-card" data-carousel-slide data-title="{{ $certificate->name }}" role="group" aria-roledescription="slide" aria-label="{{ $loop->iteration }} dari {{ $certificates->count() }}">
            <div class="about-cert-media">
              @if($imageUrl)
                <img class="is-loaded about-cert-photo" src="{{ $imageUrl }}" alt="{{ $certificate->name }}" width="312" height="209" loading="lazy" decoding="async">
              @else
                <span class="about-cert-placeholder-label">Foto sertifikat</span>
              @endif
            </div>
            <div class="about-cert-body">
              <h3>{{ $certificate->name }}</h3>
              <p class="about-cert-meta">{{ $certificate->issuer }} · {{ $certificate->year }}</p>
              <a class="about-cert-cta" href="/sertifikat/{{ $certificate->slug }}">Lihat Selengkapnya</a>
            </div>
          </article>
        @endforeach
      </div>
    </div>

    <button class="about-cert-arrow is-next" type="button" data-carousel-next aria-label="Sertifikat berikutnya">
      <img class="is-loaded" src="/assets/11c8b3f9730bd81d.svg" data-asset="11c8b3f9730bd81d.svg" alt="" width="57" height="57" decoding="async">
    </button>

    <p class="sr-only" data-carousel-status aria-live="polite" aria-atomic="true"></p>
  </div>
</section>
