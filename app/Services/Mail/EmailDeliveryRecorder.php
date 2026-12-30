<?php

namespace App\Services\Mail;

use App\Models\CustomerEmailVerification;
use Illuminate\Support\Facades\Log;

/**
 * Mencatat status pengiriman OTP ke tabel `customer_email_verifications`
 * supaya halaman verifikasi bisa memberi umpan balik yang jujur.
 *
 * Alur status:
 *   queued -> handed_to_provider -> (delivered, bila provider melaporkan)
 *                                 -> failed
 *
 * Tidak pernah menyimpan plaintext OTP.
 */
class EmailDeliveryRecorder
{
    /**
     * @param  string  $status  salah satu konstanta CustomerEmailVerification::DELIVERY_*
     */
    public function recordForVerification(int $customerId, string $status): void
    {
        try {
            CustomerEmailVerification::query()
                ->where('customer_id', $customerId)
                ->update([
                    'delivery_status' => $status,
                    'delivery_reported_at' => now(),
                ]);
        } catch (\Throwable $exception) {
            // Recording status tidak boleh menggagalkan alur bisnis.
            Log::warning('Gagal mencatat status pengiriman OTP', [
                'error' => class_basename($exception),
                'status' => $status,
            ]);
        }
    }
}
