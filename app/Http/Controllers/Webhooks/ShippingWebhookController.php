<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\ShippingWebhookEvent;
use App\Services\Shipping\BiteshipShipmentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Biteship webhook receiver.
 *
 * Biteship posts JSON bodies for events: order.status, order.waybill_id,
 * order.price. Authentication (per Biteship docs) is the shared signature
 * key configured in the Biteship dashboard → Webhook, sent in the
 * `Authorization` header. Because the payload is not HMAC-signed by Biteship,
 * we additionally accept only requests whose Authorization header matches
 * our configured key, and reject everything else.
 *
 * Docs: https://biteship.com/id/docs/api/webhook
 */
class ShippingWebhookController extends Controller
{
    public function __invoke(Request $request, BiteshipShipmentService $shipments): Response
    {
        $raw = $request->getContent();
        $payload = json_decode($raw, true);

        if (! is_array($payload)) {
            return response('Invalid payload.', 400);
        }

        $authorized = $this->isAuthorized($request);

        // Use firstOrCreate so duplicate webhook deliveries with the same
        // delivery_id are handled gracefully instead of throwing a constraint
        // violation. We always update the processing_status after.
        $deliveryId = $payload['id'] ?? null;

        if ($deliveryId !== null) {
            $existing = ShippingWebhookEvent::query()
                ->where('delivery_id', $deliveryId)
                ->first();

            // A retry of an event we either processed, could not match, or
            // already flagged as duplicate: acknowledge without reprocessing.
            // The unique delivery_id means there is nothing new to store.
            if ($existing && $existing->processing_status !== 'failed') {
                return response('Duplicate event.');
            }

            if ($existing) {
                // A previously failed event is retried: reuse the row.
                $event = $existing;
                $event->update(['signature_valid' => $authorized, 'payload' => $payload]);
            } else {
                $event = ShippingWebhookEvent::create([
                    'provider' => 'biteship',
                    'delivery_id' => $deliveryId,
                    'event_type' => $payload['event'] ?? null,
                    'biteship_order_id' => $payload['order_id'] ?? null,
                    'courier_tracking_id' => $payload['courier_tracking_id'] ?? null,
                    'courier_waybill_id' => $payload['courier_waybill_id'] ?? null,
                    'status' => $payload['status'] ?? null,
                    'payload' => $payload,
                    'signature_valid' => $authorized,
                ]);
            }
        } else {
            $event = ShippingWebhookEvent::create([
                'provider' => 'biteship',
                'delivery_id' => null,
                'event_type' => $payload['event'] ?? null,
                'biteship_order_id' => $payload['order_id'] ?? null,
                'courier_tracking_id' => $payload['courier_tracking_id'] ?? null,
                'courier_waybill_id' => $payload['courier_waybill_id'] ?? null,
                'status' => $payload['status'] ?? null,
                'payload' => $payload,
                'signature_valid' => $authorized,
            ]);
        }

        if (! $authorized) {
            $event->update([
                'processing_status' => ShippingWebhookEvent::STATUS_REJECTED,
                'processing_error' => 'Authorization header tidak cocok dengan Biteship webhook key.',
                'processed_at' => now(),
            ]);

            Log::warning('Webhook Biteship ditolak: signature tidak valid', ['ip' => $request->ip()]);

            return response('Invalid signature.', 401);
        }

        try {
            $shipment = $shipments->applyWebhookEvent($payload);
        } catch (\Throwable $exception) {
            $event->update([
                'processing_status' => 'failed',
                'processing_error' => mb_substr($exception->getMessage(), 0, 1000),
                'processed_at' => now(),
            ]);

            report($exception);

            // Return 5xx so Biteship retries.
            return response('Processing failed.', 500);
        }

        $event->update([
            'processing_status' => $shipment
                ? ShippingWebhookEvent::STATUS_PROCESSED
                : ShippingWebhookEvent::STATUS_UNMATCHED,
            'processed_at' => now(),
        ]);

        return response('OK');
    }

    /**
     * Biteship sends the webhook signature key verbatim in the Authorization
     * header for webhook callbacks. We compare it to the key configured on our
     * side (BITESHIP_WEBHOOK_SIGNATURE_KEY / _SECRET).
     */
    private function isAuthorized(Request $request): bool
    {
        $expected = (string) (
            config('shipping.biteship.webhook_signature_key')
            ?: config('shipping.biteship.webhook_signature_secret')
        );

        if ($expected === '') {
            return false;
        }

        $provided = (string) $request->header('Authorization', '');

        // Tolerate a "Bearer " prefix just in case the dashboard is configured
        // that way; Biteship docs send the key as-is.
        $provided = preg_replace('/^bearer\s+/i', '', $provided) ?? '';

        return hash_equals($expected, trim($provided));
    }
}
