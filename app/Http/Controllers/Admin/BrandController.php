<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesBulkArchive;
use App\Http\Controllers\Admin\Concerns\ManagesResourceActions;
use App\Models\Brand;
use App\Services\Admin\BrandLogoManager;
use App\Services\Admin\BulkArchiveService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
        $query = parent::indexQuery()->withCount('products');

        // "Brand tanpa logo" report: filter on the logo column so ops can
        // chase the backlog without a separate export.
        if (request('logo') === '0') {
            $query->whereNull('logo_path');
        } elseif (request('logo') === '1') {
            $query->whereNotNull('logo_path');
        }

        return $query;
    }

    protected function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Nama brand', 'required' => true],
            ['name' => 'slug', 'label' => 'Slug (opsional)'],
            ['name' => 'logo', 'label' => 'Logo brand', 'type' => 'file', 'hint' => 'PNG, JPG, atau WebP (maks. 2 MB). Logo langsung tampil di menu dropdown "Pilih brand favoritmu", halaman /brand, dan beranda.'],
            ['name' => 'sort_order', 'label' => 'Urutan', 'type' => 'number'],
            ['name' => 'is_active', 'label' => 'Aktif', 'type' => 'checkbox'],
        ];
    }

    protected function rules(Request $request, ?Model $record = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:brands,slug,'.($record?->id ?? 'NULL')],
            // Content-validated (signature + decodability) inside
            // BrandLogoManager::assertValid(); the rules here only guard the
            // basics so the error bag stays attached to the right field.
            'logo' => ['nullable', 'file', 'max:'.(BrandLogoManager::MAX_KB * 2), 'mimes:'.implode(',', BrandLogoManager::ALLOWED_EXTENSIONS)],
            'remove_logo' => ['nullable', 'boolean'],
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

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $logoFile = $request->file('logo');
        $manager = app(BrandLogoManager::class);

        // Validate the file BEFORE any row is written so an invalid upload
        // never creates a half-initialized brand.
        if ($logoFile) {
            $manager->assertValid($logoFile);
        }

        $brand = new Brand($this->brandAttributes($data));
        $oldLogoPath = null;

        DB::transaction(function () use ($brand, $logoFile, $manager) {
            $brand->save();

            if ($logoFile) {
                // Store new file first, then point the row at it: a crash
                // between the two steps leaves the old logo intact.
                $brand->logo_path = $manager->store($logoFile, $brand);
                $brand->save();
            }
        });

        return redirect()->route($this->routeName().'.index')->with('success', $this->title().' berhasil ditambahkan.');
    }

    public function update(Request $request, $id): RedirectResponse
    {
        $record = Brand::query()->findOrFail($id);
        $this->authorizeRecord($record);
        $data = $this->validated($request, $record);
        $logoFile = $request->file('logo');
        $removeLogo = $request->boolean('remove_logo');
        $manager = app(BrandLogoManager::class);

        if ($logoFile) {
            $manager->assertValid($logoFile);
        }

        $oldLogoPath = $record->logo_path;

        DB::transaction(function () use ($record, $data, $logoFile, $removeLogo, $manager) {
            $record->fill($this->brandAttributes($data));

            if ($removeLogo) {
                $record->logo_path = null;
            }

            if ($logoFile) {
                $record->logo_path = $manager->store($logoFile, $record);
            }

            $record->save();
        });

        // Delete the replaced/removed file only after the row points at the
        // new value (or none). A failure above never deletes a live logo.
        if (($logoFile || $removeLogo) && $oldLogoPath && $oldLogoPath !== $record->logo_path) {
            $manager->deleteFile($oldLogoPath);
        }

        return redirect()->route($this->routeName().'.index')->with('success', $this->title().' berhasil diperbarui.');
    }

    /**
     * Remove just the logo (keep every other brand field). The file is
     * deleted only after the row is saved without it.
     */
    public function destroyLogo(Request $request, Brand $brand): RedirectResponse
    {
        $oldLogoPath = $brand->logo_path;

        $brand->update(['logo_path' => null]);

        if ($oldLogoPath) {
            app(BrandLogoManager::class)->deleteFile($oldLogoPath);
        }

        return redirect()->route('admin.brands.edit', $brand)->with('success', 'Logo brand dihapus. Brand kembali memakai tampilan inisial.');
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

    /**
     * Strip request-only keys (file object, remove flag) so mass-assignment
     only receives real columns.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function brandAttributes(array $data): array
    {
        unset($data['logo'], $data['remove_logo']);

        return $data;
    }
}
