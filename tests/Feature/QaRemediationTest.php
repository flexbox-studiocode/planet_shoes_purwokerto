<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Customer;
use App\Models\MemberBenefitProgram;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QaRemediationTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_accessories_route_requires_auth_and_authorization(): void
    {
        $this->get(route('admin.members.accessories'))->assertRedirect(route('admin.login'));

        $productAdmin = $this->createUser(User::ROLE_PRODUCT, 'product-qa@uji.test');
        $this->actingAs($productAdmin)
            ->get(route('admin.members.accessories'))
            ->assertForbidden();

        $superAdmin = $this->createUser(User::ROLE_ADMIN, 'admin-qa@uji.test');
        $this->actingAs($superAdmin)
            ->get(route('admin.members.index'))
            ->assertOk()
            ->assertSee('href="'.route('admin.members.accessories').'"', false);

        $this->actingAs($superAdmin)
            ->get(route('admin.members.accessories'))
            ->assertOk()
            ->assertSee('Hadiah aksesoris member')
            ->assertSee('Program hadiah terdaftar');
    }

    public function test_complaints_page_links_to_reviews_for_authorized_roles_only(): void
    {
        $this->get(route('admin.reviews.index'))->assertRedirect(route('admin.login'));

        $productAdmin = $this->createUser(User::ROLE_PRODUCT, 'product-reviews-qa@uji.test');
        $this->actingAs($productAdmin)
            ->get(route('admin.complaints.index'))
            ->assertForbidden();
        $this->actingAs($productAdmin)
            ->get(route('admin.reviews.index'))
            ->assertForbidden();

        $serviceAdmin = $this->createUser(User::ROLE_SERVICE, 'service-reviews-qa@uji.test');
        $this->actingAs($serviceAdmin)
            ->get(route('admin.complaints.index'))
            ->assertOk()
            ->assertSee('href="'.route('admin.reviews.index').'"', false);
        $this->actingAs($serviceAdmin)
            ->get(route('admin.reviews.index'))
            ->assertOk();

        $superAdmin = $this->createUser(User::ROLE_ADMIN, 'admin-reviews-qa@uji.test');
        $this->actingAs($superAdmin)
            ->get(route('admin.complaints.index'))
            ->assertOk()
            ->assertSee('href="'.route('admin.reviews.index').'"', false);
        $this->actingAs($superAdmin)
            ->get(route('admin.reviews.index'))
            ->assertOk();
    }

    public function test_saving_gift_program_from_accessories_page_redirects_back_and_persists(): void
    {
        $variant = $this->createActiveVariant('Aksesoris Hadiah Uji', 'ACC-GIFT-01', 'One size');
        $superAdmin = $this->createUser(User::ROLE_ADMIN, 'admin-gift@uji.test');

        $this->actingAs($superAdmin)
            ->post(route('admin.members.discount.save'), [
                'type' => MemberBenefitProgram::TYPE_GIFT,
                'name' => 'Bonus Kaos Kaki QA',
                'value' => 0,
                'gift_product_variant_id' => $variant->id,
                'gift_quantity' => 1,
                'redirect_to' => 'accessories',
            ])
            ->assertRedirect(route('admin.members.accessories'));

        $this->assertDatabaseHas('member_benefit_programs', [
            'name' => 'Bonus Kaos Kaki QA',
            'type' => MemberBenefitProgram::TYPE_GIFT,
            'gift_product_variant_id' => $variant->id,
            'gift_quantity' => 1,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.members.accessories'))
            ->assertOk()
            ->assertSee('Bonus Kaos Kaki QA');
    }

    public function test_admin_dashboard_uses_localized_indonesian_date_pill(): void
    {
        $superAdmin = $this->createUser(User::ROLE_ADMIN, 'admin-date@uji.test');
        $expectedDate = now()->translatedFormat('d M Y');

        $this->actingAs($superAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee($expectedDate);
    }

    public function test_empty_cart_redirect_suppresses_duplicate_error_alert(): void
    {
        $customer = Customer::create([
            'name' => 'Customer Kosong',
            'email' => 'empty-cart-qa@uji.test',
            'password' => 'SecretPass123!',
        ]);
        $customer->forceFill(['email_verified_at' => now(), 'is_active' => true])->save();

        $response = $this->actingAs($customer, 'customer')
            ->followingRedirects()
            ->get(route('checkout.show'));

        $response->assertOk()
            ->assertSee('Keranjang masih kosong')
            ->assertDontSee('class="admin-errors"', false);
    }

    public function test_checkout_renders_product_placeholder_when_product_has_no_image(): void
    {
        $variant = $this->createActiveVariant('Sepatu Tanpa Foto QA', 'NO-IMG-42', '42');
        $customer = Customer::create([
            'name' => 'Customer Checkout',
            'email' => 'checkout-placeholder@uji.test',
            'password' => 'SecretPass123!',
        ]);
        $customer->forceFill(['email_verified_at' => now(), 'is_active' => true])->save();

        $cart = Cart::create([
            'token' => 'qa-placeholder-cart-token',
            'customer_id' => $customer->id,
            'expires_at' => now()->addDay(),
        ]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ]);

        $this->actingAs($customer, 'customer')
            ->withSession(['guest_cart_token' => $cart->token])
            ->get(route('checkout.show'))
            ->assertOk()
            ->assertSee('checkout-summary-thumb', false)
            ->assertSee('product-placeholder is-compact', false);
    }

    public function test_product_detail_ssr_includes_hydrated_layout_landmarks(): void
    {
        $variant = $this->createActiveVariant('Sepatu PDP SSR QA', 'PDP-SSR-41', '41');

        $this->get(route('product', $variant->product->slug))
            ->assertOk()
            ->assertSee('class="detail-buy"', false)
            ->assertSee('class="button detail-buy-now"', false)
            ->assertSee('class="detail-description"', false)
            ->assertSee('class="detail-tabs"', false);
    }

    private function createUser(string $role, string $email): User
    {
        return User::create([
            'name' => ucfirst($role).' QA',
            'email' => $email,
            'password' => 'password',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function createActiveVariant(string $productName, string $sku, string $size): ProductVariant
    {
        $category = Category::firstOrCreate(
            ['slug' => 'sepatu-qa-remediation'],
            ['name' => 'Sepatu QA', 'is_active' => true],
        );

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $productName,
            'slug' => str($productName)->slug()->append('-'.strtolower($sku))->toString(),
            'description' => 'Deskripsi produk uji QA.',
            'status' => 'active',
        ]);

        $variant = $product->variants()->create([
            'sku' => $sku,
            'size' => $size,
            'color' => 'Hitam',
            'price' => '450000.00',
            'compare_at_price' => '550000.00',
            'is_active' => true,
        ]);

        app(InventoryService::class)->adjust($variant, 5, InventoryMovementType::InitialStock);

        return $variant;
    }
}
