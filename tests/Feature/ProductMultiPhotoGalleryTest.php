<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductMultiPhotoGalleryTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_images_orders_primary_first_then_sort_order_and_excludes_inactive(): void
    {
        $product = $this->createPublicProduct('Sepatu Multi Foto', 'sepatu-multi-foto');

        ProductImage::create([
            'product_id' => $product->id,
            'path' => '/assets/angle-3.png',
            'alt' => 'Sudut Belakang',
            'is_primary' => false,
            'is_active' => true,
            'sort_order' => 2,
        ]);
        ProductImage::create([
            'product_id' => $product->id,
            'path' => '/assets/archived.png',
            'alt' => 'Arsip',
            'is_primary' => true,
            'is_active' => false,
            'sort_order' => 0,
        ]);
        ProductImage::create([
            'product_id' => $product->id,
            'path' => '/assets/angle-2.png',
            'alt' => 'Sudut Depan',
            'is_primary' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        ProductImage::create([
            'product_id' => $product->id,
            'path' => '/assets/primary.png',
            'alt' => 'Foto Utama',
            'is_primary' => true,
            'is_active' => true,
            'sort_order' => 5,
        ]);

        $loaded = $product->fresh(['images']);
        $this->assertSame('Foto Utama', $loaded->storefront_image['alt']);
        $images = $loaded->storefront_images;

        $this->assertCount(3, $images);
        $this->assertSame(['Foto Utama', 'Sudut Depan', 'Sudut Belakang'], array_column($images, 'alt'));
        $this->assertSame(['/assets/primary.png', '/assets/angle-2.png', '/assets/angle-3.png'], array_column($images, 'src'));
        $this->assertTrue($images[0]['is_primary']);
        $this->assertFalse($images[1]['is_primary']);
    }

    public function test_product_page_payload_and_ssr_thumbnails_reflect_multiple_active_images(): void
    {
        $product = $this->createPublicProduct('Sepatu Galeri SSR', 'sepatu-galeri-ssr');
        ProductImage::create([
            'product_id' => $product->id,
            'path' => '/assets/main.png',
            'alt' => 'Tampak Samping',
            'is_primary' => true,
            'is_active' => true,
            'sort_order' => 0,
        ]);
        ProductImage::create([
            'product_id' => $product->id,
            'path' => '/assets/front.png',
            'color' => 'Hitam',
            'alt' => 'Tampak Depan',
            'is_primary' => false,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        ProductImage::create([
            'product_id' => $product->id,
            'path' => '/assets/heel.png',
            'alt' => 'Tampak Tumit',
            'is_primary' => false,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $response = $this->get(route('product', $product->slug));

        $this->assertSame('/assets/front.png', $product->thumbnailForColor('hitam'));
        $this->assertSame('/assets/main.png', $product->thumbnailForColor('Biru'));
        $response->assertOk()
            ->assertSee('class="detail-main-image is-loaded" src="/assets/front.png"', false)
            ->assertSee('storefront_images', false)
            ->assertSee('/assets/main.png', false)
            ->assertSee('/assets/front.png', false)
            ->assertSee('/assets/heel.png', false)
            ->assertSee('Lihat foto 1 Sepatu Galeri SSR', false)
            ->assertSee('Lihat foto 2 Sepatu Galeri SSR', false)
            ->assertSee('Lihat foto 3 Sepatu Galeri SSR', false);
    }

    public function test_single_photo_product_does_not_repeat_the_main_image_in_thumbnails(): void
    {
        $product = $this->createPublicProduct('Sepatu Satu Foto', 'sepatu-satu-foto');
        ProductImage::create([
            'product_id' => $product->id,
            'path' => '/assets/only-one.png',
            'alt' => 'Foto Tunggal',
            'is_primary' => true,
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $this->get(route('product', $product->slug))
            ->assertOk()
            ->assertSee('class="detail-main-image is-loaded"', false)
            ->assertDontSee('class="initial-thumbnail"', false);
    }

    private function createPublicProduct(string $name, string $slug): Product
    {
        $category = Category::firstOrCreate(
            ['slug' => 'sepatu-galeri-test'],
            ['name' => 'Sepatu Galeri', 'is_active' => true],
        );

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'description' => 'Produk uji galeri multi-foto.',
            'status' => 'active',
        ]);

        $variant = $product->variants()->create([
            'sku' => strtoupper($slug).'-40',
            'size' => '40',
            'color' => 'Hitam',
            'price' => '550000.00',
            'is_active' => true,
        ]);

        app(InventoryService::class)->adjust($variant, 5, InventoryMovementType::InitialStock);

        return $product;
    }
}
