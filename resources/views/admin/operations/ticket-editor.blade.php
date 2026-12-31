@extends('admin.layout')
@section('title','Detail pengaduan')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>{{ $complaint->ticket_number }}</h1>
    <p class="admin-description">{{ $complaint->subject }} · {{ $complaint->categoryLabel() }}</p>
  </div>
  <a class="button" href="{{ route('admin.complaints.index') }}">Kembali</a>
</div>

@if(session('success'))
  <p class="admin-note">{{ session('success') }}</p>
@endif
@if(session('error'))
  <p class="admin-note warning">{{ session('error') }}</p>
@endif

<div class="admin-columns equal">
  <section class="admin-form">
    <h2>Percakapan</h2>
    @php
      $customerPhone = $complaint->order?->recipient_phone ?: $complaint->customer?->phone;
      $whatsappReplyUrl = $complaint->customerWhatsAppUrl();
    @endphp
    <p class="admin-note">
      Pelanggan: <strong>{{ $complaint->customer?->name }}</strong> ({{ $complaint->customer?->email }})@if($customerPhone) · WA/Telp {{ $customerPhone }}@endif
      · Masuk {{ $complaint->created_at?->format('d M Y H:i') }}
      @if($complaint->order)
        · Pesanan {{ $complaint->order->order_number }}
      @endif
    </p>

    <div class="admin-thread" style="display:grid;gap:14px;margin-bottom:18px;">
      @forelse($complaint->messages as $message)
        <article style="border:1px solid var(--line);padding:14px;background:{{ $message->is_internal_note ? '#fff7bf' : '#fff' }};">
          <p style="margin:0 0 6px;font-size:11px;color:#777;">
            <strong>{{ $message->sender_type === 'admin' ? 'Admin' : 'Pelanggan' }}</strong>
            @if($message->is_internal_note)
              · <span class="admin-badge yellow">Catatan internal</span>
            @endif
            · {{ $message->created_at?->format('d M Y H:i') }}
          </p>
          <p style="margin:0;white-space:pre-line;">{{ $message->message }}</p>
          @if($message->attachments->isNotEmpty())
            <p style="margin:10px 0 0;font-size:12px;">
              Lampiran:
              @foreach($message->attachments as $attachment)
                <a href="{{ route('admin.complaints.attachment', [$complaint, $attachment]) }}">{{ $attachment->original_filename }}</a>@if(!$loop->last), @endif
              @endforeach
            </p>
          @endif
        </article>
      @empty
        <p class="empty">Belum ada pesan.</p>
      @endforelse
    </div>

    <form method="post" action="{{ route('admin.complaints.reply', $complaint) }}" enctype="multipart/form-data">
      @csrf
      <label>Balasan untuk pelanggan / catatan internal
        <textarea name="message" rows="4" required>{{ old('message') }}</textarea>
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
        <button type="submit" class="button">Kirim</button>
        @if($whatsappReplyUrl)
          <a class="button" href="{{ $whatsappReplyUrl }}" target="_blank" rel="noopener noreferrer" style="background:#15803d;border-color:#15803d;color:#fff;">Balas via WhatsApp ↗</a>
        @endif
      </div>
      @unless($whatsappReplyUrl)
        <p class="admin-note">Nomor WhatsApp pelanggan belum tercatat pada akun atau pesanan.</p>
      @endunless
    </form>
  </section>

  <section class="admin-form">
    <h2>Pengelolaan tiket</h2>
    <p class="admin-integration-status">
      <strong>Status saat ini</strong>
      <span class="admin-badge {{ in_array($complaint->status, ['resolved','closed']) ? 'green' : ($complaint->status === 'waiting_customer' ? 'yellow' : 'red') }}">{{ $complaint->statusLabel() }}</span>
    </p>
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
      @if($complaint->last_whatsapp_contact_at)
        <p class="admin-note">Kontak WA terakhir dicatat: {{ $complaint->last_whatsapp_contact_at->format('d M Y H:i') }} WIB</p>
      @endif
      @if($complaint->closed_at)
        <label>Ditutup<input readonly value="{{ $complaint->closed_at->format('d M Y H:i') }}"></label>
      @endif
      <div class="admin-form-actions">
        <button type="submit" class="button">Simpan perubahan</button>
      </div>
    </form>
  </section>
</div>
@endsection
