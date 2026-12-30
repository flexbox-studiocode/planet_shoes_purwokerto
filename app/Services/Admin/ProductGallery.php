<?php

namespace App\Services\Admin;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProductGallery
{
    public const LIMIT = 9;

    public function validate(Request $request): array
    {
        return $request->validate([
            'images' => ['sometimes', 'array', 'list', 'max:'.self::LIMIT],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_images' => ['sometimes', 'array', 'list'],
            'remove_images.*' => ['integer', 'distinct'],
            'primary_photo' => ['nullable', 'string', 'regex:/^(saved|new):(0|[1-9][0-9]*)$/'],
            'photo_colors' => ['sometimes', 'array', 'max:'.self::LIMIT],
            'photo_colors.*' => ['nullable', 'string', 'max:32'],
        ]);
    }

    // Called inside the product transaction. The caller cleans up files on rollback.
    public function save(Product $product, array $gallery, array &$paths): void
    {
        if (! $gallery) {
            return;
        }
        $product->newQuery()->whereKey($product->id)->lockForUpdate()->firstOrFail();
        $photos = $product->activeImages()->lockForUpdate()->get()->keyBy('id');
        $removed = $gallery['remove_images'] ?? [];
        foreach ($removed as $id) {
            if (! $photos->has($id)) {
                throw ValidationException::withMessages(['images' => 'Daftar foto berubah. Muat ulang halaman.']);
            }
        }
        $kept = $photos->reject(fn ($photo) => in_array($photo->id, $removed, false));
        $files = $gallery['images'] ?? [];
        if ($files && $kept->count() + count($files) > self::LIMIT) {
            throw ValidationException::withMessages(['images' => 'Maksimal 9 foto aktif. Kurangi jumlah foto terlebih dahulu.']);
        }
        $primary = $gallery['primary_photo'] ?? null;
        $type = $index = null;
        if ($primary !== null) {
            [$type, $index] = explode(':', $primary);
            if ($type === 'saved' ? ! $kept->has($index) : ! isset($files[$index])) {
                throw ValidationException::withMessages(['images' => 'Pilih foto utama dari galeri ini.']);
            }
        }
        $colors = $gallery['photo_colors'] ?? [];
        foreach ($colors as $key => $value) {
            if (! preg_match('/^(saved|new):(0|[1-9][0-9]*)$/D', $key, $matches)
                || ($matches[1] === 'saved' ? ! $kept->has($matches[2]) : ! isset($files[$matches[2]]))) {
                throw ValidationException::withMessages(['images' => 'Foto tidak ditemukan. Muat ulang halaman.']);
            }
        }
        $hashes = [];
        if ($files) {
            foreach ($kept as $photo) {
                if ($hash = $photo->contentHash()) {
                    $hashes[$hash] = true;
                }
            }
        }
        foreach ($files as $file) {
            $hash = hash_file('sha256', $file->getRealPath());
            if (isset($hashes[$hash])) {
                throw ValidationException::withMessages(['images' => 'Foto yang sama sudah ada di galeri.']);
            }
            $hashes[$hash] = true;
        }
        foreach ($removed as $id) {
            $photos[$id]->update(['is_active' => false, 'is_primary' => false]);
        }
        $main = $kept->firstWhere('is_primary', true) ?? $kept->first();
        if ($type === 'saved') {
            $main = $kept[$index];
        }
        $order = (int) $product->images()->max('sort_order');
        $product->load(['brand:id,name', 'category:id,name']);
        foreach ($files as $position => $file) {
            $path = $this->storeNamedProductImage($file, $product);
            if (! $path) {
                throw ValidationException::withMessages(['images' => 'Foto belum tersimpan. Silakan coba lagi.']);
            }
            $paths[] = $path;
            $photo = $product->images()->create([
                'path' => $path, 'alt' => $product->defaultImageAlt(), 'is_primary' => false,
                'color' => $colors['new:'.$position] ?? null,
                'is_active' => true, 'sort_order' => ++$order,
            ]);
            $kept->put($photo->id, $photo);
            if ($primary === 'new:'.$position || ! $main) {
                $main = $photo;
            }
        }
        foreach ($kept as $photo) {
            $photo->is_primary = $photo->is($main);
            if (array_key_exists('saved:'.$photo->id, $colors)) {
                $photo->color = $colors['saved:'.$photo->id];
            }
            if ($photo->isDirty()) {
                $photo->save();
            }
        }
    }

    public function storeNamedProductImage(UploadedFile $file, Product $product): string|false
    {
        $slug = Str::limit(Str::slug($product->slug ?: $product->name) ?: 'produk', 80, '');
        $ext = strtolower((string) ($file->extension() ?: $file->getClientOriginalExtension() ?: 'jpg'));
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }
        $filename = $slug.'-'.Str::lower(Str::random(8)).'.'.$ext;

        return $file->storeAs('products', $filename, 'public');
    }
}
