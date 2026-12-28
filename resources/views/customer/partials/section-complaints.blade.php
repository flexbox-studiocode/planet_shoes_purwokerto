<section class="account-panel" data-account-panel="pengaduan" aria-labelledby="heading-pengaduan" @if ($initialSection !== 'pengaduan') hidden @endif>
  <header class="account-panel-header">
    <h1 id="heading-pengaduan">Pengaduan saya</h1>
    <p>Buat pengaduan resmi—termasuk pengajuan retur atau refund—dan pantau balasan admin di sini atau via WhatsApp.</p>
  </header>

  <div class="account-complaint-list" data-complaint-list>
    @forelse ($complaints as $complaint)
      <article class="account-ticket-card">
        <div class="account-ticket-head">
          <p class="account-ticket-id">{{ $complaint->ticket_number }}</p>
          <span class="account-soft-badge">{{ $complaint->statusLabel() }}</span>
        </div>
        <p class="account-ticket-topic">{{ $complaint->categoryLabel() }}</p>
        <p class="account-ticket-message" style="white-space:pre-line;">{{ $complaint->subject }}</p>
        <p class="account-ticket-meta">
          Dibuat {{ $complaint->created_at?->locale('id')->translatedFormat('j F Y H:i') }}
          @if($complaint->order)
            · Pesanan {{ $complaint->order->order_number }}
          @endif
        </p>
        <div class="account-ticket-update-box">
          <strong>{{ $complaint->statusLabel() }}</strong>
          <p>
            @php
              $publicMessages = $complaint->messages->where('is_internal_note', false);
              $lastAdmin = $publicMessages->where('sender_type', 'admin')->last();
            @endphp
            {{ $lastAdmin ? \Illuminate\Support\Str::limit($lastAdmin->message, 140) : 'Menunggu tindak lanjut admin.' }}
          </p>
        </div>
        <div class="account-ticket-footer">
          <p>{{ $publicMessages->count() }} pesan</p>
          <button
            type="button"
            class="account-btn account-btn-outline account-btn-sm"
            data-ticket-open="{{ $complaint->id }}">Lihat detail</button>
        </div>
      </article>
    @empty
      <div class="account-card"><p>Belum ada pengaduan.</p></div>
    @endforelse
  </div>

  <form class="account-card" data-complaint-form data-store-url="{{ route('customer.complaints.store') }}" novalidate>
    <div class="account-card-header">
      <h2>Buat pengaduan baru</h2>
      <p>Jelaskan kendalamu agar admin dapat membantu dengan tepat.</p>
    </div>

    <div class="account-card-fields account-card-fields-compact">
      <div class="account-input-row">
        <div class="account-input-group">
          <label for="complaint-order">Nomor pesanan (opsional)</label>
          <select id="complaint-order" name="order_number">
            <option value="">Pilih pesanan terkait</option>
            @foreach ($orders as $order)
              <option value="{{ $order->order_number }}">{{ $order->order_number }} · {{ $order->order_status?->label() }}</option>
            @endforeach
          </select>
        </div>

        <div class="account-input-group">
          <label for="complaint-topic">Topik pengaduan</label>
          <select id="complaint-topic" name="category" required>
            <option value="">Pilih topik</option>
            @foreach (\App\Models\Complaint::CATEGORIES as $value => $label)
              <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
          </select>
        </div>
      </div>

      <div class="account-input-group">
        <label for="complaint-subject">Subjek</label>
        <input id="complaint-subject" name="subject" type="text" placeholder="Tulis ringkasan kendala" required>
      </div>

      <div class="account-input-group">
        <label for="complaint-message">Ceritakan kendalamu</label>
        <textarea id="complaint-message" name="message" rows="4" placeholder="Jelaskan kronologi, produk, dan bantuan yang kamu butuhkan." required></textarea>
      </div>

      <div class="account-attachment-row">
        <div>
          <p class="account-attachment-label">Lampiran (opsional)</p>
          <p class="account-attachment-hint">JPG, PNG, WEBP, atau PDF · Maks. 5 MB · maks. 3 file</p>
          <p class="account-attachment-file" data-attachment-name hidden></p>
        </div>
        <div class="account-attachment-actions">
          <input id="complaint-attachment" name="attachments[]" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" multiple class="sr-only" data-attachment-input>
          <button type="button" class="account-btn account-btn-outline account-btn-sm" data-attachment-trigger>Tambah file</button>
          <button type="button" class="account-btn account-btn-outline account-btn-sm" data-attachment-clear hidden>Hapus</button>
        </div>
      </div>
    </div>

    <div class="account-action-bar">
      <p>Pengaduan disimpan di server dan dipantau oleh admin toko. Kamu akan menerima balasan melalui email dan halaman ini.</p>
      <div class="account-action-buttons">
        <button type="submit" class="account-btn account-btn-primary account-btn-sm">Kirim pengaduan</button>
      </div>
    </div>
  </form>

  <p class="account-footnote">Pengajuan retur atau refund diproses manual oleh admin. Butuh respons cepat? Hubungi juga WhatsApp resmi toko: <a href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer">wa.me/628981103354</a>.</p>

  @foreach ($complaints as $complaint)
    <dialog class="account-ticket-dialog" data-ticket-detail-dialog="{{ $complaint->id }}" aria-labelledby="ticket-dialog-title-{{ $complaint->id }}">
      <div class="account-ticket-dialog-body">
        <div class="account-ticket-dialog-head">
          <div>
            <p class="account-gift-eyebrow">{{ $complaint->ticket_number }}</p>
            <h2 id="ticket-dialog-title-{{ $complaint->id }}">{{ $complaint->subject }}</h2>
          </div>
          <span class="account-soft-badge">{{ $complaint->statusLabel() }}</span>
        </div>
        <p class="account-ticket-dialog-topic">
          {{ $complaint->categoryLabel() }}
          @if($complaint->order)
            · Pesanan {{ $complaint->order->order_number }}
          @endif
        </p>

        <div class="account-ticket-thread" style="display:grid;gap:12px;margin:14px 0;">
          @foreach ($complaint->messages->where('is_internal_note', false) as $message)
            <article style="border:1px solid #e5e5e2;padding:12px;background:{{ $message->sender_type === 'admin' ? '#f4f4f2' : '#fff' }};">
              <p style="margin:0 0 6px;font-size:12px;color:#777;">
                <strong>{{ $message->sender_type === 'admin' ? 'Admin' : 'Kamu' }}</strong>
                · {{ $message->created_at?->locale('id')->translatedFormat('j F Y H:i') }}
              </p>
              <p style="margin:0;white-space:pre-line;">{{ $message->message }}</p>
              @if ($message->attachments->isNotEmpty())
                <p style="margin:10px 0 0;font-size:12px;">
                  Lampiran:
                  @foreach ($message->attachments as $attachment)
                    <a href="{{ route('customer.complaints.attachment', [$complaint, $attachment]) }}" target="_blank" rel="noopener">{{ $attachment->original_filename }}</a>@if(!$loop->last), @endif
                  @endforeach
                </p>
              @endif
            </article>
          @endforeach
        </div>

        @if ($complaint->customerCanReply())
          <form method="post" action="{{ route('customer.complaints.reply', $complaint) }}" data-ticket-reply-form style="display:grid;gap:8px;">
            @csrf
            <label for="ticket-reply-{{ $complaint->id }}" style="font-size:12px;">Balas pengaduan ini</label>
            <textarea id="ticket-reply-{{ $complaint->id }}" name="message" rows="3" required placeholder="Tulis balasan untuk admin"></textarea>
            <div>
              <input id="ticket-reply-file-{{ $complaint->id }}" name="attachments[]" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" multiple class="sr-only">
              <button type="button" class="account-btn account-btn-outline account-btn-sm" onclick="document.getElementById('ticket-reply-file-{{ $complaint->id }}').click()">Tambah file</button>
              <p class="account-attachment-file" id="ticket-reply-file-name-{{ $complaint->id }}" style="font-size:12px;color:#777;"></p>
            </div>
            <button type="submit" class="account-btn account-btn-primary account-btn-sm">Kirim balasan</button>
          </form>
        @else
          <p class="account-ticket-dialog-meta">Tiket ini sudah selesai. Buat pengaduan baru jika masih ada kendala.</p>
        @endif

        <div class="account-ticket-dialog-actions">
          <button type="button" class="account-btn account-btn-primary account-btn-sm" data-ticket-dialog-close>Tutup</button>
        </div>
      </div>
    </dialog>
  @endforeach
</section>
