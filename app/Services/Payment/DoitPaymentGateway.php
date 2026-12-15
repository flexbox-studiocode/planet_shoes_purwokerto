<?php

namespace App\Services\Payment;

use App\Models\Payment;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * DOIT.id skeleton. The real HTTP calls, endpoints, payloads and webhook signature
 * scheme are BLOCKED until the client provides merchant credentials and current
 * API/webhook documentation (BLOCKER-PAYMENT-01). Nothing here is guessed.
 */
class DoitPaymentGateway implements PaymentGateway
{
    public function create(Payment $payment): array
    {
        throw new RuntimeException('Integrasi DOIT.id belum diaktifkan: dokumentasi merchant belum tersedia atau kredensial belum dikonfigurasi.');
    }

    public function verifyWebhook(Request $request): array
    {
        throw new RuntimeException('Integrasi DOIT.id belum diaktifkan: dokumentasi merchant belum tersedia atau kredensial belum dikonfigurasi.');
    }
}
