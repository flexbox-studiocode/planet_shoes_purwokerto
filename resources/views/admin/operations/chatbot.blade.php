@extends('admin.layout')
@section('title','Chatbot AI')
@section('content')
<h1>Chatbot AI</h1><p class="admin-description">Konfigurasi asisten percakapan Planet Shoes. Kunci API disimpan terenkripsi dan tidak pernah dikirim ke browser.</p>
@include('admin.partials.settings-tabs')

@if (session('success'))
  <p class="admin-status ok">{{ session('success') }}</p>
@endif
@if ($errors->any())
  <div class="admin-status errors">
    <ul>
      @foreach ($errors->all() as $error)
        <li>{{ $error }}</li>
      @endforeach
    </ul>
  </div>
@endif

<div class="admin-columns equal">
  @foreach ($providers as $provider)
    @php($setting = $settings[$provider] ?? null)
    <section class="admin-form">
      <h2>{{ ucfirst($provider) }}</h2>
      <p class="admin-integration-status">
        <strong>Status</strong>
        <span class="admin-badge {{ $setting?->is_enabled ? 'yellow' : '' }}">{{ $setting?->is_enabled ? 'Aktif' : 'Nonaktif' }}</span>
        <span class="admin-badge {{ $setting?->encrypted_api_key ? 'yellow' : '' }}">{{ $setting?->encrypted_api_key ? 'Kunci tersimpan' : 'Tanpa kunci' }}</span>
      </p>

      <form method="post" action="{{ route('admin.settings.chatbot.update') }}">
        @csrf
        <input type="hidden" name="provider" value="{{ $provider }}">
        <label>Provider<input readonly value="{{ $provider }}"></label>
        <label>Kunci API baru
          <input type="password" name="api_key" autocomplete="new-password" placeholder="{{ $setting?->encrypted_api_key ? '•••••••• (tersimpan)' : 'Tempel kunci API' }}">
        </label>
        <p class="admin-note">Kunci dikirim hanya saat disimpan, lalu dienkripsi di server. Tidak pernah ditampilkan kembali.</p>
        <label class="check"><input type="checkbox" name="is_enabled" value="1" @checked($setting?->is_enabled)> Aktifkan provider ini</label>
        <button type="submit">Simpan</button>
      </form>

      <form method="post" action="{{ route('admin.settings.chatbot.test') }}">
        @csrf
        <input type="hidden" name="provider" value="{{ $provider }}">
        <button type="submit">Uji koneksi</button>
      </form>

      @if ($setting?->encrypted_api_key)
        <form method="post" action="{{ route('admin.settings.chatbot.delete') }}" onsubmit="return confirm('Hapus kunci API {{ $provider }}? Chatbot dengan provider ini akan nonaktif.')">
          @csrf
          <input type="hidden" name="provider" value="{{ $provider }}">
          <button type="submit" class="danger">Hapus kunci</button>
        </form>
      @endif
    </section>
  @endforeach
</div>

<p class="admin-note">Chatbot menjawab hanya berdasarkan data katalog Planet Shoes. Jika semua provider gagal, pengunjung mendapat pesan standar untuk menghubungi customer service.</p>
@endsection
