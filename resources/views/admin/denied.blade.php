@extends('admin.layout')
@section('title','Akses terbatas')
@section('content')
<h1>Akses terbatas</h1>
<p class="admin-description">Halaman admin sesuai peran.</p>
<section class="admin-denied">
  <div class="admin-denied-icon"><img src="{{ asset('assets/1857f64e0538c303.svg') }}" alt=""></div>
  <h2>Kamu tidak memiliki akses</h2>
  <p>Hubungi penanggung jawab toko jika akses ini diperlukan.</p>
  @if(auth()->user()?->canManage('dashboard'))
    <a class="button primary" href="{{ route('admin.dashboard') }}">Kembali ke dashboard</a>
  @else
    <a class="button primary" href="{{ route('home') }}">Kembali ke website</a>
  @endif
</section>
@endsection
