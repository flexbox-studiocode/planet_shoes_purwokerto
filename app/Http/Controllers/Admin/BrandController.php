<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesBulkArchive;
use App\Http\Controllers\Admin\Concerns\ManagesResourceActions;
use App\Models\Brand;
use App\Services\Admin\BulkArchiveService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BrandController extends ResourceController
{
    use HandlesBulkArchive;
    use ManagesResourceActions;

    public function previewUrl($record): ?string
    {
        return url('/katalog?brand='.$record->slug);
    }

    protected function canForceDestroy(Model $record): bool
    {
        return ! $record->products()->exists();
    }

    protected function forceDestroyBlockedMessage(): string
    {
        return 'Brand masih memiliki produk dan tidak dapat dihapus. Gunakan Arsip atau pindahkan produk terlebih dahulu.';
    }

    protected function model(): string
    {
        return Brand::class;
    }

    protected function title(): string
    {
        return 'Brand';
    }

    protected function routeName(): string
    {
        return 'admin.brands';
    }

    protected function columns(): array
    {
        return ['name' => 'Brand', 'products_count' => 'Produk', 'slug' => 'Slug', 'is_active' => 'Status'];
    }

    protected function indexQuery(): Builder
    {
        return parent::indexQuery()->withCount('products');
    }

    protected function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Nama brand', 'required' => true],
            ['name' => 'slug', 'label' => 'Slug (opsional)'],
            ['name' => 'logo_path', 'label' => 'Path logo (opsional)'],
            ['name' => 'sort_order', 'label' => 'Urutan', 'type' => 'number'],
            ['name' => 'is_active', 'label' => 'Aktif', 'type' => 'checkbox'],
        ];
    }

    protected function rules(Request $request, ?Model $record = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:brands,slug,'.($record?->id ?? 'NULL')],
            'logo_path' => ['nullable', 'string', 'max:255'],
            'sort_order' => [
                'nullable', 'integer', 'min:0', 'max:9999',
                function ($attribute, $value, $fail) use ($record, $request) {
                    if (! $request->boolean('is_active', true)) {
                        return;
                    }
                    $taken = Brand::slotActiveQuery()
                        ->where('sort_order', $value)
                        ->when($record?->id, fn ($q) => $q->where('id', '!=', $record->id))
                        ->exists();
                    if ($taken) {
                        $fail('Nomor urutan sudah digunakan brand aktif lain.');
                    }
                },
            ],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function destroy($id): RedirectResponse
    {
        $brand = Brand::findOrFail($id);
        if ($brand->products()->where('status', 'active')->exists()) {
            return back()->with('error', 'Tidak dapat mengarsipkan brand yang masih memiliki produk aktif.');
        }
        $brand->update(['is_active' => false]);

        return redirect()->route('admin.brands.index')->with('success', 'Brand berhasil dinonaktifkan (arsip).');
    }

    /**
     * Bulk archive brands. Brands that still own active products are skipped.
     */
    public function bulkArchive(Request $request, BulkArchiveService $archiver): RedirectResponse|JsonResponse
    {
        $parsed = $archiver->parseIds($request);
        if ($parsed['ids'] === []) {
            return $this->bulkError($request, 'Pilih minimal satu brand untuk diarsipkan.');
        }
        if (count($parsed['ids']) > BulkArchiveService::MAX_IDS) {
            return $this->bulkError($request, 'Maksimal '.BulkArchiveService::MAX_IDS.' brand per permintaan.');
        }

        $result = $archiver->archive(Brand::class, $parsed['ids'], function (Brand $brand) {
            if (! $brand->is_active) {
                return $brand->name.' sudah nonaktif.';
            }
            if ($brand->products()->where('status', 'active')->exists()) {
                return $brand->name.' masih memiliki produk aktif sehingga tidak dapat diarsipkan.';
            }
            $brand->update(['is_active' => false]);

            return null;
        });

        return $this->bulkSuccess($request, $archiver, $result, 'brand', 'brand');
    }
}
