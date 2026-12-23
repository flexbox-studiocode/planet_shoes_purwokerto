@extends('admin.layout')
@section('title', 'Transkrip Percakapan AI')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>{{ $conversation->title ?: 'Percakapan #'.$conversation->id }}</h1>
    <p class="admin-description">
      {{ $conversation->visitorDisplayName() }}
      @if($conversation->customer?->email)
        · {{ $conversation->customer->email }}
      @endif
      · {{ $conversation->provider ? \App\Models\ChatbotSetting::providerLabel($conversation->provider) : 'Provider tidak tercatat' }}
      · {{ $conversation->message_count }} pesan
    </p>
  </div>
  <div class="admin-title-actions">
    <a class="button" href="{{ route('admin.ai.conversations.index') }}">Kembali</a>
    <form method="post" action="{{ route('admin.ai.conversations.destroy', $conversation) }}"
          data-admin-confirm
          data-confirm-title="Hapus percakapan AI?"
          data-confirm-message="Seluruh pesan pada percakapan ini akan dihapus permanen."
          data-confirm-label="Ya, Hapus">
      @csrf
      @method('DELETE')
      <button type="submit" class="button admin-ai-danger">Hapus percakapan</button>
    </form>
  </div>
</div>

<section class="admin-panel">
  <h2>Transkrip Pesan</h2>
  <ol class="admin-ai-transcript">
    @forelse($conversation->messages as $message)
      <li class="admin-ai-msg is-{{ $message->role }}">
        <header>
          <strong>{{ $message->role === 'assistant' ? 'Planet AI' : ($message->role === 'system' ? 'Sistem' : $conversation->visitorDisplayName()) }}</strong>
          <small>
            {{ $message->created_at ? \Illuminate\Support\Carbon::parse($message->created_at)->translatedFormat('d M Y, H.i') : '' }}
            @if(!empty($message->metadata['provider']))
              · {{ \App\Models\ChatbotSetting::providerLabel($message->metadata['provider']) }}
            @endif
          </small>
        </header>
        <p>{{ $message->content }}</p>
      </li>
    @empty
      <li class="empty">Belum ada pesan di sesi ini.</li>
    @endforelse
  </ol>
</section>
@endsection
