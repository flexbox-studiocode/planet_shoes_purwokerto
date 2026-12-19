@php
  $memberCode = 'PS-M'.str_pad((string) $customer->id, 4, '0', STR_PAD_LEFT);
  $giftCode = 'HDH-'.str_pad((string) $customer->id, 4, '0', STR_PAD_LEFT).'-1226';
  $isMember = $customer->isMember();
  $joinedSource = $customer->membership_starts_at ?? $customer->created_at;
  $joinedDate = $joinedSource ? $joinedSource->locale('id')->translatedFormat('j F Y') : '—';
  $orders = $customer->orders
    ->loadMissing('items.variant.product.images')
    ->sortByDesc(fn ($order) => $order->placed_at ?? $order->created_at)
    ->values();
  $initialSection = $errors->hasAny(['current_password', 'password']) ? 'pengaturan' : 'profil';
  $sectionBreadcrumbs = [
    'profil' => 'Profil saya',
    'pesanan' => 'Pesanan saya',
    'alamat' => 'Alamat tersimpan',
    'member' => 'Member saya',
    'hadiah' => 'Member saya / Detail hadiah',
    'pengaduan' => 'Pengaduan saya',
    'pengaturan' => 'Pengaturan akun',
    'keluar' => 'Keluar akun',
  ];
@endphp
<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page" data-page="profile">
@include('partials.header')
<main
  id="main"
  class="account-hub"
  data-account-hub
  data-customer-id="{{ $customer->id }}"
  data-customer-name="{{ $customer->name }}"
  data-customer-email="{{ $customer->email }}"
  data-customer-phone="{{ $customer->phone ?? '' }}"
  data-initial-section="{{ $initialSection }}"
>
  <nav class="account-hub-breadcrumb" aria-label="Breadcrumb">
    <a href="{{ route('home') }}">Beranda</a>
    <span aria-hidden="true">/</span>
    <a href="#profil" data-account-nav="profil">Akun</a>
    <span aria-hidden="true">/</span>
    <span data-breadcrumb-trail>{{ $sectionBreadcrumbs[$initialSection] ?? 'Profil saya' }}</span>
  </nav>

  <div class="account-hub-grid">
    @include('customer.partials.sidebar')

    <div class="account-hub-content">
      @if (session('success'))
        <div class="account-status account-hub-alert" role="status">{{ session('success') }}</div>
      @endif

      @if ($errors->any())
        <div class="account-status account-errors account-hub-alert" role="alert">
          <ul>
            @foreach ($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      <div class="account-status account-hub-alert" data-account-feedback role="status" aria-live="polite" hidden></div>

      @include('customer.partials.section-profile')
      @include('customer.partials.section-orders')
      @include('customer.partials.section-addresses')
      @include('customer.partials.section-member')
      @include('customer.partials.section-member-gift')
      @include('customer.partials.section-complaints')
      @include('customer.partials.section-settings')
      @include('customer.partials.section-logout')
    </div>
  </div>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
