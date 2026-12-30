<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Idempotent seeder for master brands and categories.
 * Sources data from Daftar_Brand_&_kategori.xlsx / .md master files.
 * Does NOT reactivate archived data; only inserts new rows.
 * Reports: added, kept (already existed), skipped (duplicate name but handled).
 */
class MasterCatalogSeeder extends Seeder
{
    /** @var array<int, string> brand names keyed by index from master list */
    protected $brandsAdded = 0;

    protected $brandsKept = 0;

    protected $brandsSkipped = 0;

    /** @var array<int, string> category names keyed by index from master list */
    protected $categoriesAdded = 0;

    protected $categoriesKept = 0;

    protected $categoriesSkipped = 0;

    public function run(): void
    {
        // --- Brands from master list (49 names from .md) ---
        $masterBrands = [
            'ACME', 'Adidas', 'Air Pro', 'Ardiles', 'Asics', 'ASIS', 'Avo', 'Ayres',
            'Desle', 'Diego', 'Eagle', 'FAT', 'Fixch', 'FOX', 'Gavrill', 'GG', 'Gumi',
            'Hundred', 'Jonas', 'KANKY', 'Karge', 'Li-Ning', 'Lycan', 'Mikasa', 'Mills',
            'Mizuno', 'MOLTEN', 'Nike', 'Nineten', 'Ortuseight', 'PGS', 'Piero', 'Pinto',
            'PS', 'PS Apparel', 'Puma', 'Recoir', 'Reush', 'SAIFEINU', 'Specs', 'Speed',
            'Tecra', 'TKB', 'Unerd', 'VEGETO', 'Volt Alva', 'Vpan', 'WHITAKER', 'Yonex',
        ];

        foreach ($masterBrands as $name) {
            // Match on slug first (the stable identity), then on name. This
            // keeps the seeder idempotent even if an admin renamed a brand
            // (the slug stays the same, so the row is kept instead of
            // re-inserted and colliding on the unique slug index).
            $existing = Brand::query()
                ->where('slug', Str::slug($name))
                ->orWhere('name', $name)
                ->first();

            if ($existing) {
                // Brand already exists: keep its data unchanged.
                // Do NOT overwrite slug/sort_order/is_active from master to preserve admin changes.
                $this->brandsKept++;

                continue;
            }

            // New brand: create with name, active, next sort_order.
            $slug = Str::slug($name);
            $slugCandidate = $slug;
            $counter = 1;
            while (Brand::query()->where('slug', $slugCandidate)->exists()) {
                $slugCandidate = "{$slug}-{$counter}";
                $counter++;
            }

            $brand = new Brand([
                'name' => $name,
                'slug' => $slugCandidate,
                'is_active' => true,
                'sort_order' => (int) Brand::max('sort_order') + 1,
            ]);
            $brand->save();
            $this->brandsAdded++;
        }

        // --- Categories from master list (23 categories from xlsx, excluding "BRAND" header) ---
        $masterCategories = [
            'T-SHIRT', 'TAS', 'SEPATU VOLY', 'SEPATU TRAIL RUN', 'SEPATU TENNIS',
            'SEPATU SPIKE', 'SEPATU RUNNING', 'SEPATU PADEL', 'SEPATU MINISOCCER',
            'SEPATU HYROX', 'SEPATU LIFESTYLE', 'SEPATU FUTSAL', 'SEPATU BOLA',
            'SEPATU BASKET', 'SEPATU BADMINTON', 'SARUNG TANGAN', 'SANDAL',
            'JERSEY', 'JAKET', 'CELANA', 'BOLA', 'KAOS KAKI', 'AKSESORIS',
        ];

        foreach ($masterCategories as $name) {
            // Match on slug first (the stable identity), then on name, so the
            // seeder stays idempotent after an admin rename.
            $existing = Category::query()
                ->where('slug', Str::slug($name))
                ->orWhere('name', $name)
                ->first();

            if ($existing) {
                // Category already exists: keep its data unchanged.
                // Do NOT overwrite slug/is_active/sort_order from master to preserve admin changes and existing relations.
                $this->categoriesKept++;

                continue;
            }

            // New category: create with name, active, next sort_order.
            // Derive slug from name; ensure uniqueness by appending -2 if needed.
            $slug = Str::slug($name);
            $slugCandidate = $slug;
            $counter = 1;
            while (Category::query()->where('slug', $slugCandidate)->exists()) {
                $slugCandidate = "{$slug}-{$counter}";
                $counter++;
            }

            $cat = new Category([
                'name' => $name,
                'slug' => $slugCandidate,
                'is_active' => true,
                'sort_order' => (int) Category::max('sort_order') + 1,
            ]);
            $cat->save();
            $this->categoriesAdded++;
        }

        // --- Report ---
        $this->command->info(sprintf(
            'MasterCatalogSeeder: Brands added=%s, kept=%s, skipped=%s | Categories added=%s, kept=%s, skipped=%s',
            $this->brandsAdded, $this->brandsKept, $this->brandsSkipped,
            $this->categoriesAdded, $this->categoriesKept, $this->categoriesSkipped
        ));
    }
}
