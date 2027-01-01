<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\ShippingWebhookEvent;
use App\Services\Mail\OrderEmailNotifier;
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
        $deliveryId = $payload['id'] ?? null;

        $existing = $deliveryId !== null
            ? ShippingWebhookEvent::query()->where('delivery_id', $deliveryId)->first()
            : null;

        // Verify signature before duplicate short-circuiting so unauthorized callers
        // cannot probe delivery IDs or poison an unseen delivery_id to block genuine retries.
        if (! $authorized) {
            if (! $existing) {
                ShippingWebhookEvent::create([
                    'provider' => 'biteship',
                    'delivery_id' => $deliveryId,
                    'event_type' => $payload['event'] ?? null,
                    'biteship_order_id' => $payload['order_id'] ?? null,
                    'courier_tracking_id' => $payload['courier_tracking_id'] ?? null,
                    'courier_waybill_id' => $payload['courier_waybill_id'] ?? null,
                    'status' => $payload['status'] ?? null,
                    'payload' => $payload,
                    'signature_valid' => false,
                    'processing_status' => ShippingWebhookEvent::STATUS_REJECTED,
                    'processing_error' => 'Authorization header tidak cocok dengan Biteship webhook key.',
                    'processed_at' => now(),
                ]);
            }

            Log::warning('Webhook Biteship ditolak: signature tidak valid', ['ip' => $request->ip()]);

            return response('Invalid signature.', 401);
        }

        if ($existing) {
            // A retry of an event we already processed, marked unmatched, or flagged
            // as duplicate: acknowledge without reprocessing.
            if (! in_array($existing->processing_status, ['failed', ShippingWebhookEvent::STATUS_REJECTED], true)) {
                return response('Duplicate event.');
            }

            // Retry of a previously failed event, or a genuine event whose delivery_id
            // was previously poisoned by an unauthorized request.
            $event = $existing;
            $event->update([
                'event_type' => $payload['event'] ?? null,
                'biteship_order_id' => $payload['order_id'] ?? null,
                'courier_tracking_id' => $payload['courier_tracking_id'] ?? null,
                'courier_waybill_id' => $payload['courier_waybill_id'] ?? null,
                'status' => $payload['status'] ?? null,
                'payload' => $payload,
                'signature_valid' => true,
                'processing_error' => null,
            ]);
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
                'signature_valid' => true,
            ]);
        }

        $eventType = (string) ($payload['event'] ?? '');
        $knownEvents = ['order.status', 'order.waybill_id', 'order.price'];

        if ($eventType !== '' && ! in_array($eventType, $knownEvents, true)) {
            $event->update([
                'processing_status' => 'unknown_event',
                'processing_error' => 'Event webhook tidak dikenal: '.$eventType,
                'processed_at' => now(),
            ]);

            Log::warning('Webhook Biteship: event tidak dikenal diabaikan', [
                'event' => $eventType,
                'delivery_id' => $deliveryId,
            ]);

            return response('Ignored unknown event.');
        }

        try {
            $statusBefore = Shipment::query()
                ->where('biteship_order_id', (string) ($payload['order_id'] ?? ''))
                ->first()?->order?->order_status;

            $shipment = $shipments->applyWebhookEvent($payload);

            // Notifikasi "sudah dikirim" bila webhook Biteship memindahkan
            // pesanan dari siap dikirim ke dikirim (sekali saja).
            $orderAfter = $shipment?->order()->first();
            if ($shipment && $orderAfter
                && $statusBefore === OrderStatus::ReadyToShip
                && $orderAfter->order_status === OrderStatus::Shipped) {
                app(OrderEmailNotifier::class)->shipped(
                    $orderAfter,
                    $shipment->courier_name ?? $orderAfter->shipping_service,
                    $shipment->tracking_id ?: $shipment->waybill_id,
                    $shipment->tracking_link,
                );
            }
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
     * Biteship sends the webhook signature key verbatim as a header with the
     * name configured in the dashboard (default: X-Biteship-Signature) and the
     * secret as its value. We compare the header value to the configured secret.
     * Fall back to the legacy Authorization header (which carries the key value)
     * for backward compatibility.
     */
    private function isAuthorized(Request $request): bool
    {
        $header_name = config('shipping.biteship.webhook_signature_key') ?: 'X-Biteship-Signature';
        $secret = (string) config('shipping.biteship.webhook_signature_secret');

        // New Biteship style: header named by the signature key carries the secret.
        if ($secret !== '') {
            $provided = (string) $request->header($header_name, '');
            if ($provided !== '' && hash_equals($secret, trim($provided))) {
                return true;
            }
        }

        // Legacy: the Authorization header carries the configured key value.
        $legacy_key = (string) config('shipping.biteship.webhook_signature_key');
        if ($legacy_key !== '' && ! str_starts_with($legacy_key, 'X-')) {
            $provided = preg_replace('/^bearer\s+/i', '', (string) $request->header('Authorization', '')) ?? '';
            if (hash_equals($legacy_key, trim($provided))) {
                return true;
            }
        }

        return false;
    }
}
