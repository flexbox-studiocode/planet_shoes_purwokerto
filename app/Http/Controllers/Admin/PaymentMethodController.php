<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use App\Services\Audit\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Super Admin CMS for central manual payment methods (QRIS + central bank
 * accounts shared by Purwokerto and Purbalingga). Branch admins are blocked
 * by the `admin:manage-settings` middleware.
 */
class PaymentMethodController extends Controller
{
    private const ALLOWED_QRIS_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    public function index(): View
    {
        $methods = PaymentMethod::query()->with('updater')->ordered()->get();

        return view('admin.payment-methods.index', ['methods' => $methods]);
    }

    public function edit(PaymentMethod $paymentMethod): View
    {
        return view('admin.payment-methods.edit', ['method' => $paymentMethod]);
    }

    public function update(Request $request, PaymentMethod $paymentMethod, AuditLogService $audit): RedirectResponse
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'instructions' => ['nullable', 'string', 'max:3000'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ];

        if ($paymentMethod->isQris()) {
            $rules['merchant_name'] = ['required', 'string', 'max:120'];
            $rules['nmid'] = ['required', 'string', 'max:80'];
            $rules['terminal_code'] = ['nullable', 'string', 'max:32'];
            $rules['qris_image'] = ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120'];
        } else {
            $rules['bank_name'] = ['required', 'string', 'max:80'];
            $rules['account_number'] = ['required', 'string', 'max:80'];
            $rules['account_holder'] = ['required', 'string', 'max:120'];
        }

        $data = $request->validate($rules);
        $oldValues = $paymentMethod->only([
            'name', 'bank_name', 'account_number', 'account_holder',
            'merchant_name', 'nmid', 'terminal_code', 'qris_image_path',
            'instructions', 'is_active', 'sort_order',
        ]);

        $updates = [
            'name' => $data['name'],
            'instructions' => $data['instructions'] ?? $paymentMethod->instructions,
            'is_active' => $request->boolean('is_active'),
            'sort_order' => (int) ($data['sort_order'] ?? $paymentMethod->sort_order),
            'updated_by' => $request->user()->id,
        ];

        if ($paymentMethod->isQris()) {
            $updates['merchant_name'] = $data['merchant_name'];
            $updates['nmid'] = $data['nmid'];
            $updates['terminal_code'] = $data['terminal_code'] ?? null;

            if ($request->hasFile('qris_image')) {
                $file = $request->file('qris_image');
                $mime = (string) $file->getMimeType();
                if (! array_key_exists($mime, self::ALLOWED_QRIS_MIMES)) {
                    return back()->withErrors(['qris_image' => 'Gambar QRIS harus berupa JPG atau PNG valid.'])->withInput();
                }

                $ext = self::ALLOWED_QRIS_MIMES[$mime];
                $filename = 'qris-'.Str::uuid()->toString().'.'.$ext;
                // Store untouched original upload (no resizing/re-encoding/cropping).
                $stored = $file->storeAs('payment-assets', $filename, 'local');

                if ($stored === false) {
                    return back()->withErrors(['qris_image' => 'Gagal menyimpan gambar QRIS.'])->withInput();
                }

                $updates['qris_image_path'] = $stored;
                $updates['qris_image_disk'] = 'local';
            }
        } else {
            $updates['bank_name'] = $data['bank_name'];
            $updates['account_number'] = $data['account_number'];
            $updates['account_holder'] = $data['account_holder'];
        }

        $paymentMethod->update($updates);

        $audit->record(
            action: 'payment_method.updated',
            auditable: $paymentMethod,
            actor: $request->user(),
            branchId: null,
            source: 'admin',
            oldValues: $oldValues,
            newValues: $paymentMethod->fresh()->only(array_keys($oldValues)),
            metadata: ['code' => $paymentMethod->code],
        );

        return redirect()
            ->route('admin.payment-methods.index')
            ->with('success', 'Metode pembayaran '.$paymentMethod->name.' diperbarui. Transaksi lama tetap menggunakan snapshot sebelumnya.');
    }

    public function qrisPreview(PaymentMethod $paymentMethod): StreamedResponse
    {
        abort_unless($paymentMethod->isQris() && $paymentMethod->qris_image_path, 404);

        if ($paymentMethod->qris_image_disk === 'local') {
            abort_unless(Storage::disk('local')->exists($paymentMethod->qris_image_path), 404);

            return Storage::disk('local')->response($paymentMethod->qris_image_path, basename($paymentMethod->qris_image_path), [
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $fullPath = public_path(ltrim($paymentMethod->qris_image_path, '/'));
        abort_unless(is_file($fullPath), 404);

        return response()->stream(function () use ($fullPath) {
            readfile($fullPath);
        }, 200, [
            'Content-Type' => mime_content_type($fullPath) ?: 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
