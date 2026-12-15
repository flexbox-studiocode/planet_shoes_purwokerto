<?php

namespace Database\Seeders;

use App\Enums\InventoryMovementType;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Promotion;
use App\Services\Inventory\InventoryService;
use Illuminate\Database\Seeder;

/**
 * Local/testing only. These rows exist so the storefront and checkout have
 * something to render while the client's real catalog, prices and stock are
 * pending. Every product name is prefixed "Contoh" so none is mistaken for real
 * merchandise. Never run this on production.
 */
class SampleDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('SampleDataSeeder dilewati di luar local/testing.');

            return;
        }

        $inventory = app(InventoryService::class);

        $samples = [
            ['Sepatu Voli', 'Contoh Sepatu Voli Pro', 'Adidas', 525000, 649000, true],
            ['Sepatu Running', 'Contoh Sepatu Running Lite', 'Nike', 780000, null, true],
            ['Sepatu Futsal', 'Contoh Sepatu Futsal Control', 'Specs', 349000, 399000, true],
            ['Sepatu Basket', 'Contoh Sepatu Basket Air', 'Puma', 899000, null, false],
            ['T-shirt', 'Contoh Kaos Olahraga', 'PS Apparel', 149000, null, false],
            ['Aksesoris', 'Contoh Kaos Kaki Sport', 'Mills', 39000, null, false],
        ];

        foreach ($samples as $index => [$categoryName, $name, $brandName, $price, $compareAt, $featured]) {
            $category = Category::query()->where('name', $categoryName)->first();

            if (! $category) {
                continue;
            }

            $product = Product::query()->updateOrCreate(
                ['slug' => str($name)->slug()->value()],
                [
                    'category_id' => $category->id,
                    'brand_id' => Brand::query()->where('name', $brandName)->value('id'),
                    'name' => $name,
                    'description' => 'Data contoh untuk pengembangan lokal. Bukan produk nyata.',
                    'status' => 'active',
                    'is_featured' => $featured,
                    'meta_title' => $name.' | Planet Shoes',
                    'meta_description' => 'Data contoh pengembangan lokal untuk '.$name.'.',
                ]
            );

            foreach ([39, 40, 41, 42, 43, 44] as $sort => $size) {
                $variant = $product->variants()->updateOrCreate(
                    ['sku' => 'CONTOH-'.str_pad((string) ($product->id), 3, '0', STR_PAD_LEFT).'-'.$size],
                    [
                        'size' => (string) $size,
                        'color' => 'Hitam',
                        'price' => $price,
                        'compare_at_price' => $compareAt,
                        'is_active' => true,
                        'sort_order' => $sort + 1,
                    ]
                );

                if (! $variant->inventory()->exists()) {
                    $inventory->adjust($variant, 12, InventoryMovementType::InitialStock, null, 'Penyiapan stok contoh lokal.');
                }
            }
        }

        Promotion::query()->updateOrCreate(
            ['code' => 'CONTOH10'],
            [
                'name' => 'Voucher contoh 10% (local)',
                'type' => 'percent',
                'value' => 10,
                'minimum_purchase' => 200000,
                'is_active' => true,
            ]
        );
    }
}
