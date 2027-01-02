<?php

namespace App\Http\Controllers\Storefront;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\Concerns\RendersStorefrontPage;
use App\Models\Banner;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\Event;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\Branch\BranchContext;
use App\Services\CatalogListingCache;
use App\Services\ReviewService;
use App\Services\SeoManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HomeController extends Controller
{
    use RendersStorefrontPage;

    public function __construct(
        private readonly BranchContext $branches,
        private readonly CatalogListingCache $listingCache,
    ) {}

    public static function invalidateChromeCache(): void
    {
        $next = ((int) Cache::get('storefront:chrome-gen:v1', 1)) + 1;
        Cache::forever('storefront:chrome-gen:v1', $next);
        Cache::forget('storefront:active-brand-names:v1');
    }

    public function __invoke(Request $request, SeoManager $seo): Response
    {
        $branch = $this->branches->current();
        $seo->overrideMetadata(['brands' => $this->activeBrandNames()]);
        $homeSummary = $this->listingCache->forHomeSummary($branch, $seo);
        $catalogProducts = $homeSummary['items'];

        $chromeGen = (int) Cache::get('storefront:chrome-gen:v1', 1);
        $homeChrome = Cache::remember('storefront:home-chrome:v1:'.$chromeGen.':'.($branch?->id ?? 'all'), 60, fn (): array => [
            'banners' => $this->scopedBanners(),
            'homeCategories' => Category::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->limit(10)->get(),
            'homeBrands' => Brand::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->limit(12)->get(),
        ]);

        return $this->renderStorefront('home', 'home', $request, [
            'catalogProducts' => $catalogProducts,
            'homeCatalogTotal' => $homeSummary['total'],
            'products' => $catalogProducts->take(8),
            'featuredProducts' => $catalogProducts->where('is_featured', true)->take(8)->values(),
            'banners' => $homeChrome['banners'],
            'homeCategories' => $homeChrome['homeCategories'],
            'homeBrands' => $homeChrome['homeBrands'],
        ]);
    }

    public function homeCatalogApi(Request $request, SeoManager $seo): JsonResponse
    {
        $validated = $request->validate([
            'category' => ['nullable', 'string', 'max:80'],
            'sort' => ['nullable', 'in:featured,low,high,newest'],
            'page' => ['nullable', 'integer', 'min:1', 'max:500'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:24'],
        ]);

        $all = $this->listingCache->forBranch($this->branches->current(), $seo);

        return response()->json($this->listingCache->paginateForHome(
            $all,
            (string) ($validated['category'] ?? ''),
            (string) ($validated['sort'] ?? 'featured'),
            (int) ($validated['page'] ?? 1),
            (int) ($validated['per_page'] ?? 8),
        ));
    }

    public function categories(Request $request, SeoManager $seo): Response
    {
        $seo->overrideMetadata([
            'brands' => $this->activeBrandNames(),
            'categoryGroups' => $this->activeCategoryGroups(),
        ]);

        return $this->renderStorefront('categories', 'categories', $request, [
            'seoCategoryDirectory' => $seo->renderCategoryDirectoryHtml(),
        ]);
    }

    public function catalog(Request $request, SeoManager $seo): Response
    {
        $seo->overrideMetadata([
            'brands' => $this->activeBrandNames(),
            'categoryGroups' => $this->activeCategoryGroups(),
        ]);

        $filters = $request->validate([
            'category' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'size' => ['nullable', 'string', 'max:32'],
            'color' => ['nullable', 'string', 'max:100'],
            'q' => ['nullable', 'string', 'max:100'],
            'minimum' => ['nullable', 'numeric', 'min:0'],
            'maximum' => ['nullable', 'numeric', 'min:0'],
            'sort' => ['nullable', 'in:featured,low,high,newest,popular,discount'],
        ]);

        $query = $this->catalogQuery();
        $query->when($filters['category'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('category', fn (Builder $q) => $q->where('slug', $slug)->orWhere('name', $slug)))
            ->when($filters['brand'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('brand', fn (Builder $q) => $q->where('slug', $slug)->orWhere('name', $slug)))
            ->when($filters['size'] ?? null, fn (Builder $q, string $size) => $q->whereHas('variants', fn (Builder $q) => $q->where('size', $size)->where('is_active', true)))
            ->when($filters['color'] ?? null, fn (Builder $q, string $color) => $q->whereHas('variants', fn (Builder $q) => $q->where('color', $color)->where('is_active', true)))
            ->when($filters['q'] ?? null, function (Builder $q, string $term) {
                $term = '%'.$term.'%';
                $q->where(fn (Builder $q) => $q->where('name', 'like', $term)->orWhereHas('brand', fn (Builder $q) => $q->where('name', 'like', $term)));
            })
            ->when($filters['minimum'] ?? null, fn (Builder $q, string $min) => $q->whereHas('variants', fn (Builder $q) => $q->where('price', '>=', $min)->where('is_active', true)))
            ->when($filters['maximum'] ?? null, fn (Builder $q, string $max) => $q->whereHas('variants', fn (Builder $q) => $q->where('price', '<=', $max)->where('is_active', true)));

        match ($filters['sort'] ?? 'featured') {
            'low' => $query->orderByRaw('(select min(price) from product_variants where product_variants.product_id = products.id and is_active = 1) asc'),
            'high' => $query->orderByRaw('(select min(price) from product_variants where product_variants.product_id = products.id and is_active = 1) desc'),
            'newest' => $query->latest(),
            'popular' => $query->orderByDesc('sold_units')->latest(),
            default => $query->orderByDesc('is_featured')->latest(),
        };

        $paginatedProducts = $query->paginate(24)->withQueryString();
        $browserCatalog = $this->listingCache->forBranch($this->branches->current(), $seo);
        $sizes = $browserCatalog->pluck('sizes')->flatten()->filter()->unique()->sort()->values();

        return $this->renderStorefront('catalog', 'catalog', $request, [
            // The catalog controls filter the public catalog in the browser, including
            // clearing filters originally applied through a direct URL.
            'catalogProducts' => $browserCatalog,
            'products' => $paginatedProducts,
            'categories' => Category::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'brands' => Brand::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'sizes' => $sizes,
            'filters' => $filters,
        ], [
            'pagination' => [
                'currentPage' => $paginatedProducts->currentPage(),
                'lastPage' => $paginatedProducts->lastPage(),
                'total' => $paginatedProducts->total(),
            ],
            'items' => collect($paginatedProducts->items())->map(fn (Product $item): array => [
                'name' => $item->name,
                'slug' => $item->slug,
            ])->all(),
        ]);
    }

    public function brands(Request $request, SeoManager $seo): Response
    {
        $seo->overrideMetadata(['brands' => $this->activeBrandNames()]);
        $catalogProducts = $this->listingCache->forBranch($this->branches->current(), $seo);
        $requestedBrand = (string) $request->query('brand', '');
        $requestedCategory = (string) $request->query('category', '');
        $brandNames = $catalogProducts->pluck('brand.name')->filter()->unique()->values()->all();
        $selectedBrand = in_array($requestedBrand, $brandNames, true) ? $requestedBrand : 'Adidas';
        $allBrandProducts = $catalogProducts->filter(function ($item) use ($selectedBrand, $requestedCategory) {
            if ($item->brand?->name !== $selectedBrand) {
                return false;
            }

            return $requestedCategory === '' || $item->category?->name === $requestedCategory;
        })->values();
        $brandProducts = $allBrandProducts->take(24)->values();

        return $this->renderStorefront('brands', 'brands', $request, [
            'seoBrandDirectory' => $seo->renderBrandDirectoryHtml(),
            'catalogProducts' => $catalogProducts,
            'products' => $brandProducts,
        ], [
            'brandCategories' => $allBrandProducts->pluck('category.name')->filter()->unique()->values()->all(),
            'items' => $brandProducts->take(16)->map(fn ($item): array => [
                'name' => $item->name,
                'slug' => $item->slug,
            ])->all(),
        ]);
    }

    public function about(Request $request): Response
    {
        return $this->renderStorefront('about', 'about', $request, [
            'storeBranches' => $this->activeBranches(),
            'certificates' => Certificate::publishedRecords(),
        ]);
    }

    public function certificate(string $slug, Request $request): Response
    {
        $certificates = Certificate::publishedRecords()->values();
        $index = $certificates->search(fn (Certificate $item) => $item->slug === $slug);
        abort_if($index === false, 404);

        /** @var Certificate $certificate */
        $certificate = $certificates->get($index);
        $count = $certificates->count();
        $previousCertificate = $count > 1 ? $certificates->get(($index - 1 + $count) % $count) : null;
        $nextCertificate = $count > 1 ? $certificates->get(($index + 1) % $count) : null;

        return $this->renderStorefront('certificate', 'certificate', $request, [
            'certificate' => $certificate,
            'certificates' => $certificates,
            'previousCertificate' => $previousCertificate,
            'nextCertificate' => $nextCertificate,
        ], [
            'name' => $certificate->name,
            'slug' => $certificate->slug,
            'description' => $certificate->description,
            'image' => $certificate->imageUrl() ?: '',
        ]);
    }

    public function contact(Request $request): Response
    {
        return $this->renderStorefront('contact', 'contact', $request, ['storeBranches' => $this->activeBranches()]);
    }

    public function complaint(Request $request): Response
    {
        return $this->renderStorefront('complaint', 'complaint', $request);
    }

    public function policy(Request $request, string $policy): Response
    {
        return $this->renderStorefront('policies.'.$policy, 'policies.'.$policy, $request);
    }

    public function sizeGuide(Request $request): Response
    {
        return $this->renderStorefront('sizeguide', 'sizeguide', $request);
    }

    public function events(Request $request): Response
    {
        $branch = $this->branches->current();

        return $this->renderStorefront('events', 'events', $request, [
            'hasManagedEvents' => Event::query()->exists(),
            'events' => Event::query()
                ->public()
                ->when($branch, fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('branch_id')->orWhere('branch_id', $branch->id)))
                ->orderBy('sort_order')
                ->orderBy('starts_at')
                ->get(),
        ]);
    }

    public function event(Request $request): Response
    {
        if ($event = Event::query()->public()->where('slug', 'sunday-5k-run')->first()) {
            return $this->renderPublishedEvent($request, $event);
        }
        abort_if(Event::query()->where('slug', 'sunday-5k-run')->exists(), 404);

        return $this->renderStorefront('event', 'event', $request);
    }

    public function publishedEvent(Request $request, string $slug): Response|RedirectResponse
    {
        $event = Event::query()->public()->where('slug', $slug)->first();

        if ($event) {
            return $this->renderPublishedEvent($request, $event);
        }

        // Maintain compatibility for published events renamed by an admin:
        // look up the old slug and 301 to the event's current URL.
        $history = DB::table('event_slug_histories')->where('slug', $slug)->first();
        if ($history) {
            $current = Event::query()->public()->find($history->event_id);
            if ($current) {
                return redirect()->to('/kegiatan/'.rawurlencode($current->slug), 301);
            }
        }

        abort(404);
    }

    private function renderPublishedEvent(Request $request, Event $event): Response
    {
        $event->load('images');

        return $this->renderStorefront('managed-event', 'managed-event', $request, ['event' => $event], [
            'name' => $event->title_id,
            'slug' => $event->slug,
            'description' => strip_tags($event->description_id ?? ''),
            'startsAt' => $event->starts_at?->toIso8601String(),
            'endsAt' => $event->ends_at?->toIso8601String(),
            'location' => $event->location,
            'image' => $event->banner_path ? '/storage/'.ltrim($event->banner_path, '/') : '',
        ]);
    }

    public function product(string $product, Request $request, ReviewService $reviews, SeoManager $seo): Response
    {
        $product = $this->catalogQuery()->where('slug', $product)->firstOrFail()->append(['storefront_image', 'storefront_images']);

        // A product that belongs to another branch is not viewable here; it
        // behaves as if it did not exist so catalogs stay isolated.
        $branch = $this->branches->current();
        if ($branch && $product->branch_id !== null && (int) $product->branch_id !== (int) $branch->id) {
            abort(404);
        }

        $productReviews = $reviews->buildProductReviewPayload($product, $request->user('customer'));
        $activeVariants = $product->variants->where('is_active', '!=', false)->values();
        $galleryUrls = collect($product->storefront_images ?? [])
            ->map(fn (array $img) => (string) ($img['original'] ?? $img['src'] ?? ''))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $this->renderStorefront('product', 'product', $request, [
            'product' => $product,
            'productReviews' => $productReviews,
        ], [
            'name' => $product->name,
            'slug' => $product->slug,
            'branchSlug' => $seo->canonicalBranchSlug($branch),
            'branchName' => $branch?->name,
            'sku' => $activeVariants->first()?->sku ?? '',
            'brand' => $product->brand?->name,
            'category' => $product->category?->name,
            'description' => $product->description,
            'metaDescription' => $product->meta_description,
            'metaTitle' => $product->meta_title,
            'image' => $product->primary_image ? '/storage/'.ltrim($product->primary_image, '/') : '',
            'images' => $galleryUrls,
            'storefrontImage' => $product->storefront_image,
            'price' => $product->starting_price,
            'soldOut' => $product->is_sold_out,
            'sizes' => $activeVariants->pluck('size')->filter()->unique()->values()->all(),
            'variants' => $activeVariants->map(fn ($variant): array => [
                'sku' => (string) $variant->sku,
                'size' => (string) ($variant->size ?? ''),
                'color' => (string) ($variant->color ?? ''),
                'price' => (float) $variant->price,
                'inStock' => (int) ($variant->inventory?->quantity_on_hand ?? 0) > 0,
            ])->all(),
            'reviews' => $productReviews['items'] ?? [],
            'ratingAverage' => $productReviews['summary']['average'] ?? null,
            'reviewCount' => (int) ($productReviews['summary']['count'] ?? 0),
        ]);
    }

    public function branches(Request $request): Response
    {
        return $this->renderStorefront('branches', 'branches', $request);
    }

    private function activeBranches(): Collection
    {
        return Branch::query()->where('is_active', true)->orderBy('sort_order')->get();
    }

    /**
     * Banners visible in the active branch: banners owned by the branch plus
     * global banners (branch_id = null). When no branch exists, all columns.
     */
    private function scopedBanners(): Collection
    {
        $branch = $this->branches->current();

        return Banner::query()
            ->where('is_active', true)
            ->when($branch, fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('branch_id')->orWhere('branch_id', $branch->id)))
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderBy('sort_order')->get();
    }

    public function redirectToLogin(): RedirectResponse
    {
        return to_route('customer.login', [], 301);
    }

    public function redirectToRegister(): RedirectResponse
    {
        return to_route('customer.register', [], 301);
    }

    private function catalogForBrowser(Builder $query, SeoManager $seo): Collection
    {
        $branchSlug = $seo->canonicalBranchSlug($this->branches->current());

        return $query->get()->append('storefront_image')->each(function (Product $product) use ($seo, $branchSlug) {
            $product->setAttribute('storefront_url', $seo->productPath($product->slug, $branchSlug));
            $product->makeHidden(['description', 'meta_title', 'meta_description', 'deleted_at', 'updated_at', 'images']);
            foreach ($product->variants as $variant) {
                $variant->makeHidden(['product_id', 'branch_id', 'weight_grams', 'created_at', 'updated_at']);
                $variant->inventory?->makeHidden(['id', 'product_variant_id', 'branch_id', 'quantity_reserved', 'created_at', 'updated_at']);
            }
        });
    }

    private function catalogQuery(): Builder
    {
        $branch = $this->branches->current();

        return Product::query()->public()
            ->when($branch, fn (Builder $q) => $q->forBranch($branch))
            ->addSelect([
                'sold_units' => OrderItem::query()
                    ->join('orders', 'orders.id', '=', 'order_items.order_id')
                    ->join('product_variants', 'product_variants.id', '=', 'order_items.product_variant_id')
                    ->whereColumn('product_variants.product_id', 'products.id')
                    ->where('orders.payment_status', PaymentStatus::Paid->value)
                    ->where('orders.order_status', '!=', OrderStatus::Cancelled->value)
                    ->selectRaw('COALESCE(SUM(order_items.quantity), 0)'),
            ])->withAvg(['reviews as rating_average' => fn (Builder $q) => $q->where('is_approved', true)], 'rating')->with([
                'category:id,name,slug', 'brand:id,name,slug',
                'variants' => fn (HasMany $q) => $q->where('is_active', true)->with('inventory'),
                'images' => fn (HasMany $q) => $q->where('is_active', true)->orderByDesc('is_primary')->orderBy('sort_order'),
            ]);
    }

    /**
     * Active brand names for the storefront brand directory and navigation.
     *
     * @return array<int, string>
     */
    private function activeBrandNames(): array
    {
        return Cache::remember('storefront:active-brand-names:v1', 60, static fn (): array => Brand::query()
            ->where('is_active', true)
            ->orderBy('sort_order')->orderBy('name')
            ->pluck('name')->all());
    }

    /**
     * Active categories grouped for the storefront category directory/nav.
     *
     * @return array<int, array{name: string, categories: array<int, array{value: string, label: string}>}>
     */
    private function activeCategoryGroups(): array
    {
        $categories = Category::query()->where('is_active', true)
            ->orderBy('sort_order')->orderBy('name')->get();

        // Group by the top-level parent name (children fall under their root parent).
        $roots = $categories->whereNull('parent_id')->values();
        $byParent = $categories->whereNotNull('parent_id')->groupBy('parent_id');
        $groups = [];
        foreach ($roots as $root) {
            $children = $byParent->get($root->id, collect());
            $items = [];
            if ($children->isEmpty()) {
                $items[] = ['value' => $root->slug, 'label' => $root->name];
            } else {
                $items[] = ['value' => $root->slug, 'label' => $root->name];
                foreach ($children as $child) {
                    $items[] = ['value' => $child->slug, 'label' => $child->name];
                }
            }
            $groups[] = ['name' => $root->name, 'categories' => $items];
        }

        // Orphans (parent inactive/missing) still surface so no active category is hidden.
        $orphans = $categories->whereNotNull('parent_id')->filter(fn ($c) => ! $roots->contains('id', $c->parent_id));
        foreach ($orphans as $orphan) {
            $groups[] = ['name' => $orphan->name, 'categories' => [['value' => $orphan->slug, 'label' => $orphan->name]]];
        }

        return $groups;
    }
}
