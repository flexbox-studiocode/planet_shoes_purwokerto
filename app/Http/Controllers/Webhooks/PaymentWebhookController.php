<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class PaymentWebhookController extends Controller
{
    public function __invoke(string $provider, Request $request, PaymentService $payments): Response
    {
        try {
            $payments->handleWebhook($provider, $request);
        } catch (\DomainException $exception) {
            // Invalid signature / payload. DOIT expects a non-2xx so it retries
            // only legitimate events; mock keeps the historical 403 for its tests.
            Log::warning('Webhook pembayaran ditolak', [
                'provider' => $provider,
                'reason' => $exception->getMessage(),
                'ip' => $request->ip(),
            ]);

            return response('Invalid webhook.', $provider === 'doit' ? 400 : 403);
        } catch (\Throwable $exception) {
            report($exception);

            return response('Webhook unavailable.', 503);
        }

        return response('OK');
    }
}
