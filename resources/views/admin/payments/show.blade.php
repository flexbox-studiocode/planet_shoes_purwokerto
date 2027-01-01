@extends('admin.layout')
@section('title', 'Detail pembayaran')
@section('content')
@php
  $order = $payment->order;
  $snapshot = $payment->method_snapshot ?? [];
  $methodLabel = $snapshot['name'] ?? $payment->method;
  $money = fn ($value) => 'Rp'.number_format((float) $value, 0, ',', '.');
  $paidAt = $payment->paid_at;
@endphp
<div class="admin-title-row">
  <div>
    <h1>Detail pembayaran</h1>
    <p class="admin-description">{{ $order?->order_number }} · {{ $order?->recipient_name }} · {{ $payment->created_at?->format('d M Y, H:i') }}</p>
  </div>
  <a class="button" href="{{ route('admin.payments.index') }}">Kembali ke pembayaran</a>
</div>
<div class="admin-columns">
  <div>
    <section class="admin-panel">
      <h2>Ringkasan transaksi</h2>
      <dl class="admin-totals">
        <div><dt>Nomor pesanan</dt><dd><a href="{{ route('admin.orders.show', $order) }}">{{ $order?->order_number ?? '—' }}</a></dd></div>
        <div><dt>Nomor referensi</dt><dd>{{ $payment->provider_reference ?? '—' }}</dd></div>
        <div><dt>Pelanggan</dt><dd>{{ $order?->customer?->name ?? $order?->recipient_name ?? '—' }}</dd></div>
        <div><dt>Nominal pembayaran</dt><dd>{{ $money($payment->amount) }}</dd></div>
        <div><dt>Metode</dt><dd>{{ $methodLabel }}</dd></div>
        <div><dt>Provider</dt><dd>{{ $payment->provider }}</dd></div>
        <div><dt>Waktu dibuat</dt><dd>{{ $payment->created_at?->format('d M Y · H:i') }} WIB</dd></div>
        <div><dt>Waktu dibayar</dt><dd>{{ $paidAt ? $paidAt->format('d M Y · H:i').' WIB' : 'Belum diterima' }}</dd></div>
        <div><dt>Status pembayaran</dt><dd><span class="{{ \App\Support\StatusPresentation::adminPaymentBadge($payment->status) }}">{{ $payment->status->label() }}</span></dd></div>
        <div><dt>Status pesanan</dt><dd><span class="{{ \App\Support\StatusPresentation::adminOrderBadge($order?->order_status) }}">{{ $order?->order_status?->label() ?? 'Tidak tersedia' }}</span></dd></div>
        <div><dt>Cabang</dt><dd>{{ $payment->branch?->name ?? '—' }}</dd></div>
      </dl>
      @if(!empty($snapshot['account_number']))
        <p><strong>Rekening tujuan:</strong> {{ $snapshot['bank_name'] ?? 'Bank' }} · {{ $snapshot['account_number'] }} · {{ $snapshot['account_holder'] ?? '—' }}</p>
      @elseif(!empty($snapshot['nmid']))
        <p><strong>Tujuan QRIS:</strong> {{ $snapshot['nmid'] }} · {{ $snapshot['merchant_name'] ?? $methodLabel }}</p>
      @endif
      @if($payment->rejection_reason)
        <p class="admin-errors"><strong>Alasan penolakan:</strong> {{ $payment->rejection_reason }}</p>
      @endif
      @if($payment->reconciled_at)
        <p class="admin-note">Direkonsiliasi {{ $payment->reconciled_at->format('d M Y · H:i') }} WIB oleh {{ $payment->reconciler?->name ?? '—' }}. Catatan: {{ $payment->reconciliation_note }}</p>
      @endif
    </section>

    <section class="admin-panel">
      <h2>Produk dan pengiriman</h2>
      @if($order)
        <div class="admin-table-scroll">
          <table class="admin-table">
            <thead><tr><th>Produk / SKU</th><th>Varian</th><th>Jumlah</th><th>Harga</th><th>Subtotal</th></tr></thead>
            <tbody>
              @foreach($order->items as $item)
                <tr>
                  <td>{{ $item->product_name }}<small>{{ $item->sku ?? 'SKU tidak tersedia' }}</small></td>
                  <td>{{ $item->variant_size ?? '—' }} · {{ $item->variant_color ?? '—' }}</td>
                  <td>{{ $item->quantity }}</td>
                  <td>{{ $money($item->unit_price) }}</td>
                  <td>{{ $money($item->line_total) }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <dl class="admin-totals">
          <div><dt>Subtotal</dt><dd>{{ $money($order->subtotal) }}</dd></div>
          <div><dt>Diskon</dt><dd>−{{ $money($order->discount_total) }}</dd></div>
          <div><dt>Ongkir</dt><dd>{{ $money($order->shipping_cost) }}</dd></div>
          <div><dt>Total akhir</dt><dd>{{ $money($order->grand_total) }}</dd></div>
        </dl>
        <p><strong>Alamat pengiriman:</strong><br>{{ $order->recipient_name }} · {{ $order->recipient_phone }}<br>{{ $order->address }}@if($order->village), {{ $order->village }}@endif, {{ $order->district }}, {{ $order->city }}, {{ $order->province }} {{ $order->postal_code }}</p>
      @else
        <p class="muted">Data pesanan tidak tersedia.</p>
      @endif
    </section>
  </div>

  <div>
    <section class="admin-panel">
      <h2>Bukti pembayaran</h2>
      @forelse($payment->proofs as $proof)
        <article class="payment-proof-detail">
          <div class="admin-title-row">
            <div>
              <strong>{{ $proof->original_filename }}</strong>
              <small style="display:block">{{ $proof->created_at?->format('d M Y · H:i') }} WIB · {{ number_format($proof->size / 1024, 1, ',', '.') }} KB</small>
            </div>
            <span class="admin-badge {{ $proof->status === \App\Models\PaymentProof::STATUS_APPROVED ? 'green' : ($proof->status === \App\Models\PaymentProof::STATUS_REJECTED ? 'red' : 'blue') }}">{{ $proof->statusLabel() }}</span>
          </div>
          @if(in_array($proof->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true))
            <button type="button" class="payment-proof-image" data-proof-preview="{{ route('admin.payments.proofs.preview', [$payment, $proof]) }}" data-proof-name="{{ $proof->original_filename }}" data-proof-time="{{ $proof->created_at?->format('d M Y · H:i') }} WIB" aria-label="Perbesar {{ $proof->original_filename }}">
              <img src="{{ route('admin.payments.proofs.preview', [$payment, $proof]) }}" alt="Bukti pembayaran {{ $order?->order_number }}">
            </button>
          @else
            <p class="muted">Pratinjau gambar tidak tersedia untuk tipe file {{ $proof->mime_type }}.</p>
          @endif
          <p>
            <a href="{{ route('admin.payments.proofs.show', [$payment, $proof]) }}">Unduh bukti</a>
            @if($proof->reviewer) · Ditinjau oleh {{ $proof->reviewer->name }} @endif
            @if($proof->reviewed_at) · {{ $proof->reviewed_at->format('d M Y · H:i') }} WIB @endif
          </p>
          @if($proof->sender_name)<p><strong>Nama pengirim:</strong> {{ $proof->sender_name }}</p>@endif
          @if($proof->sender_provider)<p><strong>Bank atau e-wallet pengirim:</strong> {{ $proof->sender_provider }}</p>@endif
          @if($proof->payer_whatsapp)
            <p><strong>WhatsApp pembayar:</strong> {{ $proof->payer_whatsapp }}
              @if($proof->payerWhatsAppUrl())
                · <a class="button" href="{{ $proof->payerWhatsAppUrl() }}" target="_blank" rel="noopener noreferrer">Hubungi via WhatsApp</a>
              @endif
            </p>
          @endif
          @if($proof->customer_note)<p><strong>Catatan pelanggan:</strong> {{ $proof->customer_note }}</p>@endif
          @if($proof->rejection_reason)<p class="admin-errors">Alasan penolakan: {{ $proof->rejection_reason }}</p>@endif
        </article>
      @empty
        @if($payment->proof_path)
          <p><a href="{{ route('admin.payments.proof', $payment) }}">Unduh bukti lama</a></p>
        @else
          <p class="muted">Belum ada bukti pembayaran.</p>
        @endif
      @endforelse
    </section>

    <section class="admin-panel">
      <h2>Riwayat verifikasi</h2>
      <ul class="admin-timeline">
        @forelse($payment->proofs as $proof)
          <li>
            <strong>{{ $proof->statusLabel() }}</strong>
            <small>{{ $proof->created_at?->format('d M Y · H:i') }} WIB · Diunggah oleh pelanggan</small>
            @if($proof->reviewed_at)<small>{{ $proof->reviewed_at->format('d M Y · H:i') }} WIB · Ditinjau oleh {{ $proof->reviewer?->name ?? 'admin' }}</small>@endif
            @if($proof->rejection_reason)<small>Alasan: {{ $proof->rejection_reason }}</small>@endif
          </li>
        @empty
          @if($payment->approved_at)
            <li><strong>{{ $payment->status->label() }}</strong><small>{{ $payment->approved_at->format('d M Y · H:i') }} WIB · {{ $payment->approver?->name ?? 'Admin' }}</small></li>
          @else
            <li>Belum ada riwayat verifikasi.</li>
          @endif
        @endforelse
      </ul>
    </section>

    @if(auth()->user()->canManage('manage-payments') && $payment->provider === 'manual' && in_array($payment->status->value, ['pending', 'under_review'], true) && ($payment->proof_path || $payment->proofs->isNotEmpty()))
      <section class="admin-panel">
        <h2>Tindakan verifikasi</h2>
        <form method="post" action="{{ route('admin.payments.approve', $payment) }}" data-confirm="Setujui bukti transfer yang telah diperiksa?" data-confirm-message="Pembayaran akan ditandai lunas dan reservasi stok akan dikomit satu kali." data-confirm-label="Ya, Setujui">
          @csrf
          <button class="button primary">Setujui pembayaran</button>
        </form>
        <form method="post" action="{{ route('admin.payments.reject', $payment) }}" class="admin-form">
          @csrf
          <label>Alasan penolakan<input name="reason" required maxlength="500" placeholder="Contoh: nominal tidak sesuai"></label>
          <button class="button">Tolak pembayaran</button>
        </form>
      </section>
    @endif
  </div>
</div>
<dialog class="payment-proof-lightbox" data-payment-proof-lightbox aria-label="Pratinjau bukti pembayaran">
  <div class="payment-proof-lightbox-head"><div><strong data-proof-lightbox-name></strong><small data-proof-lightbox-time></small></div><button type="button" class="button" data-proof-lightbox-close>Tutup</button></div>
  <div class="payment-proof-lightbox-body"><img data-proof-lightbox-image alt="Bukti pembayaran diperbesar"></div>
  <div class="payment-proof-lightbox-actions"><button type="button" class="button" data-proof-zoom="out" aria-label="Perkecil bukti">−</button><button type="button" class="button" data-proof-zoom="in" aria-label="Perbesar bukti">+</button></div>
</dialog>
<style>
  .payment-proof-detail{padding:1rem 0;border-bottom:1px solid #e5e7eb}
  .payment-proof-image{display:block;width:100%;max-height:24rem;margin:.75rem 0;padding:0;border:1px solid #d1d5db;background:#f3f4f6;cursor:zoom-in}
  .payment-proof-image img{display:block;width:100%;max-height:24rem;object-fit:contain}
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
