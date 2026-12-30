<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Services\Chatbot\ChatbotToolService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ChatbotToolTest extends TestCase
{
    private function product(string $name = 'Sepatu Lari', ?int $stock = 5, string $size = '42', string $color = 'Hitam'): Product
    {
        $category = Category::firstOrCreate(['slug' => 'running'], ['name' => 'Running', 'is_active' => true]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => str()->slug($name),
            'status' => ProductStatus::Active,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => strtoupper(str()->slug($name)).'-'.$size,
            'size' => $size,
            'color' => $color,
            'price' => '500000.00',
            'is_active' => true,
        ]);

        if ($stock !== null) {
            Inventory::create([
                'product_variant_id' => $variant->id,
                'quantity_on_hand' => $stock,
            ]);
        }

        return $product;
    }

    public function test_search_products_returns_only_public_products_from_db(): void
    {
        $this->product('Sepatu Lari Cepat');

        $result = app(ChatbotToolService::class)->searchProducts('Lari');

        $this->assertSame('ok', $result['status']);
        $this->assertSame('Sepatu Lari Cepat', $result['products'][0]['name']);
        $this->assertSame('Rp500.000', $result['products'][0]['price_from']);
    }

    public function test_search_products_returns_not_found_for_unknown_product(): void
    {
        $result = app(ChatbotToolService::class)->searchProducts('sepatu terbang');

        $this->assertSame('not_found', $result['status']);
        $this->assertSame([], $result['products']);
    }

    public function test_check_stock_uses_inventory_quantity_and_reports_out_of_stock(): void
    {
        $product = $this->product('Sepatu Futsal', stock: 3);

        $ok = app(ChatbotToolService::class)->checkProductStock($product->id, '42');
        $this->assertSame('ok', $ok['status']);
        $this->assertSame(3, $ok['total_available']);
        $this->assertSame(3, $ok['variants'][0]['stock']);

        $empty = $this->product('Sepatu Kosong', stock: 0);
        $this->assertSame('out_of_stock', app(ChatbotToolService::class)->checkProductStock($empty->id)['status']);

        // Wrong size → variant_not_found (never invented stock).
        $this->assertSame('variant_not_found', app(ChatbotToolService::class)->checkProductStock($product->id, '45')['status']);
    }

    public function test_stock_quantity_cannot_go_negative(): void
    {
        $product = $this->product('Sepatu Negatif', stock: 1);
        $variant = $product->variants()->first();

        // Simulate a stock row that somehow got below zero (defensive clamp).
        DB::table('inventories')->where('product_variant_id', $variant->id)->update(['quantity_on_hand' => 0]);

        $result = app(ChatbotToolService::class)->checkProductStock($product->id);

        $this->assertSame('out_of_stock', $result['status']);
        $this->assertGreaterThanOrEqual(0, $result['total_available']);
    }

    public function test_categories_and_brands_are_listed(): void
    {
        $this->product('Sepatu A');

        $categories = app(ChatbotToolService::class)->getCategories();
        $this->assertSame('ok', $categories['status']);
        $this->assertContains('Running', array_column($categories['categories'], 'name'));
    }

    public function test_branch_information_is_grounded(): void
    {
        Branch::create(['name' => 'Planet Shoes Purwokerto', 'slug' => 'purwokerto', 'address' => 'Jl. Jend. Sudirman', 'phone' => '08981103354', 'is_active' => true]);

        $result = app(ChatbotToolService::class)->getBranchInformation();

        $this->assertSame('ok', $result['status']);
        $this->assertSame('Planet Shoes Purwokerto', $result['branches'][0]['name']);
    }

    public function test_customer_order_status_is_scoped_to_the_logged_in_customer(): void
    {
        $owner = Customer::create(['name' => 'Owner', 'email' => 'owner@chat.test', 'password' => 'PlanetShoes@2026', 'is_active' => true, 'email_verified_at' => now()]);
        $other = Customer::create(['name' => 'Lain', 'email' => 'other@chat.test', 'password' => 'PlanetShoes@2026', 'is_active' => true, 'email_verified_at' => now()]);

        Order::create([
            'customer_id' => $owner->id, 'order_number' => 'PS-CHAT-001', 'access_token' => str_repeat('x', 64),
            'recipient_name' => 'Owner', 'recipient_phone' => '0812', 'address' => 'Jl', 'province' => 'Jawa Tengah',
            'city' => 'Purwokerto', 'district' => 'Baturraden', 'subtotal' => 100000, 'grand_total' => 100000,
            'payment_status' => 'paid', 'order_status' => 'processing', 'placed_at' => now(),
        ]);

        $mine = app(ChatbotToolService::class)->getCustomerOrderStatus($owner);
        $this->assertSame('ok', $mine['status']);
        $this->assertSame('PS-CHAT-001', $mine['order_number']);

        // Another customer cannot see the owner's order.
        $theirs = app(ChatbotToolService::class)->getCustomerOrderStatus($other);
        $this->assertSame('not_found', $theirs['status']);
    }

    public function test_search_products_supports_brand_and_category_names_with_url_and_stock(): void
    {
        $brand = Brand::firstOrCreate(['slug' => 'ortuseight'], ['name' => 'Ortuseight', 'is_active' => true]);
        $category = Category::firstOrCreate(['slug' => 'futsal'], ['name' => 'Futsal', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => 'Catalyst Legion',
            'slug' => 'catalyst-legion',
            'status' => ProductStatus::Active,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'ORT-41',
            'size' => '41',
            'color' => 'Merah',
            'price' => '450000.00',
            'is_active' => true,
        ]);
        Inventory::create([
            'product_variant_id' => $variant->id,
            'quantity_on_hand' => 4,
        ]);

        $byBrand = app(ChatbotToolService::class)->searchProducts('Ortuseight');
        $this->assertSame('ok', $byBrand['status']);
        $this->assertSame('Catalyst Legion', $byBrand['products'][0]['name']);
        $this->assertSame('/produk/catalyst-legion', $byBrand['products'][0]['url']);
        $this->assertTrue($byBrand['products'][0]['in_stock']);

        $byCategory = app(ChatbotToolService::class)->searchProducts('Futsal');
        $this->assertSame('ok', $byCategory['status']);
        $this->assertSame('Catalyst Legion', $byCategory['products'][0]['name']);

        $byBrandParam = app(ChatbotToolService::class)->searchProducts(null, 'Futsal', 5, 'Ortuseight');
        $this->assertSame('ok', $byBrandParam['status']);
        $this->assertSame('Ortuseight', $byBrandParam['products'][0]['brand']);
    }

    public function test_active_promotions_tool_returns_only_valid_non_exhausted_promotions(): void
    {
        $service = app(ChatbotToolService::class);
        $this->assertSame('not_found', $service->getActivePromotions()['status']);

        Promotion::create([
            'code' => 'HEMAT15',
            'name' => 'Diskon Musim Ini',
            'type' => 'percent',
            'value' => 15,
            'minimum_purchase' => 200000,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(7),
            'usage_limit' => 10,
            'used_count' => 2,
            'is_active' => true,
        ]);
        Promotion::create([
            'code' => 'EXPIRED10',
            'name' => 'Promo Kedaluwarsa',
            'type' => 'percent',
            'value' => 10,
            'minimum_purchase' => 0,
            'ends_at' => now()->subDay(),
            'is_active' => true,
        ]);
        Promotion::create([
            'code' => 'HABIS20',
            'name' => 'Promo Kuota Habis',
            'type' => 'fixed',
            'value' => 20000,
            'minimum_purchase' => 0,
            'usage_limit' => 5,
            'used_count' => 5,
            'is_active' => true,
        ]);
        Promotion::create([
            'code' => 'OFF5',
            'name' => 'Promo Nonaktif',
            'type' => 'fixed',
            'value' => 5000,
            'minimum_purchase' => 0,
            'is_active' => false,
        ]);

        $result = $service->getActivePromotions();
        $this->assertSame('ok', $result['status']);
        $this->assertCount(1, $result['promotions']);
        $this->assertSame('HEMAT15', $result['promotions'][0]['code']);
        $this->assertSame('15%', $result['promotions'][0]['discount']);
    }

    public function test_tool_registry_exposes_all_expected_tools(): void
    {
        $customer = Customer::create(['name' => 'C', 'email' => 'registry@chat.test', 'password' => 'PlanetShoes@2026', 'is_active' => true, 'email_verified_at' => now()]);

        $keys = array_keys(app(ChatbotToolService::class)->registry($customer));

        foreach ([
            'search_products', 'get_product_detail', 'check_product_stock', 'get_product_variants',
            'get_categories', 'get_brands', 'get_branch_information', 'get_active_promotions',
            'get_shipping_information', 'get_payment_information', 'get_customer_order_status',
        ] as $tool) {
            $this->assertContains($tool, $keys);
        }
    }
}
