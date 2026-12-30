<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page" data-page="verify-email">
@include('partials.header')
<main id="main" class="account-layout">
  @include('partials.accountart')
  <section class="account-content" aria-labelledby="account-title">
    <div class="account-form-shell">
      <h1 id="account-title">Verifikasi email</h1>
      @php
        $deliveryStatus = $deliveryStatus ?? null;
        $deliveryFailed = $deliveryStatus === \App\Models\CustomerEmailVerification::DELIVERY_FAILED;
        $deliveryQueued = $deliveryStatus === \App\Models\CustomerEmailVerification::DELIVERY_QUEUED;
      @endphp
      <p class="account-intro">
        @if ($deliveryFailed)
          Kami <strong>belum berhasil</strong> mengirim kode 6 digit ke <strong>{{ $customer->email }}</strong>.
          Coba kirim ulang beberapa saat lagi.
        @elseif ($deliveryQueued)
          Kode 6 digit sedang dikirim ke <strong>{{ $customer->email }}</strong>. Kode berlaku 10 menit.
        @else
          Kode 6 digit dikirim ke <strong>{{ $customer->email }}</strong>. Kode berlaku 10 menit.
        @endif
      </p>
      @if (! empty($localOtpInfo ?? ''))
        <p class="account-status" role="status">Mode lokal: {{ $localOtpInfo }}</p>
      @endif

      @if (session('status'))
        <p class="account-status{{ $deliveryFailed ? ' account-errors' : '' }}" role="{{ $deliveryFailed ? 'alert' : 'status' }}">{{ session('status') }}</p>
      @endif

      @if ($errors->any())
        <div class="account-status account-errors" role="alert">
          <strong>Verifikasi belum berhasil.</strong>
          <ul>
            @foreach ($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      <form class="account-form" method="post" action="{{ route('customer.verify.submit') }}" data-account-form="verify" data-otp-form>
        @csrf
        <div class="account-field">
          <label for="verify-code-0" class="sr-only">Kode verifikasi 6 digit</label>
          <input id="verify-code" name="code" type="hidden" value="{{ old('code') }}">
          @php $oldCode = (string) old('code', ''); @endphp
          <div class="otp-inputs" data-otp-inputs role="group" aria-label="Kode verifikasi 6 digit" aria-describedby="verify-code-hint">
            @for ($i = 0; $i < 6; $i++)
              <input class="otp-digit" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1"
                     autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}"
                     aria-label="Digit {{ $i + 1 }} dari 6"
                     @if($i === 0) id="verify-code-0" @endif
                     value="{{ mb_substr($oldCode, $i, 1) }}">
            @endfor
          </div>
          <p class="account-field-hint" id="verify-code-hint">Masukkan 6 digit angka dari email Anda.</p>
          @error('code')<p class="account-field-error">{{ $message }}</p>@enderror
        </div>
        <button class="button account-submit" type="submit">Verifikasi</button>
      </form>

      <div class="account-divider">atau</div>

      <form class="account-form" method="post" action="{{ route('customer.verify.resend') }}" data-verify-resend data-resend-seconds="{{ (int) $resendSeconds }}">
        @csrf
        <button class="button account-guest" type="submit" data-resend-button @disabled((int) $resendSeconds > 0)>
          <span data-resend-label>@if ((int) $resendSeconds > 0) Kirim ulang dalam {{ (int) $resendSeconds }} detik @else Kirim ulang kode @endif</span>
        </button>
      </form>

      <details class="account-verify-change-email">
        <summary>Salah email? Ganti alamat email</summary>
        <form class="account-form" method="post" action="{{ route('customer.verify.email') }}">
          @csrf
          <div class="account-field">
            <label for="verify-email">Email baru</label>
            <input id="verify-email" name="email" type="email" value="{{ old('email') }}" required maxlength="254" inputmode="email" autocapitalize="none" spellcheck="false">
            @error('email')<p class="account-field-error">{{ $message }}</p>@enderror
          </div>
          <button class="button account-submit" type="submit">Kirim kode ke email baru</button>
        </form>
      </details>

      <p class="account-switch">Sudah punya kode lain? <a href="{{ route('customer.verify.show') }}">Muat ulang halaman</a></p>
    </div>
  </section>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
