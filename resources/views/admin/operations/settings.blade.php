@extends('admin.layout')
@section('title','Pengaturan')
@section('content')
<h1>Pengaturan</h1><p class="admin-description">Konfigurasi toko, pengiriman, pembayaran, dan akses admin.</p>
@include('admin.partials.settings-tabs')
<div class="admin-columns equal"><section class="admin-panel"><h2>Identitas toko</h2>
@forelse($branches as $branch)<div class="admin-content-row"><div><strong>{{ $branch->name }}</strong><small>{{ $branch->address }}</small><small>{{ $branch->opening_hours }} · {{ $branch->whatsapp }}</small></div><a href="{{ route('admin.branches.edit',$branch) }}">Edit</a></div>@empty<p class="empty">Belum ada cabang.</p>@endforelse
@if(auth()->user()->canManage('manage-branches'))<div class="admin-title-actions"><a class="button" href="{{ route('admin.branches.index') }}">Semua cabang</a><a class="button" href="{{ route('admin.branches.create') }}">Tambah cabang</a></div>@endif
</section>
<section class="admin-form"><h2>Bahasa &amp; preferensi</h2><label>Bahasa utama<input value="{{ config('app.locale') }}" readonly></label><label>Mata uang<input value="IDR" readonly></label><label>Zona waktu<input value="{{ config('app.timezone') }}" readonly></label><label class="check"><input type="checkbox" checked disabled> Checkout tanpa akun</label><p class="admin-note">Preferensi sistem mengikuti konfigurasi server. Perubahan checkout membutuhkan keputusan bisnis dan skema akun.</p></section></div>
@endsection
