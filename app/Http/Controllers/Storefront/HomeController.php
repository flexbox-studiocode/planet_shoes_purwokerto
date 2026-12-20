<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\Concerns\RendersStorefrontPage;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Event;
use App\Models\Product;
use App\Services\SeoManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class HomeController extends Controller
{
    use RendersStorefrontPage;

    public function __invoke(Request $request, SeoManager $seo): Response
    {
        return $this->renderStorefront('home', 'home', $request, [
            'catalogProducts' => $this->catalogQuery()->orderByDesc('is_featured')->get(),
            'featuredProducts' => $this->catalogQuery()->where('is_featured', true)->limit(8)->get(),
            'banners' => Banner::query()
                ->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
                ->orderBy('sort_order')->get(),
            'homeCategories' => Category::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->limit(10)->get(),
            'homeBrands' => Brand::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->limit(12)->get(),
        ]);
    }

    public function categories(Request $request, SeoManager $seo): Response
    {
        return $this->renderStorefront('categories', 'categories', $request, [
            'seoCategoryDirectory' => $seo->renderCategoryDirectoryHtml(),
        ]);
    }

    public function catalog(Request $request, SeoManager $seo): Response
    {
        $filters = $request->validate([
            'category' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'size' => ['nullable', 'string', 'max:32'],
            'q' => ['nullable', 'string', 'max:100'],
            'minimum' => ['nullable', 'numeric', 'min:0'],
            'maximum' => ['nullable', 'numeric', 'min:0'],
            'sort' => ['nullable', 'in:featured,low,high,newest'],
        ]);

        $query = $this->catalogQuery();
        $query->when($filters['category'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('category', fn (Builder $q) => $q->where('slug', $slug)->orWhere('name', $slug)))
            ->when($filters['brand'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('brand', fn (Builder $q) => $q->where('slug', $slug)->orWhere('name', $slug)))
            ->when($filters['size'] ?? null, fn (Builder $q, string $size) => $q->whereHas('variants', fn (Builder $q) => $q->where('size', $size)->where('is_active', true)))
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
            default => $query->orderByDesc('is_featured')->latest(),
        };

        return $this->renderStorefront('catalog', 'catalog', $request, [
            'catalogProducts' => $query->get(),
            'products' => $query->paginate(16)->withQueryString(),
            'categories' => Category::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'brands' => Brand::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'sizes' => Product::query()->public()->join('product_variants', 'products.id', '=', 'product_variants.product_id')->where('product_variants.is_active', true)->distinct()->orderBy('product_variants.size')->pluck('product_variants.size'),
            'filters' => $filters,
        ]);
    }

    public function brands(Request $request, SeoManager $seo): Response
    {
        return $this->renderStorefront('brands', 'brands', $request, ['seoBrandDirectory' => $seo->renderBrandDirectoryHtml()]);
    }

    public function about(Request $request): Response
    {
        return $this->renderStorefront('about', 'about', $request);
    }

    public function contact(Request $request): Response
    {
        return $this->renderStorefront('contact', 'contact', $request);
    }

    public function complaint(Request $request): Response
    {
        return $this->renderStorefront('complaint', 'complaint', $request);
    }

    public function events(Request $request): Response
    {
        return $this->renderStorefront('events', 'events', $request, [
            'events' => Event::query()
                ->public()
                ->orderBy('sort_order')
                ->orderBy('starts_at')
                ->get(),
        ]);
    }

    public function event(Request $request): Response
    {
        return $this->renderStorefront('event', 'event', $request);
    }

    public function product(string $product, Request $request): Response
    {
        $product = $this->catalogQuery()->where('slug', $product)->firstOrFail();

        return $this->renderStorefront('product', 'product', $request, ['product' => $product], [
            'name' => $product->name,
            'slug' => $product->slug,
            'brand' => $product->brand?->name,
            'category' => $product->category?->name,
            'description' => $product->meta_description ?: $product->description,
        ]);
    }

    public function branches(Request $request): Response
    {
        return $this->renderStorefront('branches', 'branches', $request);
    }

    public function redirectToLogin(): RedirectResponse
    {
        return to_route('customer.login', [], 301);
    }

    public function redirectToRegister(): RedirectResponse
    {
        return to_route('customer.register', [], 301);
    }

    private function catalogQuery(): Builder
    {
        return Product::query()->public()->with([
            'category:id,name,slug', 'brand:id,name,slug',
            'variants' => fn (HasMany $q) => $q->where('is_active', true)->with('inventory'),
            'images' => fn (HasMany $q) => $q->where('is_active', true)->orderByDesc('is_primary')->orderBy('sort_order'),
            'reviews' => fn (HasMany $q) => $q->where('is_approved', true)->latest(),
        ]);
    }
}
