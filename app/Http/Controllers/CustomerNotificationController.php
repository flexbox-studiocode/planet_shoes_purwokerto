<?php

namespace App\Http\Controllers;

use App\Models\CustomerNotification;
use App\Services\Notifications\CustomerNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerNotificationController extends Controller
{
    public function __construct(private readonly CustomerNotificationService $notifications) {}

    public function index(Request $request): JsonResponse
    {
        $customer = $request->user('customer');
        $items = $this->notifications->recentFor($customer, 15);
        $toast = $this->notifications->pendingToastFor($customer);

        return response()->json([
            'unread_count' => $this->notifications->unreadCountFor($customer),
            'items' => $items->map(fn (CustomerNotification $item) => $this->serialize($item))->values(),
            'pending_toast' => $toast ? $this->serialize($toast) : null,
        ]);
    }

    public function markRead(Request $request, CustomerNotification $notification): JsonResponse
    {
        $customer = $request->user('customer');
        abort_unless((int) $notification->customer_id === (int) $customer->id, 404);

        $this->notifications->markRead($customer, $notification);

        return response()->json([
            'ok' => true,
            'unread_count' => $this->notifications->unreadCountFor($customer),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $customer = $request->user('customer');
        $this->notifications->markAllRead($customer);

        return response()->json([
            'ok' => true,
            'unread_count' => 0,
        ]);
    }

    public function markToastShown(Request $request, CustomerNotification $notification): JsonResponse
    {
        $customer = $request->user('customer');
        abort_unless((int) $notification->customer_id === (int) $customer->id, 404);

        $this->notifications->markToastShown($customer, $notification);

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(CustomerNotification $item): array
    {
        return [
            'id' => $item->id,
            'type' => $item->type,
            'title' => $item->title,
            'body' => $item->body,
            'action_url' => $item->action_url,
            'meta' => $item->meta ?? [],
            'is_unread' => $item->isUnread(),
            'created_at_human' => $item->created_at?->copy()->locale('id')->diffForHumans() ?? '',
            'created_at' => $item->created_at?->toIso8601String(),
        ];
    }
}
