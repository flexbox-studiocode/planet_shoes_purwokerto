<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Services\Branch\BranchScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function __construct(private readonly BranchScope $scope) {}

    public function index(Request $request): View
    {
        $branchId = $this->scope->activeBranchId($request, $request->user());

        $reviews = Review::query()
            ->with(['product', 'order'])
            ->when($branchId !== null, fn ($q) => $q->whereHas('product', fn ($p) => $p->where('branch_id', $branchId)))
            ->when($request->filled('status'), function ($query) use ($request) {
                $query->where('is_approved', (string) $request->string('status') === 'approved');
            })
            ->latest()
            ->paginate(30)
            ->withQueryString();

        return view('admin.reviews.index', ['reviews' => $reviews]);
    }

    public function approve(Request $request, Review $review): RedirectResponse
    {
        $this->scope->authorize($request->user(), $review->product?->branch_id ?? $review->order?->branch_id);
        $review->update(['is_approved' => true]);

        return back()->with('success', 'Ulasan disetujui.');
    }

    public function destroy(Request $request, Review $review): RedirectResponse
    {
        $this->scope->authorize($request->user(), $review->product?->branch_id ?? $review->order?->branch_id);
        $review->delete();

        return back()->with('success', 'Ulasan diarsipkan.');
    }
}
