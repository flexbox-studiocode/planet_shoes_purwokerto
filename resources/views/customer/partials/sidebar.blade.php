@php
  $navItems = [
    ['key' => 'profil', 'label' => 'Profil saya', 'icon' => 'e70d5fd012007fa8.svg'],
    ['key' => 'pesanan', 'label' => 'Pesanan saya', 'icon' => 'd8afb3b78adaf270.svg'],
    ['key' => 'alamat', 'label' => 'Alamat tersimpan', 'icon' => 'ac9df774a1c4a52c.svg'],
    ['key' => 'member', 'label' => 'Member saya', 'icon' => 'e70d5fd012007fa8.svg'],
    ['key' => 'pengaduan', 'label' => 'Pengaduan saya', 'icon' => '5e0662d3d8d412a3.svg'],
    ['key' => 'pengaturan', 'label' => 'Pengaturan', 'icon' => '7607a0e06bdac3a0.svg'],
    ['key' => 'keluar', 'label' => 'Keluar', 'icon' => 'cfa96400cb7b6755.svg'],
  ];
  $helpCopy = in_array($initialSection, ['member', 'hadiah'], true)
    ? 'Hubungi admin untuk pertanyaan seputar benefit member.'
    : 'Hubungi admin untuk bantuan seputar akun dan data pribadimu.';
@endphp
@php
  $sidebarIsMember = $customer->isMember();
  $sidebarInitials = mb_strtoupper(collect(preg_split('/\s+/', trim($customer->name)))->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('')) ?: 'PS';
@endphp
<aside class="account-hub-sidebar" aria-label="Navigasi akun">
  <div class="account-hub-identity{{ $sidebarIsMember ? ' is-clean-member' : '' }}">
    @if ($sidebarIsMember)
      <div class="account-hub-member-row">
        <span class="phase-four-account-avatar" aria-hidden="true">{{ $sidebarInitials }}</span>
        <div>
          <div class="account-hub-name-row">
            <p class="account-hub-name">{{ $customer->name }}</p>
            @include('partials.member-crown-mark', ['size' => 17, 'label' => 'Member Aktif'])
          </div>
          <p class="account-hub-member-sub">Member Aktif · {{ $memberCode ?? '#'.$customer->id }}</p>
        </div>
      </div>
      <p class="account-hub-email" title="{{ $customer->email }}">{{ $customer->email }}</p>
      <div class="account-hub-points-strip">
        <span>Saldo Poin</span>
        <strong>{{ number_format((int) $customer->membership_points, 0, ',', '.') }} Poin</strong>
      </div>
    @else
      <span class="phase-four-account-avatar" aria-hidden="true">{{ $sidebarInitials }}</span>
      <p class="account-hub-eyebrow">AKUN REGULER</p>
      <p class="account-hub-name">{{ $customer->name }}</p>
      <p class="account-hub-email" title="{{ $customer->email }}">{{ $customer->email }}</p>
    @endif
  </div>

  <nav class="account-hub-nav" aria-label="Menu akun">
    @foreach ($navItems as $item)
      @php
        $isActive = $item['key'] === $initialSection || ($initialSection === 'hadiah' && $item['key'] === 'member');
      @endphp
      <a
        href="#{{ $item['key'] }}"
        class="account-nav-item"
        data-account-nav="{{ $item['key'] }}"
        @if ($isActive) aria-current="page" @endif
      >
        <img src="{{ asset('assets/'.$item['icon']) }}" alt="" width="22" height="22">
        <span>{{ $item['label'] }}</span>
        @if ($item['key'] === 'member' && $sidebarIsMember)
          <span class="account-nav-member-mark">@include('partials.member-crown-mark', ['size' => 15, 'decorative' => true])</span>
        @endif
      </a>
    @endforeach
  </nav>

  <div class="account-help-box">
    <p class="account-help-title">Butuh bantuan?</p>
    <p class="account-help-copy" data-account-help-copy>{{ $helpCopy }}</p>
    <a class="account-help-link" href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">Hubungi admin</a>
  </div>
</aside>
