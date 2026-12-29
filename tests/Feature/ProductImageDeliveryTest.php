<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImageDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_product_images_are_resized_without_changing_the_original(): void
    {
        Storage::fake('public');
        $path = 'products/performance-fixture.png';
        Storage::disk('public')->put($path, file_get_contents(public_path('assets/14d14f2678ff9b79.png')));
        $original = Storage::disk('public')->path($path);
        $hash = hash_file('sha256', $original);
        $category = Category::create(['name' => 'Kategori QA', 'slug' => 'kategori-qa', 'is_active' => true]);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Produk QA Media', 'slug' => 'produk-qa-media', 'status' => 'active']);
        $image = $product->images()->create(['path' => $path, 'is_primary' => true, 'is_active' => true]);
        $photo = $product->fresh(['category'])->storefront_image;
        $this->assertSame('Produk QA Media — Kategori QA', $photo['alt']);
        $this->assertSame('/storage/'.$path, $photo['original']);
        $this->assertSame($path, $product->fresh()->primary_image);

        if (! function_exists('imagewebp')) {
            $this->assertSame($photo['original'], $photo['src']);
            $this->assertSame('', $photo['srcset']);

            return;
        }

        $this->assertStringContainsString('/media/product-images/'.$image->id.'/', $photo['src']);
        $this->assertStringContainsString('320w', $photo['srcset']);
        $response = $this->get($photo['src'])->assertOk()->assertHeader('Content-Type', 'image/webp');
        $file = $response->baseResponse->getFile()->getPathname();
        $info = getimagesize($file);
        $this->assertSame(640, $info[0]);
        $this->assertSame('image/webp', $info['mime']);
        $this->assertLessThan(filesize($original) / 4, filesize($file));
        $this->assertSame($hash, hash_file('sha256', $original));
        $thumb = $this->get($photo['thumbnail'])->assertOk()->baseResponse->getFile()->getPathname();
        $this->assertSame(160, getimagesize($thumb)[0]);
        $this->get($photo['src'], ['If-None-Match' => $response->headers->get('ETag')])->assertStatus(304);
        $this->get(preg_replace('~/640$~', '/999', $photo['src']))->assertNotFound();
        $this->get(preg_replace('~/[a-f0-9]{24}/640$~', '/000000000000000000000000/640', $photo['src']))->assertNotFound();
        $this->get('/produk/produk-qa-media')->assertOk()->assertSee('srcset=', false)->assertSee($photo['src']);
        $product->update(['status' => 'inactive']);
        $this->get($photo['src'])->assertNotFound();
        $product->update(['status' => 'active']);
        $image->update(['is_active' => false]);
        $this->get($photo['src'])->assertNotFound();
    }

    public function test_missing_legacy_image_uses_the_existing_storage_url(): void
    {
        Storage::fake('public');
        $category = Category::create(['name' => 'Kategori Lama', 'slug' => 'kategori-lama', 'is_active' => true]);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Produk Lama', 'slug' => 'produk-lama', 'status' => 'active']);
        $product->images()->create(['path' => 'products/missing-old.png', 'is_primary' => true, 'is_active' => true]);
        $photo = $product->fresh(['category'])->storefront_image;
        $this->assertSame('Produk Lama — Kategori Lama', $photo['alt']);
        $this->assertSame('/storage/products/missing-old.png', $photo['src']);
        $this->assertSame('', $photo['srcset']);
    }
}
