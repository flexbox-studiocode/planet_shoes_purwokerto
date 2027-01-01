<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InventoryMovementType;
use App\Enums\ProductStatus;
use App\Http\Controllers\Admin\Concerns\HandlesBulkArchive;
use App\Http\Controllers\Admin\Concerns\ManagesResourceActions;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Services\Admin\BulkArchiveService;
use App\Services\Admin\ProductGallery;
use App\Services\Branch\BranchScope;
use App\Services\Inventory\InventoryService;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductController extends Controller
{
    use HandlesBulkArchive;
    use ManagesResourceActions;

    public function __construct(private readonly BranchScope $scope) {}

    /**
     * The branch id limiting this admin's catalog view (null = all branches).
     */
    private function branchId(): ?int
    {
        return $this->scope->activeBranchId(request(), request()->user());
    }

    protected function model(): string
    {
        return Product::class;
    }

    protected function routeName(): string
    {
        return 'admin.products';
    }

    protected function title(): string
    {
        return 'Produk';
    }

    protected function columns(): array
    {
        return ['name' => 'Nama', 'slug' => 'Slug'];
    }

    public function previewUrl($record): ?string
    {
        return url('/produk/'.$record->slug);
    }

    public function forceDestroy(Product $product): RedirectResponse
    {
        $this->scope->authorize(request()->user(), $product->branch_id);

        $redirect = redirect()->route('admin.products.index');
        $paths = DB::transaction(function () use ($product) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);
            // Lock variants before checking references so checkout cannot attach a new order item.
            $locked->variants()->lockForUpdate()->pluck('id');
            if ($locked->variants()->has('orderItems')->exists()) {
                return null;
            }

            $paths = $locked->images()->pluck('path')->unique();
            // Foreign keys cascade to variants, inventories and images.
            $locked->forceDelete();

            return $paths;
        });

        if ($paths === null) {
            return $redirect->with('error', 'Produk pernah dipesan. Gunakan Arsipkan untuk menjaga riwayat pesanan.');
        }

        // Only remove unshared uploads once the database transaction has succeeded.
        $uploads = $paths->filter(fn ($path) => preg_match('~^products/[a-zA-Z0-9_-]+\.(?:png|jpe?g|webp)$~iD', $path));
        $shared = ProductImage::whereIn('path', $uploads)->pluck('path');
        $unused = $uploads->diff($shared)->values()->all();
        if ($unused && ! Storage::disk('public')->delete($unused)) {
            return $redirect->with('error', 'Produk sudah dihapus, tetapi sebagian file foto belum terhapus.');
        }

        return $redirect->with('success', 'Produk berhasil dihapus permanen.');
    }

    public function trash(Product $product): RedirectResponse
    {
        $this->scope->authorize(request()->user(), $product->branch_id);
        $deleted = DB::transaction(function () use ($product) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);
            $locked->variants()->lockForUpdate()->pluck('id');

            return ! $locked->variants()->has('orderItems')->exists() && $locked->delete();
        });

        return $deleted
            ? redirect()->route('admin.products.index')->with('success', 'Produk dipindahkan ke Sampah. Kamu bisa memulihkannya di sana.')
            : redirect()->route('admin.products.index')->with('error', 'Produk pernah dipesan. Gunakan Arsipkan untuk menjaga riwayat pesanan.');
    }

    public function recover(Product $product): RedirectResponse
    {
        $this->scope->authorize(request()->user(), $product->branch_id);
        abort_unless($product->trashed(), 404);
        $product->restore();

        return redirect()->route('admin.products.index', ['status' => $product->status->value])
            ->with('success', 'Produk berhasil dipulihkan dengan status sebelumnya.');
    }

    /** Restore product: re-activate archived (inactive) product. */
    public function restore(Product $product): RedirectResponse
    {
        $this->scope->authorize(request()->user(), $product->branch_id);

        if ($product->status === ProductStatus::Active) {
            return redirect()->route('admin.products.index')->with('error', 'Produk masih aktif.');
        }
        $product->update(['status' => ProductStatus::Active]);

        return redirect()->route('admin.products.index')->with('success', 'Produk berhasil dipulihkan (aktif kembali).');
    }

    public function index(Request $request): View
    {
        $branchId = $this->branchId();

        $catalog = Product::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->with(['category', 'brand', 'variants.inventory', 'images', 'branch'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q')->trim().'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('slug', 'like', $term)->orWhereHas('variants', fn ($variants) => $variants->where('sku', 'like', $term)));
            })
            ->when($request->filled('brand_id'), fn ($q) => $q->where('brand_id', $request->integer('brand_id')))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')));

        $filtered = (clone $catalog)
            ->when($request->input('stock') === 'sold_out', fn ($q) => $q->whereSoldOut())
            ->when($request->input('stock') === 'available', fn ($q) => $q->whereSoldOut(false))
            ->when($request->input('stock') === 'low', fn ($q) => $q->whereLowStock());
        $counts = (clone $filtered)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $trash = $request->input('status') === 'trash';
        if ($trash) {
            abort_unless($request->user()->canManage('manage-catalog'), 403);
        }
        $trashCount = $request->user()->canManage('manage-catalog') ? (clone $filtered)->onlyTrashed()->count() : 0;
        $status = fn ($q) => $trash ? $q->onlyTrashed() : $q->where('status', $request->string('status'));
        $products = $filtered
            ->withExists(['variants as has_order_history' => fn ($query) => $query->has('orderItems')])
            ->when($request->filled('status'), $status)
            ->when($request->input('sort') === 'name', fn ($q) => $q->orderBy('name'), fn ($q) => $q->orderByDesc('id'))
            ->paginate(in_array($request->integer('per_page'), [20, 50, 100], true) ? $request->integer('per_page') : 20)
            ->withQueryString();

        $drafts = $request->user()->canManage('manage-catalog')
            ? DB::table('product_editor_drafts')->where('user_id', $request->user()->id)
                ->where(fn ($q) => $q->where('branch_id', $branchId)->whereNull('product_id')
                    ->orWhereIn('product_id', $products->pluck('id')))
                ->pluck('product_id')
            : collect();

        return view('admin.products.index', [
            'drafts' => $drafts,
            'products' => $products,
            'counts' => $counts,
            'trashCount' => $trashCount,
            'soldOutCount' => $catalog->when($request->filled('status'), $status)->whereSoldOut()->count(),
            'categories' => Category::query()->orderBy('name')->get(),
            'brands' => Brand::query()->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.products.form', [
            'record' => new Product(['status' => ProductStatus::Draft]),
            'draftBranchId' => $this->branchId(),
            'categories' => Category::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'brands' => Brand::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        try {
            return $this->createProduct($request);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('admin.products.create'));
        }
    }

    private function createProduct(Request $request): RedirectResponse|JsonResponse
    {
        $data = $this->validated($request);
        $data['slug'] = ($data['slug'] ?? null) ?: Str::slug($data['name']);
        $data['branch_id'] = $this->branchId();
        $initial = ['variants' => $this->validatedNewVariants($request)];
        $gallery = app(ProductGallery::class)->validate($request);
        $paths = [];
        try {
            $product = DB::transaction(function () use ($data, $initial, $request, $gallery, &$paths) {
                $product = Product::create($data);
                foreach ($initial['variants'] ?? [] as $index => $row) {
                    $sku = $row['sku'] ?: 'PS-'.$product->id.'-'.($index + 1).'-'.Str::upper(Str::random(6));
                    $variant = $product->variants()->create([
                        'branch_id' => $product->branch_id,
                        'sku' => $sku, 'size' => $row['size'], 'color' => $row['color'],
                        'price' => $row['price'], 'compare_at_price' => $row['compare_at_price'] ?? null, 'is_active' => true,
                    ]);
                    app(InventoryService::class)->adjust($variant, (int) $row['quantity'], InventoryMovementType::InitialStock, $request->user(), 'Stok awal produk');
                }
                app(ProductGallery::class)->save($product, $gallery, $paths);
                $this->finishDraft($request, null, $product->branch_id);

                return $product;
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($paths);
            throw $exception;
        }

        return $this->savedProduct($request, $product, 'Produk berhasil disimpan.');
    }

    private function validatedNewVariants(Request $request, ?Product $product = null): array
    {
        $rows = $request->input('variants', []);
        if (is_array($rows)) {
            foreach ($rows as &$row) {
                if (! is_array($row)) {
                    continue;
                }
                foreach (['sku', 'color', 'size'] as $field) {
                    if (! array_key_exists($field, $row)) {
                        $row[$field] = null;
                    } elseif (is_string($row[$field])) {
                        $row[$field] = trim($row[$field]);
                    }
                }
                if ($row['color'] === '') {
                    $row['color'] = null;
                }
            }
            unset($row);
            if ($request->input('status') === 'draft') {
                $rows = array_values(array_filter($rows, static function ($row) {
                    if (! is_array($row)) {
                        return true;
                    }
                    foreach (['sku', 'color', 'size', 'price', 'compare_at_price'] as $field) {
                        if (($row[$field] ?? null) !== null && $row[$field] !== '') {
                            return true;
                        }
                    }

                    return ! in_array($row['quantity'] ?? 0, [0, '0', ''], true);
                }));
            }
            $request->merge(['variants' => $rows]);
        }
        $initial = $request->validate([
            'variants' => ['sometimes', 'array', 'list', 'max:100'],
            'variants.*' => ['array'],
            'variants.*.sku' => ['nullable', 'string', 'max:100', 'distinct:ignore_case', 'unique:product_variants,sku'],
            'variants.*.size' => ['required', 'string', 'max:32'],
            'variants.*.color' => ['nullable', 'string', 'max:32'],
            'variants.*.price' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'variants.*.compare_at_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'variants.*.quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
        ], [
            'variants.*.size.required' => 'Isi ukuran untuk setiap variasi.',
            'variants.*.price.required' => 'Isi harga jual untuk setiap variasi.',
            'variants.*.quantity.required' => 'Isi stok. Masukkan 0 jika stok habis.',
            'variants.*.sku.unique' => 'SKU sudah digunakan. Gunakan kode lain atau kosongkan untuk membuatnya otomatis.',
            'variants.*.sku.distinct' => 'Gunakan SKU yang berbeda pada setiap variasi.',
        ]);
        $combinations = $product ? $product->variants->map(fn ($variant) => json_encode([mb_strtolower($variant->size), mb_strtolower($variant->color ?? '')]))->all() : [];
        if ($product && count($initial['variants'] ?? []) > 0 && $product->variants->count() + count($initial['variants']) > 100) {
            throw ValidationException::withMessages(['variants' => 'Maksimal 100 kombinasi warna dan ukuran per produk.']);
        }
        foreach ($initial['variants'] ?? [] as $index => $row) {
            $key = json_encode([mb_strtolower($row['size']), mb_strtolower($row['color'] ?? '')]);
            if (in_array($key, $combinations, true)) {
                throw ValidationException::withMessages(['variants.'.$index.'.size' => 'Kombinasi warna dan ukuran sudah ada. Gunakan satu baris per variasi.']);
            }
            $combinations[] = $key;
        }
        return $initial['variants'] ?? [];
    }

    public function show(Product $product): View
    {
        $this->scope->authorize(request()->user(), $product->branch_id);

        return view('admin.products.detail', ['record' => $product->load(['category', 'brand', 'branch', 'variants.inventory', 'images'])]);
    }

    public function edit(Product $product): View
    {
        $this->scope->authorize(request()->user(), $product->branch_id);

        $product->load(['variants.inventory', 'images']);

        return view('admin.products.form', [
            'record' => $product,
            'draftBranchId' => $product->branch_id,
            'categories' => Category::query()->orderBy('name')->get(),
            'brands' => Brand::query()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        $this->scope->authorize($request->user(), $product->branch_id);

        try {
            return $this->updateProduct($request, $product);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('admin.products.edit', $product));
        }
    }

    private function updateProduct(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        $data = $this->validated($request, $product);
        $data['slug'] = ($data['slug'] ?? null) ?: Str::slug($data['name']);
        $initial = $this->validatedNewVariants($request, $product);
        $updates = $request->validate([
            'variant_updates' => ['sometimes', 'array', 'max:100'],
            'variant_updates.*' => ['array'],
            'variant_updates.*.price' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999999999'],
            'variant_updates.*.compare_at_price' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999999'],
            'variant_updates.*.quantity' => ['sometimes', 'required', 'integer', 'min:0', 'max:1000000'],
            'variant_updates.*.original_quantity' => ['required_with:variant_updates.*.quantity', 'integer', 'min:0'],
        ])['variant_updates'] ?? [];
        foreach ($updates as $row) {
            if (array_key_exists('quantity', $row)) {
                abort_unless($request->user()->canManage('manage-inventory'), 403);
            }
        }
        $gallery = app(ProductGallery::class)->validate($request);
        $paths = [];
        try {
            DB::transaction(function () use ($product, $data, $initial, $updates, $request, $gallery, &$paths) {
                $product->newQuery()->whereKey($product->id)->lockForUpdate()->firstOrFail();
                $product->load('variants');
                $this->validatedNewVariants($request, $product);
                $product->update($data);
                foreach ($initial as $index => $row) {
                    $sku = $row['sku'] ?: 'PS-'.$product->id.'-'.Str::upper(Str::random(10));
                    $variant = $product->variants()->create([
                        'branch_id' => $product->branch_id,
                        'sku' => $sku, 'size' => $row['size'], 'color' => $row['color'],
                        'price' => $row['price'], 'compare_at_price' => $row['compare_at_price'] ?? null, 'is_active' => true,
                    ]);
                    app(InventoryService::class)->adjust($variant, (int) $row['quantity'], InventoryMovementType::InitialStock, $request->user(), 'Stok awal ukuran baru');
                }
                foreach ($updates as $id => $row) {
                    $variant = $product->variants()->whereKey($id)->lockForUpdate()->first();
                    if (! $variant) {
                        throw ValidationException::withMessages(['variant_updates' => 'Variasi tidak ditemukan pada produk ini. Muat ulang halaman.']);
                    }
                    $variant->update(array_intersect_key($row, array_flip(['price', 'compare_at_price'])));
                    if (array_key_exists('quantity', $row)) {
                        $inventory = $variant->inventory()->lockForUpdate()->first();
                        $current = (int) ($inventory?->quantity_on_hand ?? 0);
                        if ($current !== (int) $row['original_quantity']) {
                            throw ValidationException::withMessages(['variant_updates' => 'Stok telah berubah sejak halaman dibuka. Muat ulang sebelum mengubah stok.']);
                        }
                        $delta = (int) $row['quantity'] - $current;
                        if ($delta !== 0) {
                            app(InventoryService::class)->adjust($variant, $delta, InventoryMovementType::StockAdjustment, $request->user(), 'Penyesuaian dari editor produk');
                        }
                    }
                }
                app(ProductGallery::class)->save($product, $gallery, $paths);
                $this->finishDraft($request, $product->id, $product->branch_id);
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($paths);
            throw $exception;
        }

        return $this->savedProduct($request, $product, 'Produk berhasil diperbarui.');
    }

    private function finishDraft(Request $request, ?int $productId, ?int $branchId): void
    {
        if (! $request->filled('draft_version')) {
            return;
        }
        $deleted = DB::table('product_editor_drafts')
            ->where('user_id', $request->user()->id)
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->where('version', $request->input('draft_version'))
            ->delete();
        if (! $deleted) {
            throw ValidationException::withMessages(['draft_version' => 'Draf sudah berubah. Muat ulang sebelum menyimpan.']);
        }
    }

    private function savedProduct(Request $request, Product $product, string $message): RedirectResponse|JsonResponse
    {
        $request->session()->flash('success', $message);
        $url = route('admin.products.edit', $product, false);
        return $request->expectsJson() ? response()->json(['redirect' => $url]) : redirect()->to($url);
    }

    /**
     * Products referenced by orders are archived, never deleted.
     */
    public function destroy(Product $product): RedirectResponse
    {
        $this->scope->authorize(request()->user(), $product->branch_id);

        $product->update(['status' => ProductStatus::Inactive]);

        return redirect()->route('admin.products.index')->with('success', 'Produk dinonaktifkan (arsip) agar histori transaksi tetap aman.');
    }

    /**
     * Bulk archive: set status to inactive for every selected product.
     */
    public function bulkArchive(Request $request, BulkArchiveService $archiver): RedirectResponse|JsonResponse
    {
        $parsed = $archiver->parseIds($request);
        if ($parsed['ids'] === []) {
            return $this->bulkError($request, 'Pilih minimal satu produk untuk diarsipkan.');
        }
        if (count($parsed['ids']) > BulkArchiveService::MAX_IDS) {
            return $this->bulkError($request, 'Maksimal '.BulkArchiveService::MAX_IDS.' produk per permintaan.');
        }

        $user = $request->user();
        $result = $archiver->archive(Product::class, $parsed['ids'], function (Product $product) use ($user) {
            if (! $user?->belongsToBranch($product->branch_id)) {
                return $product->name.' bukan milik cabang Anda.';
            }
            if ($product->status === ProductStatus::Inactive) {
                return $product->name.' sudah nonaktif.';
            }
            $product->update(['status' => ProductStatus::Inactive]);

            return null;
        });

        return $this->bulkSuccess($request, $archiver, $result, 'produk', 'produk');
    }

    public function storeVariant(Request $request, Product $product): RedirectResponse
    {
        $this->scope->authorize($request->user(), $product->branch_id);

        $this->normalizeMoneyInput($request, ['price', 'compare_at_price']);
        // Trim and normalize SKU for consistent uniqueness validation
        $sku = $request->input('sku');
        $request->merge(['sku' => $sku !== null ? trim((string) $sku) : null]);
        $request->merge(['color' => $request->input('color') !== null && $request->input('color') !== '' ? trim((string) $request->input('color')) : null]);
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:100', 'unique:product_variants,sku'],
            'size' => ['required', 'string', 'max:32'],
            'color' => ['nullable', 'string', 'max:32'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $quantity = (int) $data['quantity'];
        unset($data['quantity']);
        $data['is_active'] = $request->boolean('is_active', true);

        // Guard: a product cannot hold two variants with the same size+color
        // (DB has a unique index, and a repeat submit must not duplicate rows).
        $duplicate = $product->variants()
            ->where('size', $data['size'])
            ->where('color', $data['color'])
            ->when($data['color'] === null, fn ($q) => $q->whereNull('color'))
            ->exists();

        if ($duplicate) {
            return back()
                ->withInput()
                ->withErrors(['size' => 'Varian dengan ukuran dan warna yang sama sudah ada untuk produk ini.']);
        }

        try {
            $variant = DB::transaction(function () use ($product, $data, $quantity, $request) {
                $variant = $product->variants()->create($data + ['branch_id' => $product->branch_id]);
                app(InventoryService::class)->adjust($variant, $quantity, InventoryMovementType::InitialStock, $request->user(), 'Stok awal varian');

                return $variant;
            });
        } catch (QueryException $exception) {
            return back()
                ->withInput()
                ->withErrors(['sku' => 'Varian atau SKU ini sudah tersimpan. Muat ulang halaman untuk melihat data terbaru.']);
        }

        return redirect()->route('admin.products.edit', $product)->with('success', 'Varian '.$variant->sku.' ditambahkan.');
    }

    public function updateVariant(Request $request, Product $product, ProductVariant $variant): RedirectResponse
    {
        $this->scope->authorize($request->user(), $product->branch_id);

        abort_unless($variant->product_id === $product->id, 404);
        $this->normalizeMoneyInput($request, ['price', 'compare_at_price']);
        $sku = $request->input('sku');
        $request->merge(['sku' => $sku !== null ? trim((string) $sku) : null]);
        $request->merge(['color' => $request->input('color') !== null && $request->input('color') !== '' ? trim((string) $request->input('color')) : null]);
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:100', 'unique:product_variants,sku,'.$variant->id],
            'size' => ['required', 'string', 'max:32'],
            'color' => ['nullable', 'string', 'max:32'],
            'price' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999999999'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['is_active'] = $request->boolean('is_active', true);

        // Guard: no other variant of the same product may share size+color.
        $duplicate = $product->variants()
            ->whereKeyNot($variant->id)
            ->where('size', $data['size'])
            ->where('color', $data['color'])
            ->when($data['color'] === null, fn ($q) => $q->whereNull('color'))
            ->exists();

        if ($duplicate) {
            return back()
                ->withInput()
                ->withErrors(['size' => 'Varian dengan ukuran dan warna yang sama sudah ada untuk produk ini.']);
        }

        DB::transaction(function () use ($variant, $data) {
            $variant->update($data);
        });

        return redirect()->route('admin.products.edit', $product)->with('success', 'Varian diperbarui.');
    }

    public function destroyVariant(Product $product, ProductVariant $variant): RedirectResponse
    {
        $this->scope->authorize(request()->user(), $product->branch_id);

        abort_unless($variant->product_id === $product->id, 404);
        $variant->update(['is_active' => false]);

        return redirect()->route('admin.products.edit', $product)->with('success', 'Varian dinonaktifkan.');
    }

    public function storeImage(Request $request, Product $product): RedirectResponse
    {
        $this->scope->authorize($request->user(), $product->branch_id);

        $request->validate([
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'alt' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['nullable', 'boolean'],
        ]);

        // Store the file first so a failed upload never corrupts existing DB rows.
        try {
            $path = app(ProductGallery::class)->storeNamedProductImage($request->file('image'), $product);
        } catch (\Throwable $exception) {
            return back()->withInput()->withErrors(['image' => 'Gagal menyimpan gambar. Coba lagi.']);
        }

        if (! $path) {
            return back()->withInput()->withErrors(['image' => 'Gagal menyimpan gambar.']);
        }

        $product->loadMissing(['brand:id,name', 'category:id,name']);

        try {
            DB::transaction(function () use ($product, $request, $path) {
                $product->newQuery()->whereKey($product->id)->lockForUpdate()->firstOrFail();
                $count = $product->activeImages()->count();
                if ($count >= ProductGallery::LIMIT) {
                    throw ValidationException::withMessages(['image' => 'Maksimal 9 foto aktif.']);
                }
                $isPrimary = $count === 0 || $request->boolean('is_primary');
                if ($isPrimary) {
                    $product->images()->where('is_active', true)->update(['is_primary' => false]);
                }
                $product->images()->create([
                    'path' => $path,
                    'alt' => $product->defaultImageAlt($request->input('alt')),
                    'is_primary' => $isPrimary,
                    'is_active' => true,
                    'sort_order' => (int) $product->images()->max('sort_order') + 1,
                ]);
            });
        } catch (\Throwable $exception) {
            // Roll back the file if the DB row could not be created.
            Storage::disk('public')->delete($path);

            if ($exception instanceof ValidationException) {
                throw $exception;
            }

            return back()->withInput()->withErrors(['image' => 'Gagal menyimpan data gambar.']);
        }

        return redirect()->route('admin.products.edit', $product)->with('success', 'Gambar ditambahkan.');
    }

    public function destroyImage(Product $product, ProductImage $image): RedirectResponse
    {
        $this->scope->authorize(request()->user(), $product->branch_id);

        abort_unless($image->product_id === $product->id, 404);
        DB::transaction(function () use ($product, $image) {
            $product->newQuery()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $image->update(['is_active' => false, 'is_primary' => false]);
            if (! $product->activeImages()->where('is_primary', true)->exists()) {
                $product->activeImages()->first()?->update(['is_primary' => true]);
            }
        });

        return redirect()->route('admin.products.edit', $product)->with('success', 'Gambar dinonaktifkan (arsip).');
    }

    /**
     * Strip rupiah formatting ("Rp150.000" / "150.000") from the given fields
     * so validation and the DB only ever see a clean numeric amount.
     */
    private function normalizeMoneyInput(Request $request, array $fields): void
    {
        foreach ($fields as $field) {
            if (! $request->has($field)) {
                continue;
            }
            $value = $request->input($field);
            if (is_string($value) && preg_match('/[Rp.,\s]/i', $value)) {
                $request->merge([$field => Money::parseRupiahInput($value)]);
            }
        }
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        if ($request->filled('name') && ! $request->filled('slug')) {
            $request->merge(['slug' => Str::slug($request->string('name'))]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:products,slug,'.($product?->id ?? 'NULL')],
            'category_id' => ['required', 'exists:categories,id', $this->activeMasterRule('categories', $product?->category_id)],
            'brand_id' => ['nullable', 'exists:brands,id', $this->activeMasterRule('brands', $product?->brand_id)],
            'description' => ['nullable', 'string', 'max:20000'],
            'status' => ['required', 'in:draft,active,inactive'],
            'is_featured' => ['nullable', 'boolean'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'sort_order' => [
                'nullable', 'integer', 'min:0', 'max:9999',
                function ($attribute, $value, $fail) use ($product, $request) {
                    if ($request->input('status') === ProductStatus::Active->value && ! (new Product)->isSortOrderUnique($value, $product?->id)) {
                        $fail('Nomor urutan sudah digunakan produk aktif lain.');
                    }
                },
            ],
        ], [
            'slug.unique' => 'Alamat produk sudah dipakai. Ubah alamat di Pengaturan tambahan.',
        ]);
        $data['is_featured'] = $request->boolean('is_featured');

        if (array_key_exists('sort_order', $data)) {
            $data['sort_order'] = (new Product)->resolveSortOrder($data['sort_order'], $product?->id);
        }

        return $data;
    }

    /**
     * Master data (brand/category) selected for a product must be active, unless
     * it is the value already linked to this product (keeps archived relations
     * intact when editing an existing product).
     */
    private function activeMasterRule(string $table, ?int $existingId): \Closure
    {
        return function ($attribute, $value, $fail) use ($table, $existingId) {
            if ($value === null || $value === '') {
                return;
            }
            if ($existingId !== null && (int) $value === (int) $existingId) {
                return; // keep existing relation even if it is now archived
            }
            $isActive = DB::table($table)->where('id', $value)->value('is_active');
            if (! $isActive) {
                $fail('Pilihan '.($table === 'brands' ? 'brand' : 'kategori').' tidak aktif. Pilih data yang masih aktif.');
            }
        };
    }
}
