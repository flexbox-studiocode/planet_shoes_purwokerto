<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Customer;
use App\Models\District;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Province;
use App\Models\Regency;
use App\Models\User;
use App\Models\Village;
use App\Services\Inventory\InventoryService;
use App\Services\Payment\PaymentService;
use App\Services\Shipping\InstantDeliveryProvider;
use App\Services\Shipping\ShippingAddress;
use App\Services\Shipping\ShippingService;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MasterPromptHardeningTest extends TestCase
{
    use RefreshDatabase;

    private Branch $purwokerto;

    private Customer $customer;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PaymentMethodSeeder::class);

        $this->purwokerto = Branch::create([
            'code' => 'PUR',
            'slug' => 'purwokerto',
            'name' => 'Planet Shoes Purwokerto',
            'address' => 'Glempang, Purwokerto Lor, Kec. Purwokerto Timur, Kabupaten Banyumas, Jawa Tengah 53114',
            'latitude' => -7.416791134734331,
            'longitude' => 109.24327861071106,
            'is_active' => true,
            'instant_delivery_enabled' => true,
            'instant_delivery_radius_km' => 15,
            'instant_open_time' => '09:00',
            'instant_close_time' => '21:00',
            'instant_cutoff_time' => '20:00',
        ]);

        Branch::create([
            'code' => 'PBG',
            'slug' => 'purbalingga',
            'name' => 'Planet Shoes Purbalingga',
            'address' => 'Jl. Jend. Sudirman No.162, Purbalingga',
            'latitude' => -7.390294135230141,
            'longitude' => 109.36816395089798,
            'is_active' => true,
            'instant_delivery_enabled' => false,
            'instant_delivery_radius_km' => 15,
        ]);

        $this->customer = Customer::create([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.test',
            'password' => 'Secret12345!',
            'phone' => '081234567890',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->admin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@example.test',
            'password' => 'Secret12345!',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    public function test_address_notes_persist_and_return_to_checkout_shortcut_exists(): void
    {
        $province = Province::create(['code' => '33', 'name' => 'JAWA TENGAH']);
        $regency = Regency::create(['province_id' => $province->id, 'code' => '3302', 'name' => 'KABUPATEN BANYUMAS']);
        $district = District::create(['regency_id' => $regency->id, 'code' => '330224', 'name' => 'PURWOKERTO TIMUR']);
        $village = Village::create(['district_id' => $district->id, 'code' => '3302241001', 'name' => 'PURWOKERTO LOR', 'postal_code' => '53114']);

        $res = $this->actingAs($this->customer, 'customer')
            ->postJson(route('customer.addresses.store'), [
                'label' => 'Rumah',
                'recipient_name' => 'Budi Santoso',
                'recipient_phone' => '081234567890',
                'province_id' => $province->id,
                'regency_id' => $regency->id,
                'district_id' => $district->id,
                'village_id' => $village->id,
                'postal_code' => '53114',
                'address' => 'Jl. Merdeka No. 10',
                'notes' => 'Pagar hitam depan warung',
                'latitude' => -7.4168,
                'longitude' => 109.2433,
                'is_primary' => true,
            ]);

        $res->assertCreated()->assertJsonPath('address.notes', 'Pagar hitam depan warung');

        $this->actingAs($this->customer, 'customer')
            ->get(route('customer.profile', ['return' => 'checkout']))
            ->assertOk()
            ->assertSee('+ Tambah Alamat Baru')
            ->assertSee('data-checkout-return-banner', false);
    }

    public function test_instant_cms_validates_operational_hours_and_renders_real_kpis(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.instant.settings.update'), [
                'instant_delivery_enabled' => 1,
                'instant_delivery_radius_km' => 15,
                'instant_open_time' => '21:00',
                'instant_close_time' => '09:00',
            ])
            ->assertSessionHasErrors('instant_close_time');

        $this->actingAs($this->admin)
            ->post(route('admin.instant.settings.update'), [
                'instant_delivery_enabled' => 1,
                'instant_delivery_radius_km' => 15,
                'instant_open_time' => '09:00',
                'instant_close_time' => '21:00',
                'instant_cutoff_time' => '22:00',
            ])
            ->assertSessionHasErrors('instant_cutoff_time');

        $this->actingAs($this->admin)
            ->get(route('admin.instant.index'))
            ->assertOk()
            ->assertSee('Status Layanan')
            ->assertSee('Radius Pengantaran')
            ->assertSee('Jam Operasional (24 Jam WIB)')
            ->assertSee('Lokasi Asal (Origin Resmi)')
            ->assertSee('Pratinjau Tampilan Checkout');

        // Confirm unconfigured hours do not allow unlimited 24/7 orders
        $this->purwokerto->update(['instant_open_time' => null, 'instant_close_time' => null]);
        $eval = app(InstantDeliveryProvider::class)->evaluate(
            new ShippingAddress('Jawa Tengah', 'Banyumas', 'Purwokerto Timur', '53114', 'Jl. Uji', -7.4168, 109.2433),
            ['slug' => 'purwokerto', 'name' => $this->purwokerto->name],
        );
        $this->assertFalse($eval['available']);
        $this->assertSame('hours_unconfigured', $eval['reason_code']);
    }

    public function test_doit_is_blocked_for_new_orders_even_when_doit_enabled_env_is_true(): void
    {
        config([
            'payment.doit.enabled' => true,
            'payment.doit.allow_new_payments' => false,
            'payment.doit.api_key' => 'pb_test_stale_key',
        ]);

        $order = Order::create([
            'order_number' => 'PS-NO-DOIT-001',
            'access_token' => bin2hex(random_bytes(16)),
            'branch_id' => $this->purwokerto->id,
            'customer_id' => $this->customer->id,
            'recipient_name' => 'Budi',
            'recipient_phone' => '081234567890',
            'address' => 'Jl. Merdeka 1',
            'province' => 'JAWA TENGAH',
            'city' => 'KABUPATEN BANYUMAS',
            'district' => 'PURWOKERTO TIMUR',
            'postal_code' => '53114',
            'shipping_service' => 'instant-planet-shoes',
            'subtotal' => 250000,
            'discount_total' => 0,
            'shipping_cost' => 0,
            'grand_total' => 250000,
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
            'placed_at' => now(),
        ]);

        $methods = app(PaymentService::class)->availableMethods();
        $this->assertArrayNotHasKey('doit_qris', $methods);
        $this->assertArrayHasKey(PaymentMethod::CODE_QRIS, $methods);
        $this->assertArrayHasKey(PaymentMethod::CODE_BCA, $methods);
        $this->assertArrayHasKey(PaymentMethod::CODE_BNI, $methods);
        $this->assertArrayHasKey(PaymentMethod::CODE_BRI_1, $methods);

        $this->expectException(\DomainException::class);
        app(PaymentService::class)->start($order, 'doit_qris');
    }

    public function test_pdf_proof_is_rejected_and_bri_payment_page_shows_both_accounts(): void
    {
        Storage::fake('local');

        $order = Order::create([
            'order_number' => 'PS-BRI-001',
            'access_token' => bin2hex(random_bytes(16)),
            'branch_id' => $this->purwokerto->id,
            'customer_id' => $this->customer->id,
            'recipient_name' => 'Budi',
            'recipient_phone' => '081234567890',
            'address' => 'Jl. Merdeka 1',
            'province' => 'JAWA TENGAH',
            'city' => 'KABUPATEN BANYUMAS',
            'district' => 'PURWOKERTO TIMUR',
            'postal_code' => '53114',
            'shipping_service' => 'instant-planet-shoes',
            'subtotal' => 300000,
            'discount_total' => 0,
            'shipping_cost' => 0,
            'grand_total' => 300000,
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => PaymentStatus::Pending,
            'placed_at' => now(),
        ]);

        $payment = app(PaymentService::class)->start($order, PaymentMethod::CODE_BRI_1);

        $this->actingAs($this->customer, 'customer')
            ->get(route('order.status', $order))
            ->assertOk()
            ->assertSee('6830-0101-1743-537')
            ->assertSee('0077-0114-9746-500')
            ->assertSee('Reno Satriyo Pambudi');

        $this->actingAs($this->customer, 'customer')
            ->post(route('order.proof', $order), [
                'payment_id' => $payment->id,
                'proof' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'),
                'sender_name' => 'Budi Pengirim',
                'sender_provider' => 'BRI',
                'payer_whatsapp' => '6281234567890',
            ])
            ->assertSessionHasErrors('proof');
    }

    public function test_checkout_renders_four_manual_payment_cards(): void
    {
        $category = Category::create(['name' => 'Running', 'slug' => 'running', 'is_active' => true]);
        $product = Product::create(['branch_id' => $this->purwokerto->id, 'category_id' => $category->id, 'name' => 'Sepatu Uji', 'slug' => 'sepatu-uji', 'status' => 'active']);
        $variant = $product->variants()->create(['branch_id' => $this->purwokerto->id, 'sku' => 'UJI-40', 'size' => '40', 'price' => 300000, 'is_active' => true]);
        app(InventoryService::class)->adjust($variant, 5, InventoryMovementType::InitialStock);

        $cart = Cart::create(['customer_id' => $this->customer->id, 'branch_id' => $this->purwokerto->id, 'token' => 'tok-pay', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $variant->id, 'quantity' => 1]);

        $this->actingAs($this->customer, 'customer')
            ->withCookie('ps_cart', 'tok-pay')
            ->withCookie('ps_branch', 'purwokerto')
            ->get(route('checkout.show'))
            ->assertOk()
            ->assertSee('data-payment-card="qris"', false)
            ->assertSee('data-payment-card="bca"', false)
            ->assertSee('data-payment-card="bni"', false)
            ->assertSee('data-payment-card="bri"', false)
            ->assertSee('+ Tambah alamat baru');
    }

    public function test_shipping_cache_key_differentiates_distinct_addresses_even_without_coords(): void
    {
        $category = Category::create(['name' => 'Running', 'slug' => 'running-cache', 'is_active' => true]);
        $product = Product::create(['branch_id' => $this->purwokerto->id, 'category_id' => $category->id, 'name' => 'Sepatu Cache', 'slug' => 'sepatu-cache', 'status' => 'active']);
        $variant = $product->variants()->create(['branch_id' => $this->purwokerto->id, 'sku' => 'CACHE-40', 'size' => '40', 'price' => 300000, 'is_active' => true]);
        app(InventoryService::class)->adjust($variant, 5, InventoryMovementType::InitialStock);
        $cart = Cart::create(['branch_id' => $this->purwokerto->id, 'token' => 'tok-cache', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $variant->id, 'quantity' => 1]);

        $svc = app(ShippingService::class);
        $addrA = new ShippingAddress('Jawa Tengah', 'Banyumas', 'Purwokerto Timur', '53114', 'Jl. A No. 1', null, null);
        $addrB = new ShippingAddress('Jawa Tengah', 'Banyumas', 'Sokaraja', '53181', 'Jl. B No. 2', null, null);

        $this->assertNotSame($svc->addressFingerprint($addrA), $svc->addressFingerprint($addrB));
    }
}
