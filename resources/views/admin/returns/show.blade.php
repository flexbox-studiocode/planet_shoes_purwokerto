@extends('admin.layout')
@section('title', 'Detail '.$returnRequest->request_number)
@section('content')
<div class="admin-title-row">
  <div>
    <h1>{{ $returnRequest->request_number }}</h1>
    <p class="admin-description">Pesanan {{ $returnRequest->order?->order_number }} · {{ $returnRequest->branch?->name }} · {{ $returnRequest->isExchange() ? 'Penukaran' : 'Retur' }} · Status: <strong>{{ $returnRequest->statusLabel() }}</strong></p>
  </div>
  <a class="button" href="{{ route('admin.returns.index') }}">Kembali</a>
</div>

<div class="admin-columns">
  <div>
    <section class="admin-panel">
      <h2>Produk diajukan</h2>
      <div class="admin-table-scroll">
        <table class="admin-table">
          <thead><tr><th>Produk awal</th><th>Qty</th><th>Produk pengganti</th><th>Selisih</th><th>Restock</th></tr></thead>
          <tbody>
          @foreach($returnRequest->items as $item)
            <tr>
              <td>{{ $item->orderItem?->product_name }}<small style="display:block;">{{ $item->orderItem?->sku }} · Rp{{ number_format((float)$item->original_unit_price, 0, ',', '.') }}</small></td>
              <td>{{ $item->quantity }}</td>
              <td>@if($item->replacementVariant){{ $item->replacementVariant->sku }} ({{ $item->replacementVariant->size }})<small style="display:block;">Rp{{ number_format((float)$item->replacement_unit_price, 0, ',', '.') }} · Reservasi: {{ $item->replacementReservation?->status ?? '—' }}</small>@else — @endif</td>
              <td>Rp{{ number_format((float)$item->price_difference, 0, ',', '.') }}</td>
              <td>{{ $item->restocked_at ? 'Restocked '.$item->restocked_at->format('d/m H:i') : 'Belum' }}</td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
      <p class="admin-note"><strong>Alasan ({{ \App\Models\ReturnRequest::REASON_CATEGORIES[$returnRequest->reason_category] ?? $returnRequest->reason_category }}):</strong> {{ $returnRequest->reason_detail }}</p>
      @if($returnRequest->policy)
        <p class="admin-note">Kebijakan berlaku: <strong>{{ $returnRequest->policy->name }}</strong> (prioritas: hukum &amp; hak konsumen → pusat → kategori → cabang → inspeksi fisik).</p>
      @endif
    </section>

    <section class="admin-panel">
      <h2>Riwayat inspeksi fisik</h2>
      @forelse($returnRequest->inspections as $ins)
        <article style="border:1px solid #e2e8f0;border-radius:8px;padding:.75rem;margin-bottom:.5rem;">
          <strong>{{ $ins->inspected_at?->format('d M Y H:i') }}</strong> · {{ $ins->inspector?->name ?? 'Admin' }}<br>
          Kondisi barang: <code>{{ $ins->item_condition }}</code> · Kemasan: <code>{{ $ins->packaging_condition }}</code> · Layak jual: <strong>{{ $ins->is_resellable ? 'Ya' : 'Tidak' }}</strong> · Restock: <strong>{{ $ins->restock_approved ? 'Disetujui' : 'Tidak' }}</strong> · Keputusan: <code>{{ $ins->decision }}</code>
          @if($ins->notes)<p class="muted" style="margin:.25rem 0 0;">{{ $ins->notes }}</p>@endif
        </article>
      @empty
        <p class="muted">Belum ada catatan inspeksi fisik.</p>
      @endforelse
    </section>
  </div>

  <div>
    @if(in_array($returnRequest->status, ['requested', 'under_review'], true))
      <section class="admin-panel">
        <h2>Keputusan awal</h2>
        <form method="post" action="{{ route('admin.returns.approve', $returnRequest) }}" class="admin-form">
          @csrf
          <label>Instruksi pengembalian barang
            <textarea name="return_instructions" required rows="3" placeholder="Alamat cabang tujuan, pengemasan, dan catatan pengiriman balik."></textarea>
          </label>
          <button class="button primary">Setujui pengajuan</button>
        </form>
        <hr style="margin:1rem 0;">
        <form method="post" action="{{ route('admin.returns.reject', $returnRequest) }}" class="admin-form">
          @csrf
          <label>Alasan penolakan
            <textarea name="rejection_reason" required rows="2"></textarea>
          </label>
          <button class="button">Tolak pengajuan</button>
        </form>
      </section>
    @endif

    @if($returnRequest->status === 'approved')
      <section class="admin-panel">
        <h2>Penerimaan barang di cabang</h2>
        <form method="post" action="{{ route('admin.returns.receive', $returnRequest) }}" class="admin-form">
          @csrf
          <label>Nomor resi pengiriman balik (opsional)
            <input name="return_tracking_number" value="{{ old('return_tracking_number', $returnRequest->return_tracking_number) }}">
          </label>
          <button class="button primary">Tandai barang diterima</button>
        </form>
      </section>
    @endif

    @if(in_array($returnRequest->status, ['received', 'inspected'], true))
      <section class="admin-panel">
        <h2>Inspeksi fisik</h2>
        <form method="post" action="{{ route('admin.returns.inspect', $returnRequest) }}" class="admin-form">
          @csrf
          <label>Kondisi barang
            <select name="item_condition" required>
              <option value="good_resellable">Baik / layak jual</option>
              <option value="damaged">Rusak</option>
              <option value="defective">Cacat produksi</option>
              <option value="incomplete">Tidak lengkap</option>
            </select>
          </label>
          <label>Kondisi kemasan
            <select name="packaging_condition" required>
              <option value="intact">Utuh</option>
              <option value="opened_good">Terbuka tapi baik</option>
              <option value="damaged">Rusak</option>
              <option value="missing">Tidak ada</option>
            </select>
          </label>
          <label style="display:flex;align-items:center;gap:.5rem;"><input type="checkbox" name="is_resellable" value="1"> Barang layak jual</label>
          <label style="display:flex;align-items:center;gap:.5rem;"><input type="checkbox" name="restock_approved" value="1"> Setujui pengembalian ke stok tersedia</label>
          <label>Keputusan
            <select name="decision" required>
              <option value="approve_exchange">Setujui penukaran</option>
              <option value="approve_return">Setujui retur</option>
              <option value="manual_refund">Catat refund manual</option>
              <option value="reject">Tolak setelah inspeksi</option>
            </select>
          </label>
          <label>Catatan inspeksi<textarea name="notes" rows="2"></textarea></label>
          <button class="button primary">Simpan inspeksi</button>
        </form>
      </section>
    @endif

    @if($returnRequest->status === 'inspected')
      <section class="admin-panel">
        <h2>Selesaikan pengajuan</h2>
        <form method="post" action="{{ route('admin.returns.complete', $returnRequest) }}" class="admin-form">
          @csrf
          @if($returnRequest->isExchange())
            <label>Kurir produk pengganti<input name="exchange_courier" placeholder="JNE / J&T / Instant"></label>
            <label>Nomor resi pengganti<input name="exchange_tracking_number"></label>
          @endif
          <label>Nominal refund manual (opsional — hanya jika diwajibkan/disepakati)<input type="number" step="0.01" min="0" name="manual_refund_amount"></label>
          <label>Referensi transfer refund manual<input name="manual_refund_reference"></label>
          <label>Catatan refund manual<textarea name="manual_refund_note" rows="2"></textarea></label>
          <button class="button primary">Selesaikan retur / penukaran</button>
        </form>
      </section>
    @endif
  </div>
</div>
@endsection
