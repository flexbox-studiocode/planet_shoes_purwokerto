<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Regression: the payment/shipping webhook routes must bypass CSRF.
 *
 * Laravel 13 renamed the CSRF middleware (VerifyCsrfToken → PreventRequestForgery),
 * so the legacy `->withoutMiddleware([VerifyCsrfToken::class])` silently stopped
 * working and every webhook returned 419. Webhooks are authenticated by provider
 * signature/key instead, so they must never be blocked by CSRF.
 */
class WebhookCsrfExemptionTest extends TestCase
{
    public function test_payment_webhook_is_not_blocked_by_csrf(): void
    {
        $response = $this->postJson('/webhooks/payment/doit', [
            'event' => 'payment.paid',
            'reference' => 'PS-TEST-DOES-NOT-EXIST',
        ]);

        // 419 = CSRF block. The controller must be reached (bad signature → 400/403,
        // or 503 for an unexpected error); it must never be a CSRF rejection.
        $this->assertNotSame(419, $response->getStatusCode(), 'Payment webhook is getting CSRF-blocked.');
    }

    public function test_shipping_webhook_is_not_blocked_by_csrf(): void
    {
        $response = $this->postJson('/webhooks/shipping/biteship', [
            'id' => 'test-delivery-id',
            'event' => 'order.status',
            'status' => 'delivered',
        ]);

        $this->assertNotSame(419, $response->getStatusCode(), 'Shipping webhook is getting CSRF-blocked.');
        // Without a valid signature the controller rejects with 401.
        $this->assertSame(401, $response->getStatusCode());
    }
}
