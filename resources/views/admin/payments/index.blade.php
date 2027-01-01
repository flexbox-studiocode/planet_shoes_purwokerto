@extends('admin.layout')
@section('title','Pembayaran')
@section('content')
<div class="admin-title-row">
  <div>
    <h1>Pembayaran</h1>
    <p class="admin-description">Pantau transaksi manual (QRIS &amp; rekening pusat), bukti pembayaran beserta histori lengkap, serta rekonsiliasi sistem.</p>
  </div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
    @if(auth()->user()->canManage('manage-settings'))
      <a class="button" href="{{ route('admin.payment-methods.index') }}">Kelola QRIS &amp; Rekening</a>
    @endif
    <a class="button" href="{{ route('admin.reports.index') }}">Laporan pembayaran</a>
  </div>
</div>

<div class="admin-cards">
  @foreach([
    'under_review' => 'Menunggu verifikasi',
    'pending' => 'Belum bayar',
    'paid' => 'Pembayaran berhasil',
    'rejected' => 'Ditolak',
    'expired' => 'Kedaluwarsa',
  ] as $key => $label)
    <article>
      <h2>{{ $label }}</h2>
      <p>{{ $totals->get($key)?->total ?? 0 }}</p>
      <small>Rp{{ number_format((float)($totals->get($key)?->amount ?? 0), 0, ',', '.') }}</small>
    </article>
  @endforeach
</div>

<section class="admin-list">
  <form method="get" class="admin-filters">
    <input aria-label="Cari referensi, pesanan, atau pelanggan" name="q" type="search" value="{{ request('q') }}" placeholder="Cari referensi, nomor pesanan, atau pelanggan...">
    <label>Dari tanggal<input aria-label="Dari tanggal" type="date" name="from_date" value="{{ request('from_date') }}"></label>
    <label>Sampai tanggal<input aria-label="Sampai tanggal" type="date" name="to_date" value="{{ request('to_date') }}"></label>
    <select aria-label="Provider" name="provider">
      <option value="">Semua provider</option>
      @foreach(['manual','doit','mock'] as $p)
        <option value="{{ $p }}" @selected(request('provider')===$p)>{{ $p }}</option>
      @endforeach
    </select>
    <select aria-label="Metode" name="method">
      <option value="">Semua metode</option>
      @foreach(['manual_qris'=>'QRIS','manual_bca'=>'BCA','manual_bni'=>'BNI','manual_bri_1'=>'BRI 1','manual_bri_2'=>'BRI 2','manual'=>'Manual (legacy)','doit_qris'=>'DOIT QRIS'] as $code=>$label)
        <option value="{{ $code }}" @selected(request('method')===$code)>{{ $label }}</option>
      @endforeach
    </select>
    <select aria-label="Status pembayaran" name="status">
      <option value="">Semua status</option>
      @foreach([
        'pending' => 'Menunggu pembayaran',
        'under_review' => 'Menunggu verifikasi',
        'paid' => 'Pembayaran disetujui',
        'rejected' => 'Pembayaran ditolak',
        'expired' => 'Kedaluwarsa',
        'refunded' => 'Dikembalikan',
        'cancelled' => 'Dibatalkan',
        'failed' => 'Gagal',
      ] as $statusVal => $statusLabel)
        <option value="{{ $statusVal }}" @selected(request('status')===$statusVal)>{{ $statusLabel }}</option>
      @endforeach
    </select>
    <button class="button">Filter</button>
  </form>

  <div class="admin-table-scroll">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Referensi</th>
          <th>Pesanan &amp; Cabang</th>
          <th>Metode</th>
          <th>Nominal</th>
          <th>Status</th>
          <th>Bukti &amp; Histori</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
      @forelse($payments as $payment)
        @php
          $snapshot = $payment->method_snapshot ?? [];
          $methodLabel = $snapshot['name'] ?? $payment->method;
        @endphp
        <tr>
          <td>
            {{ $payment->provider_reference ?? '—' }}
            @if($payment->late_payment_flag)
              <small style="display:block;color:#b45309;font-weight:600;">Pembayaran terlambat</small>
            @endif
          </td>
          <td>
            <a href="{{ route('admin.orders.show', $payment->order) }}">{{ $payment->order?->order_number }}</a>
            @if($payment->order?->recipient_name)<small style="display:block;"><strong>{{ $payment->order->recipient_name }}</strong></small>@endif
            @if($payment->order?->customer?->name)<small style="display:block;">Akun: {{ $payment->order->customer->name }}</small>@endif
            @if($payment->branch)<small style="display:block;">{{ $payment->branch->name }}</small>@endif
          </td>
          <td>
            <strong>{{ $methodLabel }}</strong>
            @if(!empty($snapshot['account_number']))
              <small style="display:block;">{{ $snapshot['account_number'] }} · {{ $snapshot['account_holder'] ?? 'Reno Satriyo Pambudi' }}</small>
            @elseif(!empty($snapshot['nmid']))
              <small style="display:block;">NMID: {{ $snapshot['nmid'] }}</small>
            @endif
            <small style="display:block;">{{ $payment->provider === 'doit' ? 'legacy DOIT.id' : $payment->provider }}</small>
          </td>
          <td>Rp{{ number_format((float)$payment->amount, 0, ',', '.') }}</td>
          <td>
            <span class="{{ \App\Support\StatusPresentation::adminPaymentBadge($payment->status) }}">{{ $payment->status->label() }}</span>
            @if($payment->rejection_reason)
              <small style="display:block;color:#b91c1c;">Alasan: {{ $payment->rejection_reason }}</small>
            @endif
            @if($payment->reconciled_at)
              <small style="display:block;">Rekonsiliasi: {{ $payment->reconciliation_note }}</small>
            @endif
          </td>
          <td>
            @if($payment->proofs->isNotEmpty())
              <ul style="margin:0;padding-left:1rem;font-size:.82rem;">
                @foreach($payment->proofs as $proof)
                  <li>
                    @if(in_array($proof->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true))
                      <button type="button" class="payment-proof-thumb" data-proof-preview="{{ route('admin.payments.proofs.preview', [$payment, $proof]) }}" data-proof-name="{{ $proof->original_filename }}" data-proof-time="{{ $proof->created_at?->format('d M Y · H:i') }} WIB" aria-label="Perbesar {{ $proof->original_filename }}">
                        <img src="{{ route('admin.payments.proofs.preview', [$payment, $proof]) }}" alt="Bukti {{ $payment->order?->order_number }}" loading="lazy">
                      </button>
                    @endif
                    <a href="{{ route('admin.payments.proofs.show', [$payment, $proof]) }}">{{ $proof->original_filename }}</a>
                    — <strong>{{ $proof->statusLabel() }}</strong>
                    <small>({{ $proof->created_at?->format('d/m H:i') }})</small>
                    @if($proof->payer_whatsapp)
                      <small style="display:block;">WA pembayar: {{ $proof->payer_whatsapp }}</small>
                      @if($proof->payerWhatsAppUrl())
                        <a class="text-button" href="{{ $proof->payerWhatsAppUrl() }}" target="_blank" rel="noopener noreferrer">Hubungi via WhatsApp</a>
                      @endif
                    @endif
                    @if($proof->rejection_reason)<small style="color:#b91c1c;">· {{ $proof->rejection_reason }}</small>@endif
                  </li>
                @endforeach
              </ul>
            @elseif($payment->proof_path)
              <a href="{{ route('admin.payments.proof', $payment) }}">Unduh bukti</a>
            @elseif($payment->provider==='manual')
              <small>Belum ada bukti</small>
            @elseif($payment->provider==='mock')
              <small>Pengujian lokal</small>
            @elseif($payment->status->value==='paid' && $payment->notifications->contains(fn($n)=>$n->processing_status==='processed'))
              <small>Notifikasi terverifikasi</small>
            @else
              <small>Belum terverifikasi</small>
            @endif
          </td>
          <td>
            <a class="text-button" href="{{ route('admin.payments.show', $payment) }}">Detail</a>
            @if(auth()->user()->canManage('manage-payments') && $payment->provider === 'doit' && $payment->status->value !== 'paid')
              <form method="post" action="{{ route('admin.payments.reconcile', $payment) }}" style="display:inline">
                @csrf
                <button class="text-button" title="Cek status ke DOIT.id">Cek status</button>
              </form>
            @endif

            @if(auth()->user()->canManage('manage-payments') && $payment->provider === 'manual' && in_array($payment->status->value, ['pending', 'under_review'], true) && $payment->proof_path)
              <details>
                <summary>Periksa bukti</summary>
                <form method="post" action="{{ route('admin.payments.approve', $payment) }}" data-confirm="Setujui bukti transfer yang telah diperiksa?" data-confirm-message="Pembayaran akan ditandai lunas dan reservasi stok akan dikomit satu kali." data-confirm-label="Ya, Setujui" style="margin:.5rem 0;">
                  @csrf
                  <button class="button primary">Setujui Pembayaran</button>
                </form>
                <form method="post" action="{{ route('admin.payments.reject', $payment) }}">
                  @csrf
                  <label>Alasan tolak
                    <input name="reason" required maxlength="500" placeholder="Contoh: nominal tidak sesuai">
                  </label>
                  <button class="button">Tolak Pembayaran</button>
                </form>
              </details>
            @endif

            @if(auth()->user()->canManage('manage-payments') && $payment->provider === 'manual' && in_array($payment->status->value, ['expired', 'cancelled'], true))
              <details>
                <summary>Rekonsiliasi manual</summary>
                <form method="post" action="{{ route('admin.payments.reconcile-manual', $payment) }}" style="margin-top:.5rem;">
                  @csrf
                  <label>Catatan rekonsiliasi
                    <input name="reconciliation_note" required maxlength="500" placeholder="Contoh: dana masuk setelah expired, diproses refund manual">
                  </label>
                  <button class="button">Simpan catatan</button>
                </form>
              </details>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="7" class="empty">Belum ada pembayaran.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
  @include('admin.partials.pagination', ['records' => $payments])
</section>
<p class="admin-note">Pembayaran manual tidak otomatis lunas saat pelanggan mengunggah bukti. Approval admin memverifikasi nominal dan mengomit reservasi stok tepat satu kali. Transaksi DOIT.id historis tetap dapat dicek dan direkonsiliasi.</p>
<dialog class="payment-proof-lightbox" data-payment-proof-lightbox aria-label="Pratinjau bukti pembayaran">
  <div class="payment-proof-lightbox-head"><div><strong data-proof-lightbox-name></strong><small data-proof-lightbox-time></small></div><button type="button" class="button" data-proof-lightbox-close>Tutup</button></div>
  <div class="payment-proof-lightbox-body"><img data-proof-lightbox-image alt="Bukti pembayaran diperbesar"></div>
  <div class="payment-proof-lightbox-actions"><button type="button" class="button" data-proof-zoom="out" aria-label="Perkecil bukti">−</button><button type="button" class="button" data-proof-zoom="in" aria-label="Perbesar bukti">+</button></div>
</dialog>
<style>
  .payment-proof-thumb{display:block;width:4rem;height:4rem;padding:0;border:1px solid #d1d5db;border-radius:.375rem;background:#fff;overflow:hidden;cursor:zoom-in}
  .payment-proof-thumb img{width:100%;height:100%;object-fit:cover}
  .payment-proof-lightbox{width:min(92vw,70rem);max-width:70rem;max-height:92vh;padding:1rem;border:0;border-radius:.75rem}
  .payment-proof-lightbox::backdrop{background:rgb(15 23 42 / .78)}
  .payment-proof-lightbox-head,.payment-proof-lightbox-actions{display:flex;align-items:center;justify-content:space-between;gap:.75rem}
  .payment-proof-lightbox-head small{display:block;margin-top:.25rem}
  .payment-proof-lightbox-body{height:min(68vh,50rem);margin:1rem 0;overflow:auto;text-align:center;background:#111827}
  .payment-proof-lightbox-body img{max-width:100%;max-height:100%;transform-origin:center;transition:transform .15s ease}
  .payment-proof-lightbox-actions{justify-content:center}
</style>
<script>
  (() => {
    const dialog = document.querySelector('[data-payment-proof-lightbox]');
    if (!dialog) return;
    const image = dialog.querySelector('[data-proof-lightbox-image]');
    let zoom = 1;
    document.querySelectorAll('[data-proof-preview]').forEach((button) => {
      button.addEventListener('click', () => {
        zoom = 1;
        image.src = button.dataset.proofPreview;
        image.style.transform = `scale(${zoom})`;
        dialog.querySelector('[data-proof-lightbox-name]').textContent = button.dataset.proofName || 'Bukti pembayaran';
        dialog.querySelector('[data-proof-lightbox-time]').textContent = button.dataset.proofTime || '';
        dialog.showModal();
      });
    });
    dialog.querySelector('[data-proof-lightbox-close]').addEventListener('click', () => dialog.close());
    dialog.querySelectorAll('[data-proof-zoom]').forEach((button) => {
      button.addEventListener('click', () => {
        zoom = Math.max(1, Math.min(3, zoom + (button.dataset.proofZoom === 'in' ? .25 : -.25)));
        image.style.transform = `scale(${zoom})`;
      });
    });
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) dialog.close();
    });
  })();
</script>
@endsection
