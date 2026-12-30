<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesBulkArchive;
use App\Http\Controllers\Admin\Concerns\ManagesResourceActions;
use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Event;
use App\Models\Product;
use App\Services\Admin\BulkArchiveService;
use App\Services\Branch\BranchScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class BannerController extends Controller
{
    use HandlesBulkArchive;
    use ManagesResourceActions;

    public function __construct(private readonly BranchScope $scope) {}

    protected function model(): string
    {
        return Banner::class;
    }

    protected function routeName(): string
    {
        return 'admin.banners';
    }

    protected function title(): string
    {
        return 'Banner';
    }

    protected function columns(): array
    {
        return ['title' => 'Judul', 'is_active' => 'Aktif'];
    }

    public function previewUrl($record): ?string
    {
        return $record->link_url ? url($record->link_url) : url('/');
    }

    protected function afterForceDestroy($record): void
    {
        if ($record->image_path) {
            Storage::disk('public')->delete($record->image_path);
        }
    }

    public function index(): View
    {
        $branchId = $this->scope->activeBranchId(request(), request()->user());
        $banners = Banner::query()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))->orderBy('sort_order')->latest()->paginate(20);

        return view('admin.banners.index', ['banners' => $banners]);
    }

    public function create(): View
    {
        return view('admin.banners.form', ['banner' => new Banner(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $branchId = $this->scope->activeBranchId($request, $request->user());
        $this->scope->authorize($request->user(), $branchId);

        $data = $this->validated($request);
        $data['branch_id'] = $branchId;
        $data['image_path'] = $request->file('image')->store('banners', 'public');
        abort_unless($data['image_path'], 500, 'Gagal menyimpan gambar banner.');
        Banner::create($data);

        return redirect()->route('admin.banners.index')->with('success', 'Banner ditambahkan.');
    }

    public function edit(Banner $banner): View
    {
        $this->scope->authorize(request()->user(), $banner->branch_id);

        return view('admin.banners.form', ['banner' => $banner]);
    }

    public function update(Request $request, Banner $banner): RedirectResponse
    {
        $this->scope->authorize(request()->user(), $banner->branch_id);

        $data = $this->validated($request, false);
        $previousPath = $banner->image_path;
        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('banners', 'public');
            abort_unless($data['image_path'], 500, 'Gagal menyimpan gambar banner.');
        }
        $banner->update($data);
        if (isset($data['image_path']) && $previousPath !== $data['image_path']) {
            Storage::disk('public')->delete($previousPath);
        }

        return redirect()->route('admin.banners.index')->with('success', 'Banner diperbarui.');
    }

    public function destroy(Banner $banner): RedirectResponse
    {
        $this->scope->authorize(request()->user(), $banner->branch_id);

        $banner->update(['is_active' => false]);

        return redirect()->route('admin.banners.index')->with('success', 'Banner dinonaktifkan (arsip).');
    }

    public function restore($id): RedirectResponse
    {
        $banner = Banner::query()->findOrFail($id);
        $this->scope->authorize(request()->user(), $banner->branch_id);

        if (! $banner->is_active) {
            $banner->update(['is_active' => true]);
        }

        return redirect()->route('admin.banners.index')->with('success', 'Banner dipulihkan.');
    }

    public function forceDestroy($id): RedirectResponse
    {
        $banner = Banner::query()->findOrFail($id);
        $this->scope->authorize(request()->user(), $banner->branch_id);

        $imagePath = $banner->image_path;
        $banner->delete();
        if ($imagePath) {
            Storage::disk('public')->delete($imagePath);
        }

        return redirect()->route('admin.banners.index')->with('success', 'Banner dihapus permanen.');
    }

    public function preview($id): RedirectResponse
    {
        $banner = Banner::query()->findOrFail($id);
        $this->scope->authorize(request()->user(), $banner->branch_id);

        return redirect()->away($this->previewUrl($banner) ?? url('/'));
    }

    public function bulkArchive(Request $request, BulkArchiveService $archiver): RedirectResponse|JsonResponse
    {
        $parsed = $archiver->parseIds($request);
        if ($parsed['ids'] === []) {
            return $this->bulkError($request, 'Pilih minimal satu banner untuk diarsipkan.');
        }
        if (count($parsed['ids']) > BulkArchiveService::MAX_IDS) {
            return $this->bulkError($request, 'Maksimal '.BulkArchiveService::MAX_IDS.' banner per permintaan.');
        }

        $user = $request->user();
        $result = $archiver->archive(Banner::class, $parsed['ids'], function (Banner $banner) use ($user) {
            if (! $user?->belongsToBranch($banner->branch_id)) {
                return $banner->title.' bukan milik cabang Anda.';
            }
            if (! $banner->is_active) {
                return $banner->title.' sudah nonaktif.';
            }
            $banner->update(['is_active' => false]);

            return null;
        });

        return $this->bulkSuccess($request, $archiver, $result, 'banner', 'banner');
    }

    private function validated(Request $request, bool $imageRequired = true): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'link_url' => ['nullable', 'string', 'max:2048'],
            'destination_type' => ['nullable', 'string', 'max:32'],
            'destination_id' => ['nullable', 'integer', 'min:1'],
            'destination_url' => ['nullable', 'string', 'max:2048'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
            'image' => [$imageRequired ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);
        if (array_key_exists('sort_order', $data)) {
            $data['sort_order'] = Banner::resolveSortOrder($data['sort_order']);
        }
        $data['is_active'] = $request->boolean('is_active');
        // Destination selector drives link_url. Legacy forms that only post
        // link_url keep working untouched.
        $destinationType = $data['destination_type'] ?? null;
        $destinationUrl = $data['destination_url'] ?? null;
        if ($destinationType !== null && $destinationType !== '') {
            $data['link_url'] = $this->buildLinkUrl(
                $destinationType,
                $data['destination_id'] ?? null,
                $destinationUrl ?: $request->input('link_url')
            );
            // Drop non-DB columns to avoid mass-assignment error on create/update.
            unset($data['destination_url']);
        } elseif ($request->filled('link_url')) {
            $data['link_url'] = $request->input('link_url');
        } else {
            $data['link_url'] = $destinationUrl;
            unset($data['destination_url']);
        }
        unset($data['image']);

        return $data;
    }

    private function buildLinkUrl(?string $destinationType, ?int $destinationId, ?string $destinationUrl): string
    {
        return match ($destinationType) {
            'home' => '/',
            'catalog' => route('catalog'),
            'category' => ($catName = $destinationId ? Category::find($destinationId)?->name : null)
                ? route('catalog', ['category' => $catName])
                : '#',
            'brand' => ($brandName = $destinationId ? Brand::find($destinationId)?->name : null)
                ? ($brandName === 'Adidas' ? route('brands') : route('brands', ['brand' => $brandName]))
                : '#',
            'product' => ($productSlug = $destinationId ? Product::find($destinationId)?->slug : null)
                ? route('product', $productSlug)
                : '#',
            'branch' => route('branches'),
            'about' => route('about'),
            'contact' => route('contact'),
            'event' => ($eventSlug = $destinationId ? Event::find($destinationId)?->slug : null)
                ? route('events.detail', $eventSlug)
                : '#',
            'external' => $destinationUrl ?? '#',
            default => '#',
        };
    }
}
