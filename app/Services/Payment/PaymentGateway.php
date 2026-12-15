<?php

namespace App\Services\Payment;

use App\Models\Payment;
use Illuminate\Http\Request;

interface PaymentGateway
{
    /**
     * @return array{provider_reference: string, instructions: string, expires_at: ?\DateTimeInterface, metadata: array}
     */
    public function create(Payment $payment): array;

    /**
     * @return array{event_id: ?string, reference: string, status: string, amount_cents: int, payload: array}
     */
    public function verifyWebhook(Request $request): array;
}
