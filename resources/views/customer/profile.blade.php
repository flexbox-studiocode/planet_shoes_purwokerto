<!doctype html>
<html lang="id">
<head>@include('partials.head')</head>
<body class="antialiased account-page" data-page="profile">
@include('partials.header')
<main id="main" class="account-layout account-layout-single">
  <section class="account-content account-content-wide">
    <h1>Akun saya</h1>
    <p class="account-intro">Halo, {{ $customer->name }}. Kelola data akun dan pesananmu di sini.</p>

    @if (session('success'))
      <p class="account-status" role="status">{{ session('success') }}</p>
    @endif

    @if ($errors->any())
      <div class="account-status account-errors" role="alert">
        <ul>
          @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
          @endforeach
        </ul>
      </div>
    @endif

    <form class="account-form" method="post" action="{{ route('customer.profile.update') }}">
      @csrf
      @method('PUT')
      <div class="account-field">
        <label for="profile-name">Nama</label>
        <input id="profile-name" name="name" type="text" value="{{ old('name', $customer->name) }}" required>
      </div>
      <div class="account-field">
        <label for="profile-email">Email</label>
        <input id="profile-email" name="email" type="email" value="{{ old('email', $customer->email) }}" required>
      </div>
      <div class="account-field">
        <label for="profile-phone">Telepon</label>
        <input id="profile-phone" name="phone" type="tel" value="{{ old('phone', $customer->phone) }}">
      </div>
      <button class="button account-submit" type="submit">Simpan profil</button>
    </form>

    <h2 class="account-section-title">Pesanan</h2>
    <ul class="account-orders">
      @forelse ($customer->orders as $order)
        <li>
          <a href="{{ route('order.status', $order) }}">{{ $order->order_number }}</a>
          — {{ $order->order_status->label() }} · Rp {{ number_format((float) $order->grand_total, 0, ',', '.') }}
        </li>
      @empty
        <li>Belum ada pesanan.</li>
      @endforelse
    </ul>

    <form class="account-logout" method="post" action="{{ route('customer.logout') }}">
      @csrf
      <button class="button outline-button" type="submit">Keluar</button>
    </form>
  </section>
</main>
@include('partials.footer')
@include('partials.dialogs')
</body>
</html>
