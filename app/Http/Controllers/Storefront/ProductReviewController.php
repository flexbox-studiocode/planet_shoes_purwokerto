<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ProductReviewController extends Controller
{
    public function index(string $product, Request $request, ReviewService $reviews): JsonResponse
    {
        $productModel = Product::query()->public()->where('slug', $product)->firstOrFail();

        return response()->json(
            $reviews->buildProductReviewPayload($productModel, $request->user('customer'))
        );
    }

    public function store(string $product, Request $request, ReviewService $reviews): JsonResponse|RedirectResponse
    {
        $productModel = Product::query()->public()->where('slug', $product)->firstOrFail();
        $customer = $request->user('customer');

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'min:10', 'max:1000'],
            'order_id' => ['nullable', 'integer'],
        ], [
            'rating.required' => 'Pilih rating 1 sampai 5 bintang.',
            'rating.integer' => 'Rating harus berupa angka.',
            'rating.min' => 'Rating minimal 1 bintang.',
            'rating.max' => 'Rating maksimal 5 bintang.',
            'comment.required' => 'Tulis ulasanmu terlebih dahulu.',
            'comment.min' => 'Tulis ulasan minimal 10 karakter.',
            'comment.max' => 'Ulasan maksimal 1000 karakter.',
        ]);

        try {
            $review = $reviews->submit(
                $productModel,
                $customer,
                (int) $validated['rating'],
                (string) $validated['comment'],
                isset($validated['order_id']) ? (int) $validated['order_id'] : null,
            );
        } catch (HttpExceptionInterface $exception) {
            if (! $request->expectsJson()) {
                return back()->withErrors(['review' => $exception->getMessage()]);
            }

            return response()->json([
                'message' => $exception->getMessage(),
                'reviews' => $reviews->buildProductReviewPayload($productModel, $customer),
            ], $exception->getStatusCode());
        }

        $message = 'Terima kasih! Ulasanmu telah dikirim dan menunggu moderasi admin sebelum tampil.';

        if (! $request->expectsJson()) {
            return redirect()
                ->to(route('product', ['product' => $productModel->slug]).'#ulasan')
                ->with('success', $message);
        }

        return response()->json([
            'message' => $message,
            'review' => [
                'id' => $review->id,
                'rating' => (int) $review->rating,
                'comment' => (string) $review->comment,
                'is_approved' => (bool) $review->is_approved,
            ],
            'reviews' => $reviews->buildProductReviewPayload($productModel, $customer),
        ], 201);
    }
}
