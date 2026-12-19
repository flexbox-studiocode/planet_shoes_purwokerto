<?php

namespace App\Http\Controllers\Admin;

use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class CategoryController extends ResourceController
{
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
        return ['name' => 'Kategori', 'slug' => 'Slug', 'products_count' => 'Produk', 'is_active' => 'Status'];
    }

    protected function indexQuery(): Builder
    {
        return parent::indexQuery()->withCount('products');
    }

    protected function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Nama kategori', 'required' => true],
            ['name' => 'slug', 'label' => 'Slug (opsional)'],
            ['name' => 'description', 'label' => 'Deskripsi', 'type' => 'textarea'],
            ['name' => 'image_path', 'label' => 'Path gambar (opsional)'],
            ['name' => 'sort_order', 'label' => 'Urutan', 'type' => 'number'],
            ['name' => 'is_active', 'label' => 'Aktif', 'type' => 'checkbox'],
        ];
    }

    protected function rules(Request $request, ?Model $record = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:categories,slug,'.($record?->id ?? 'NULL')],
            'description' => ['nullable', 'string', 'max:5000'],
            'image_path' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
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
}
