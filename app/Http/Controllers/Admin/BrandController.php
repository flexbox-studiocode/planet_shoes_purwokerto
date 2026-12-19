<?php

namespace App\Http\Controllers\Admin;

use App\Models\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class BrandController extends ResourceController
{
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
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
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
}
