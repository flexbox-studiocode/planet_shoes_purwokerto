<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PaymentWebhookController extends Controller
{
    public function __invoke(string $provider, Request $request, PaymentService $payments): Response
    {
        try {
            $payments->handleWebhook($provider, $request);
        } catch (\DomainException $exception) {
            return response('Invalid webhook.', 403);
        }

        return response('OK');
    }
}
