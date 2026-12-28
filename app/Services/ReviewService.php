<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ReviewService
{
    /**
     * Build the storefront review payload (published reviews, rating breakdown,
     * and server-verified eligibility state for the current customer).
     *
     * @return array<string, mixed>
     */
    public function buildProductReviewPayload(Product $product, ?Customer $customer): array
    {
        $approved = $product->reviews()
            ->approved()
            ->latest('id')
            ->get();

        $count = $approved->count();
        $breakdown = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        foreach ($approved as $review) {
            $star = max(1, min(5, (int) $review->rating));
            $breakdown[$star]++;
        }

        $items = $approved->map(fn (Review $review): array => [
            'id' => $review->id,
            'author_name' => $review->author_name,
            'rating' => (int) $review->rating,
            'comment' => (string) ($review->comment ?? ''),
            'verified_purchase' => $review->order_id !== null,
            'created_at' => $review->created_at?->toIso8601String(),
            'created_label' => $review->created_at?->locale('id')->diffForHumans() ?? '',
        ])->values()->all();

        $summary = [
            'average' => $count > 0 ? round($approved->avg('rating'), 1) : null,
            'count' => $count,
            'breakdown' => $breakdown,
        ];

        return [
            'items' => $items,
            'summary' => $summary,
            'viewer' => $this->viewerState($product, $customer),
        ];
    }

    /**
     * Persist a customer review after strictly verifying ownership, completed &
     * paid purchase status, product inclusion, and duplicate-review rules.
     */
    public function submit(Product $product, Customer $customer, int $rating, string $comment, ?int $orderId = null): Review
    {
        if (! $customer->is_active || ! $customer->hasVerifiedEmail()) {
            throw new HttpException(403, 'Verifikasi email akunmu terlebih dahulu untuk menulis ulasan.');
        }

        $cleanComment = trim($comment);

        return DB::transaction(function () use ($product, $customer, $rating, $cleanComment, $orderId): Review {
            $completedOrders = $this->completedOrdersForProduct($product, $customer);

            if ($orderId !== null) {
                $targetOrder = $completedOrders->firstWhere('id', $orderId);
                if (! $targetOrder) {
                    throw new HttpException(403, 'Pesanan tersebut tidak valid atau belum selesai untuk produk ini.');
                }

                if ($this->orderAlreadyReviewed($product, $targetOrder->id)) {
                    throw new ConflictHttpException('Kamu sudah mengirim ulasan untuk produk ini pada pesanan tersebut.');
                }
            } else {
                $unreviewed = $completedOrders->first(
                    fn (Order $order) => ! $this->orderAlreadyReviewed($product, $order->id)
                );

                if ($completedOrders->isEmpty()) {
                    throw new HttpException(403, 'Hanya pelanggan dengan pesanan selesai dan terbayar untuk produk ini yang dapat menulis ulasan.');
                }

                if (! $unreviewed) {
                    throw new ConflictHttpException('Semua pesanan selesai untuk produk ini sudah kamu beri ulasan.');
                }

                $targetOrder = $unreviewed;
            }

            try {
                return Review::query()->create([
                    'product_id' => $product->id,
                    'order_id' => $targetOrder->id,
                    'customer_id' => $customer->id,
                    'author_name' => $customer->name,
                    'rating' => $rating,
                    'comment' => $cleanComment,
                    'is_approved' => false,
                ]);
            } catch (QueryException $exception) {
                if ((string) $exception->getCode() === '23000') {
                    throw new ConflictHttpException('Kamu sudah mengirim ulasan untuk produk ini pada pesanan tersebut.');
                }

                throw $exception;
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function viewerState(Product $product, ?Customer $customer): array
    {
        if (! $customer) {
            return [
                'authenticated' => false,
                'verified' => false,
                'can_review' => false,
                'eligible_orders' => [],
                'existing_reviews' => [],
                'reason' => 'guest',
            ];
        }

        if (! $customer->hasVerifiedEmail()) {
            return [
                'authenticated' => true,
                'verified' => false,
                'can_review' => false,
                'eligible_orders' => [],
                'existing_reviews' => [],
                'reason' => 'unverified',
            ];
        }

        $completedOrders = $this->completedOrdersForProduct($product, $customer);
        $reviewedOrderIds = Review::query()
            ->withTrashed()
            ->where('product_id', $product->id)
            ->whereIn('order_id', $completedOrders->pluck('id')->all())
            ->pluck('order_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();

        $eligibleOrders = $completedOrders
            ->reject(fn (Order $order) => in_array((int) $order->id, $reviewedOrderIds, true))
            ->values()
            ->map(fn (Order $order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'placed_label' => $order->placed_at?->locale('id')->translatedFormat('j M Y') ?? '',
            ])
            ->all();

        $existingReviews = Review::query()
            ->with('order:id,order_number')
            ->where('product_id', $product->id)
            ->where(function ($query) use ($customer, $completedOrders) {
                $query->where('customer_id', $customer->id);
                if ($completedOrders->isNotEmpty()) {
                    $query->orWhereIn('order_id', $completedOrders->pluck('id')->all());
                }
            })
            ->latest('id')
            ->get()
            ->map(fn (Review $review): array => [
                'id' => $review->id,
                'rating' => (int) $review->rating,
                'comment' => (string) ($review->comment ?? ''),
                'is_approved' => (bool) $review->is_approved,
                'order_number' => $review->order?->order_number,
                'created_label' => $review->created_at?->locale('id')->diffForHumans() ?? '',
            ])
            ->values()
            ->all();

        $canReview = count($eligibleOrders) > 0;
        $reason = $canReview
            ? 'eligible'
            : (count($existingReviews) > 0 || count($reviewedOrderIds) > 0 ? 'already_reviewed' : 'no_eligible_order');

        return [
            'authenticated' => true,
            'verified' => true,
            'can_review' => $canReview,
            'eligible_orders' => $eligibleOrders,
            'existing_reviews' => $existingReviews,
            'reason' => $reason,
        ];
    }

    /**
     * @return Collection<int, Order>
     */
    private function completedOrdersForProduct(Product $product, Customer $customer): Collection
    {
        return Order::query()
            ->where('customer_id', $customer->id)
            ->where('order_status', OrderStatus::Completed->value)
            ->where('payment_status', PaymentStatus::Paid->value)
            ->whereHas('items.variant', function ($query) use ($product) {
                $query->where('product_id', $product->id);
            })
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->get(['id', 'order_number', 'placed_at']);
    }

    private function orderAlreadyReviewed(Product $product, int $orderId): bool
    {
        return Review::query()
            ->withTrashed()
            ->where('product_id', $product->id)
            ->where('order_id', $orderId)
            ->exists();
    }
}
