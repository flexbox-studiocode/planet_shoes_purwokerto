<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesBulkArchive;
use App\Http\Controllers\Admin\Concerns\ManagesResourceActions;
use App\Models\Category;
use App\Services\Admin\BulkArchiveService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends ResourceController
{
    use HandlesBulkArchive;
    use ManagesResourceActions;

    public function previewUrl($record): ?string
    {
        return url('/katalog?category='.$record->slug);
    }

    protected function canForceDestroy(Model $record): bool
    {
        return ! $record->products()->exists() && ! $record->children()->exists();
    }

    protected function forceDestroyBlockedMessage(): string
    {
        return 'Kategori masih memiliki produk atau subkategori dan tidak dapat dihapus. Arsipkan atau pindahkan isinya terlebih dahulu.';
    }

    protected function model(): string
    {
        return Category::class;
    }

    protected function title(): string
    {
        return 'Kategori';
    }

    protected function routeName(): string
    {
        return 'admin.categories';
    }

    protected function columns(): array
    {
        return ['name' => 'Kategori', 'parent_name' => 'Induk', 'slug' => 'Slug', 'products_count' => 'Produk', 'is_active' => 'Status'];
    }

    protected function indexQuery(): Builder
    {
        return parent::indexQuery()->with(['parent', 'children'])->withCount('products');
    }

    protected function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Nama kategori', 'required' => true],
            ['name' => 'parent_id', 'label' => 'Kategori induk (opsional)', 'type' => 'select', 'options' => $this->parentOptions()],
            ['name' => 'slug', 'label' => 'Slug (opsional)'],
            ['name' => 'description', 'label' => 'Deskripsi', 'type' => 'textarea'],
            ['name' => 'image_path', 'label' => 'Path gambar (opsional)'],
            ['name' => 'sort_order', 'label' => 'Urutan', 'type' => 'number'],
            ['name' => 'is_active', 'label' => 'Aktif', 'type' => 'checkbox'],
        ];
    }

    /**
     * Parent selector options: root categories only, excluding the current
     * record and its own descendants so the tree can never cycle.
     *
     * @return array<int|string, string>
     */
    private function parentOptions(): array
    {
        $record = request()->route('category');
        $excluded = [];
        if ($record instanceof Category) {
            $excluded = array_merge([$record->id], $record->descendantIds());
        }

        return ['' => '— Tanpa induk (kategori utama)']
            + Category::query()
                ->roots()
                ->when($excluded !== [], fn ($query) => $query->whereNotIn('id', $excluded))
                ->orderBy('sort_order')
                ->orderBy('name')
                ->pluck('name', 'id')
                ->all();
    }

    protected function rules(Request $request, ?Model $record = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'parent_id' => [
                'nullable', 'integer', 'exists:categories,id',
                function ($attribute, $value, $fail) use ($record) {
                    if ($value === null || $value === '') {
                        return;
                    }
                    if ($record && (int) $value === (int) $record->id) {
                        $fail('Kategori tidak dapat menjadi induk dirinya sendiri.');

                        return;
                    }
                    if ($record && in_array((int) $value, $record->descendantIds(), true)) {
                        $fail('Kategori tidak dapat memilih keturunannya sebagai induk.');
                    }
                    if (! Category::roots()->whereKey($value)->exists()) {
                        $fail('Kategori induk harus berupa kategori utama (tanpa induk).');
                    }
                },
            ],
            'slug' => ['nullable', 'string', 'max:255', 'unique:categories,slug,'.($record?->id ?? 'NULL')],
            'description' => ['nullable', 'string', 'max:5000'],
            'image_path' => ['nullable', 'string', 'max:255'],
            'sort_order' => [
                'nullable', 'integer', 'min:0', 'max:9999',
                function ($attribute, $value, $fail) use ($record, $request) {
                    if (! $request->boolean('is_active', true)) {
                        return;
                    }
                    $taken = Category::slotActiveQuery()
                        ->where('sort_order', $value)
                        ->when($record?->id, fn ($q) => $q->where('id', '!=', $record->id))
                        ->exists();
                    if ($taken) {
                        $fail('Nomor urutan sudah digunakan kategori aktif lain.');
                    }
                },
            ],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function destroy($id): RedirectResponse
    {
        $category = Category::findOrFail($id);
        if ($category->products()->where('status', 'active')->exists()) {
            return back()->with('error', 'Tidak dapat mengarsipkan kategori yang masih memiliki produk aktif.');
        }
        $category->update(['is_active' => false]);

        return redirect()->route('admin.categories.index')->with('success', 'Kategori berhasil dinonaktifkan (arsip).');
    }

    /**
     * Bulk archive categories. Categories that still own active products are skipped
     * with a clear reason so the admin knows exactly which rows failed and why.
     */
    public function bulkArchive(Request $request, BulkArchiveService $archiver): RedirectResponse|JsonResponse
    {
        $parsed = $archiver->parseIds($request);
        if ($parsed['ids'] === []) {
            return $this->bulkError($request, 'Pilih minimal satu kategori untuk diarsipkan.');
        }
        if (count($parsed['ids']) > BulkArchiveService::MAX_IDS) {
            return $this->bulkError($request, 'Maksimal '.BulkArchiveService::MAX_IDS.' kategori per permintaan.');
        }

        $result = $archiver->archive(Category::class, $parsed['ids'], function (Category $category) {
            if (! $category->is_active) {
                return $category->name.' sudah nonaktif.';
            }
            if ($category->products()->where('status', 'active')->exists()) {
                return $category->name.' masih memiliki produk aktif sehingga tidak dapat diarsipkan.';
            }
            $category->update(['is_active' => false]);

            return null;
        });

        return $this->bulkSuccess($request, $archiver, $result, 'kategori', 'kategori');
    }
}
