<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartVariantTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $variant;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $category = Category::create(['name' => 'Sepatu Running', 'slug' => 'sepatu-running', 'is_active' => true]);
        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Sepatu Varian Uji',
            'slug' => 'sepatu-varian-uji',
            'status' => 'active',
        ]);
        $this->variant = $this->product->variants()->create([
            'sku' => 'VAR-42',
            'size' => '42',
            'color' => 'Hitam',
            'price' => '500000.00',
            'is_active' => true,
        ]);
        app(InventoryService::class)->adjust($this->variant, 6, InventoryMovementType::InitialStock);
    }

    public function test_ajax_add_returns_json_with_quantity_and_line_details(): void
    {
        $response = $this->postJson(route('cart.items.store'), [
            'variant_id' => $this->variant->id,
            'quantity' => 2,
        ]);

        $response->assertOk()
            ->assertJsonPath('item.variant_id', $this->variant->id)
            ->assertJsonPath('item.quantity', 2)
            ->assertJsonPath('quantity', 2)
            ->assertJsonStructure(['message', 'item' => ['id', 'variant_id', 'quantity'], 'totals' => ['items', 'quantity', 'subtotal_cents']]);

        $this->assertSame($this->variant->id, $response->json('totals.items.0.variant_id'));
    }

    public function test_ajax_add_of_inactive_variant_is_rejected_with_json(): void
    {
        $this->variant->update(['is_active' => false]);

        $this->postJson(route('cart.items.store'), [
            'variant_id' => $this->variant->id,
            'quantity' => 1,
        ])->assertStatus(422)->assertJsonPath('message', 'Produk atau varian ini sedang tidak tersedia.');
    }

    public function test_ajax_add_of_out_of_stock_variant_is_rejected(): void
    {
        $this->variant->update(['is_active' => true]);
        app(InventoryService::class)->adjust($this->variant->fresh(), -6, InventoryMovementType::StockAdjustment);

        $this->postJson(route('cart.items.store'), [
            'variant_id' => $this->variant->id,
            'quantity' => 1,
        ])->assertStatus(422);
    }

    public function test_ajax_add_beyond_stock_is_rejected(): void
    {
        $this->postJson(route('cart.items.store'), [
            'variant_id' => $this->variant->id,
            'quantity' => 50,
        ])->assertStatus(422)->assertJsonPath('message', 'Stok tidak mencukupi untuk ukuran yang dipilih.');
    }

    public function test_ajax_cart_index_returns_json_snapshot(): void
    {
        $this->postJson(route('cart.items.store'), ['variant_id' => $this->variant->id, 'quantity' => 1]);

        $this->getJson(route('cart'))
            ->assertOk()
            ->assertJsonPath('quantity', 1)
            ->assertJsonPath('items.0.variant_id', $this->variant->id);
    }

    public function test_classic_form_post_still_redirects_with_flash_message(): void
    {
        $this->post(route('cart.items.store'), ['variant_id' => $this->variant->id, 'quantity' => 1])
            ->assertRedirect(route('cart'))
            ->assertSessionHas('success');
    }

    public function test_product_page_embeds_variant_ids_for_the_cart_script(): void
    {
        $this->get(route('product', $this->product->slug))
            ->assertOk()
            ->assertSee('"id":'.$this->variant->id, false)
            ->assertSee('VAR-42');
    }
}
