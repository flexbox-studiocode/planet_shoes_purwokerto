@extends('admin.layout')
@section('title','Detail pengaduan')
@section('content')
@php
  $customerPhone = $complaint->order?->recipient_phone ?: $complaint->customer?->phone;
  $whatsappReplyUrl = $complaint->customerWhatsAppUrl();
@endphp
<div class="admin-title-row">
  <div>
    <h1>{{ $complaint->ticket_number }}</h1>
    <p class="admin-description">{{ $complaint->subject }} · {{ $complaint->categoryLabel() }}</p>
  </div>
  <div class="admin-actions">
    @if($whatsappReplyUrl)
      <a class="button complaint-wa-button" href="{{ $whatsappReplyUrl }}" target="_blank" rel="noopener noreferrer">Hubungi via WhatsApp ↗</a>
    @endif
    <a class="button" href="{{ route('admin.complaints.index') }}">Kembali</a>
  </div>
</div>

@if(session('success'))
  <p class="admin-note">{{ session('success') }}</p>
@endif
@if(session('error'))
  <p class="admin-note warning">{{ session('error') }}</p>
@endif

<div class="admin-columns complaint-editor-layout">
  <div class="complaint-main">
    <section class="admin-form complaint-conversation">
      <div class="complaint-section-heading">
        <h2>Percakapan</h2>
        <span class="{{ \App\Support\StatusPresentation::adminComplaintStatusBadge($complaint->status) }}">{{ $complaint->statusLabel() }}</span>
      </div>

      <div class="complaint-thread" role="log" aria-label="Riwayat percakapan pengaduan">
        @forelse($complaint->messages as $message)
          @php $isInternal = (bool) $message->is_internal_note; @endphp
          <article class="complaint-message {{ $isInternal ? 'is-internal' : ($message->sender_type === 'admin' ? 'is-admin' : 'is-customer') }}">
            <header class="complaint-message-meta">
              <strong>{{ $message->sender_type === 'admin' ? 'Admin' : 'Pelanggan' }}</strong>
              @if($isInternal)
                <span class="admin-badge yellow">Catatan internal · tidak dikirim ke pelanggan</span>
              @endif
              <time datetime="{{ $message->created_at?->toIso8601String() }}">{{ $message->created_at?->format('d M Y H:i') }} WIB</time>
            </header>
            <p class="complaint-message-body">{{ $message->message }}</p>
            @if($message->attachments->isNotEmpty())
              <div class="complaint-attachments">
                <strong>Lampiran:</strong>
                @foreach($message->attachments as $attachment)
                  <a href="{{ route('admin.complaints.attachment', [$complaint, $attachment]) }}" target="_blank" rel="noopener">{{ $attachment->original_filename }}</a>
                @endforeach
              </div>
            @endif
          </article>
        @empty
          <p class="empty">Belum ada pesan.</p>
        @endforelse
      </div>

      <form class="complaint-reply-form" method="post" action="{{ route('admin.complaints.reply', $complaint) }}" enctype="multipart/form-data">
        @csrf
        <label>Balasan untuk pelanggan / catatan internal
          <textarea name="message" rows="4" required placeholder="Tulis balasan untuk pelanggan atau catatan internal...">{{ old('message') }}</textarea>
        </label>
        <label class="check">
          <input type="checkbox" name="is_internal_note" value="1" @checked(old('is_internal_note'))>
          Catatan internal (tidak dikirim ke pelanggan)
        </label>
        <label>Lampiran (opsional, maks. 3 file · JPG/PNG/WEBP/PDF · 5 MB)
          <input type="file" name="attachments[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf">
        </label>
        <label>Perbarui status setelah kirim (opsional)
          <select name="status">
            <option value="">— Tidak berubah —</option>
            @foreach(\App\Models\Complaint::STATUSES as $value => $label)
              <option value="{{ $value }}" @selected(old('status') === $value)>{{ $label }}</option>
            @endforeach
          </select>
        </label>
        <div class="admin-form-actions">
          <button type="submit" class="button primary">Kirim</button>
          @if($whatsappReplyUrl)
            <a class="button complaint-wa-button" href="{{ $whatsappReplyUrl }}" target="_blank" rel="noopener noreferrer">Balas via WhatsApp ↗</a>
          @endif
        </div>
        @unless($whatsappReplyUrl)
          <p class="admin-note">Nomor WhatsApp pelanggan belum tercatat pada akun atau pesanan.</p>
        @endunless
      </form>
    </section>
  </div>

  <aside class="complaint-sidebar">
    <section class="admin-panel complaint-customer-card">
      <h2>Informasi Pelanggan</h2>
      <dl class="admin-totals">
        <div><dt>Nama</dt><dd>{{ $complaint->customer?->name ?? '—' }}</dd></div>
        <div><dt>Email</dt><dd>{{ $complaint->customer?->email ?? '—' }}</dd></div>
        <div><dt>WhatsApp / telepon</dt><dd>{{ $customerPhone ?: 'Belum ada nomor' }}</dd></div>
        <div><dt>Masuk</dt><dd>{{ $complaint->created_at?->format('d M Y H:i') ?? '—' }} WIB</dd></div>
        <div><dt>Kategori</dt><dd>{{ $complaint->categoryLabel() }}</dd></div>
        <div><dt>Pesanan terkait</dt><dd>@if($complaint->order)<a href="{{ route('admin.orders.show', $complaint->order) }}">{{ $complaint->order->order_number }}</a>@else Tanpa pesanan @endif</dd></div>
        <div><dt>Prioritas</dt><dd><span class="{{ \App\Support\StatusPresentation::adminComplaintPriorityBadge($complaint->priority) }}">{{ $complaint->priorityLabel() }}</span></dd></div>
        <div><dt>Penanggung jawab</dt><dd>{{ $complaint->assignee?->name ?? 'Belum ditugaskan' }}</dd></div>
        @if($complaint->last_whatsapp_contact_at)
          <div><dt>Kontak WA terakhir</dt><dd>{{ $complaint->last_whatsapp_contact_at->format('d M Y H:i') }} WIB</dd></div>
        @endif
      </dl>
      @if($whatsappReplyUrl)
        <div class="admin-form-actions">
          <a class="button primary complaint-wa-button" href="{{ $whatsappReplyUrl }}" target="_blank" rel="noopener noreferrer">Balas via WhatsApp ↗</a>
        </div>
        <p class="admin-note">Membuka WhatsApp, bukan mengirim pesan otomatis. Admin tetap perlu menekan kirim di aplikasi WhatsApp.</p>
      @else
        <p class="admin-note">Nomor WhatsApp pelanggan belum tercatat pada akun atau pesanan.</p>
      @endif
    </section>

    <section class="admin-panel complaint-management-card">
      <div class="complaint-section-heading">
        <h2>Pengelolaan Tiket</h2>
        <span class="{{ \App\Support\StatusPresentation::adminComplaintStatusBadge($complaint->status) }}">{{ $complaint->statusLabel() }}</span>
      </div>
      <form method="post" action="{{ route('admin.complaints.update', $complaint) }}">
        @csrf
        <label>Status
          <select name="status">
            @foreach(\App\Models\Complaint::STATUSES as $value => $label)
              <option value="{{ $value }}" @selected($complaint->status === $value)>{{ $label }}</option>
            @endforeach
          </select>
        </label>
        <label>Prioritas
          <select name="priority">
            @foreach(\App\Models\Complaint::PRIORITIES as $value => $label)
              <option value="{{ $value }}" @selected($complaint->priority === $value)>{{ $label }}</option>
            @endforeach
          </select>
        </label>
        <label>Penanggung jawab
          <select name="assigned_to">
            <option value="">Belum ditugaskan</option>
            @foreach($supportUsers as $user)
              <option value="{{ $user->id }}" @selected((string) $complaint->assigned_to === (string) $user->id)>{{ $user->name }} ({{ $user->roleLabel() }})</option>
            @endforeach
          </select>
        </label>
        <label>Kategori<input readonly value="{{ $complaint->categoryLabel() }}"></label>
        <label>Pesanan terkait<input readonly value="{{ $complaint->order?->order_number ?? 'Tanpa pesanan' }}"></label>
        <label>Catatan konsultasi WhatsApp (manual, tidak otomatis tersinkronisasi)
          <textarea name="whatsapp_consultation_notes" rows="3" placeholder="Catat ringkasan tindak lanjut lewat WhatsApp CS.">{{ old('whatsapp_consultation_notes', $complaint->whatsapp_consultation_notes) }}</textarea>
        </label>
        @if($complaint->closed_at)
          <label>Ditutup<input readonly value="{{ $complaint->closed_at->format('d M Y H:i') }}"></label>
        @endif
        <div class="admin-form-actions">
          <button type="submit" class="button primary">Simpan perubahan</button>
        </div>
      </form>
    </section>
  </aside>
</div>
@endsection
