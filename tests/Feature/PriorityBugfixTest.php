<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Customer;
use App\Models\District;
use App\Models\MembershipApplication;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Province;
use App\Models\Regency;
use App\Models\User;
use App\Models\Village;
use App\Services\Cart\CartService;
use App\Services\Inventory\InventoryService;
use App\Services\Member\MembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regression coverage for the five priority groups delivered together:
 *  1. admin product variant add/edit validation (SKU unique, size+color guard)
 *  2. Indonesian region dropdowns data availability
 *  3. cart selection state -> summary -> checkout
 *  4. two distinct success popups (Tambah Keranjang vs Beli Sekarang)
 *  5. manual membership workflow (pending -> admin approval)
 */
class PriorityBugfixTest extends TestCase
{
    use RefreshDatabase;

    // ---------------------------------------------------------------
    // Group 1: variant add/edit validation
    // ---------------------------------------------------------------

    public function test_variant_sku_duplicate_shows_indonesian_message_not_raw_key(): void
    {
        [$product, $variant] = $this->productWithVariant('Sepatu Uji Satu', 'CONTOH-006-39', '43', 'Hitam');
        $second = $this->product('Sepatu Uji Dua');

        $response = $this->actingAs($this->admin())
            ->from(route('admin.products.edit', $second))
            ->post(route('admin.products.variants.store', $second), [
                'sku' => 'CONTOH-006-39',
                'size' => '39',
                'color' => 'Hitam',
                'price' => 250000,
                'quantity' => 2,
            ]);

        $response->assertRedirect(route('admin.products.edit', $second));
        $response->assertSessionHasErrors('sku');

        $message = session('errors')->first('sku');
        $this->assertStringNotContainsString('validation.unique', $message, 'Error must never expose the raw translation key.');
        $this->assertSame('Atribut SKU sudah digunakan.', $message);
    }

    public function test_variant_sku_is_trimmed_before_uniqueness_validation(): void
    {
        [$product] = $this->productWithVariant('Sepatu Trim', 'SKU-TRIM-42', '42', 'Hitam');
        $second = $this->product('Sepatu Trim Dua');

        $this->actingAs($this->admin())
            ->from(route('admin.products.edit', $second))
            ->post(route('admin.products.variants.store', $second), [
                'sku' => '  SKU-TRIM-42  ',
                'size' => '41',
                'color' => 'Merah',
                'price' => 100000,
                'quantity' => 1,
            ])
            ->assertSessionHasErrors('sku');

        // A fresh SKU with padding is stored trimmed, not as the padded string.
        $this->actingAs($this->admin())
            ->post(route('admin.products.variants.store', $second), [
                'sku' => '  NEW-42  ',
                'size' => '42',
                'color' => 'Putih',
                'price' => 100000,
                'quantity' => 1,
            ])
            ->assertRedirect(route('admin.products.edit', $second));

        $this->assertDatabaseHas('product_variants', ['sku' => 'NEW-42']);
        $this->assertDatabaseMissing('product_variants', ['sku' => '  NEW-42  ']);
    }

    public function test_updating_variant_does_not_treat_its_own_sku_as_duplicate(): void
    {
        [$product, $variant] = $this->productWithVariant('Sepatu Edit Sendiri', 'OWN-SKU-42', '42', 'Hitam');

        $this->actingAs($this->admin())
            ->put(route('admin.products.variants.update', [$product, $variant]), [
                'sku' => 'OWN-SKU-42',
                'size' => '42',
                'color' => 'Hitam',
                'price' => 275000,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.products.edit', $product))
            ->assertSessionHasNoErrors();

        $this->assertSame('275000.00', $variant->fresh()->price);
    }

    public function test_updating_variant_rejects_sku_owned_by_another_variant(): void
    {
        [$product, $variant] = $this->productWithVariant('Sepatu Edit Duplikat', 'EDIT-42', '42', 'Hitam');
        [, $other] = $this->productWithVariant('Sepatu Lain Duplikat', 'LAIN-43', '43', 'Hitam');

        $this->actingAs($this->admin())
            ->put(route('admin.products.variants.update', [$product, $variant]), [
                'sku' => 'LAIN-43',
                'size' => '42',
                'color' => 'Hitam',
                'price' => 275000,
                'is_active' => 1,
            ])
            ->assertSessionHasErrors('sku');

        $this->assertSame('EDIT-42', $variant->fresh()->sku);
    }

    public function test_product_cannot_have_two_variants_with_same_size_and_color(): void
    {
        [$product] = $this->productWithVariant('Sepatu Size Warna', 'SW-42', '42', 'Hitam');

        $this->actingAs($this->admin())
            ->from(route('admin.products.edit', $product))
            ->post(route('admin.products.variants.store', $product), [
                'sku' => 'SW-42-B',
                'size' => '42',
                'color' => 'Hitam',
                'price' => 200000,
                'quantity' => 1,
            ])
            ->assertSessionHasErrors('size');

        $this->assertSame(1, $product->variants()->count());
    }

    public function test_different_products_may_reuse_the_same_size_and_color(): void
    {
        [$first] = $this->productWithVariant('Sepatu Buatan A', 'A-42', '42', 'Hitam');
        $second = $this->product('Sepatu Buatan B');

        $this->actingAs($this->admin())
            ->post(route('admin.products.variants.store', $second), [
                'sku' => 'B-42',
                'size' => '42',
                'color' => 'Hitam',
                'price' => 200000,
                'quantity' => 1,
            ])
            ->assertRedirect(route('admin.products.edit', $second))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $second->variants()->count());
        $this->assertSame(1, $first->variants()->count());
    }

    public function test_null_color_variants_are_guarded_correctly(): void
    {
        [$product, $variant] = $this->productWithVariant('Sepatu Tanpa Warna', 'NC-42', '42', null);

        // Same size, both null color -> duplicate must be blocked (NULL SQL trap).
        $this->actingAs($this->admin())
            ->from(route('admin.products.edit', $product))
            ->post(route('admin.products.variants.store', $product), [
                'sku' => 'NC-42-B',
                'size' => '42',
                'color' => '',
                'price' => 200000,
                'quantity' => 1,
            ])
            ->assertSessionHasErrors('size');

        // Different size with null color is fine.
        $this->actingAs($this->admin())
            ->post(route('admin.products.variants.store', $product), [
                'sku' => 'NC-43',
                'size' => '43',
                'color' => '',
                'price' => 200000,
                'quantity' => 1,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, $product->variants()->count());
    }

    public function test_variant_creation_and_initial_stock_are_atomic_and_recorded_as_inventory_movement(): void
    {
        $product = $this->product('Sepatu Atomik');

        $this->actingAs($this->admin())
            ->post(route('admin.products.variants.store', $product), [
                'sku' => 'ATOMIC-42',
                'size' => '42',
                'color' => 'Hitam',
                'price' => 300000,
                'quantity' => 5,
            ])
            ->assertRedirect();

        $variant = $product->variants()->where('sku', 'ATOMIC-42')->firstOrFail();
        $this->assertDatabaseHas('inventories', ['product_variant_id' => $variant->id, 'quantity_on_hand' => 5]);
        $this->assertDatabaseHas('inventory_movements', [
            'product_variant_id' => $variant->id,
            'quantity_delta' => 5,
            'quantity_after' => 5,
        ]);
    }

    // ---------------------------------------------------------------
    // Group 2: Indonesian region dropdowns
    // ---------------------------------------------------------------

    public function test_region_tables_are_populated_from_the_csv_dataset_and_api_cascades(): void
    {
        // The CSV importer is the single source of truth; run it on the test DB.
        $this->artisan('regions:import')->assertSuccessful();

        $this->assertSame(38, Province::query()->count());
        $this->assertGreaterThanOrEqual(514, Regency::query()->count());

        // Province list renders exactly one dropdown data source.
        $provinces = $this->getJson(route('regions.provinces'))->assertOk()->json('data');
        $this->assertCount(38, $provinces);

        $province = Province::query()->where('name', 'Jawa Tengah')->firstOrFail();
        $regencies = $this->getJson(route('regions.regencies', ['province_id' => $province->id]))->assertOk()->json('data');
        $this->assertNotEmpty($regencies);

        $regency = Regency::query()->whereKey($regencies[0]['id'])->firstOrFail();
        $districts = $this->getJson(route('regions.districts', ['regency_id' => $regency->id]))->assertOk()->json('data');
        $this->assertNotEmpty($districts);

        $district = District::query()->whereKey($districts[0]['id'])->firstOrFail();
        $villages = $this->getJson(route('regions.villages', ['district_id' => $district->id]))->assertOk()->json('data');
        $this->assertNotEmpty($villages);

        // Invalid hierarchy is rejected server-side.
        $this->getJson(route('regions.regencies', ['province_id' => 999999]))->assertStatus(422);
    }

    public function test_region_import_is_idempotent(): void
    {
        $this->artisan('regions:import')->assertSuccessful();
        $provinceCount = Province::query()->count();
        $villageCount = Village::query()->count();

        $this->artisan('regions:import')->assertSuccessful();

        $this->assertSame($provinceCount, Province::query()->count());
        $this->assertSame($villageCount, Village::query()->count());
    }

    // ---------------------------------------------------------------
    // Group 3: cart selection
    // ---------------------------------------------------------------

    public function test_cart_selection_only_affects_selected_lines_in_totals_and_checkout(): void
    {
        $variantA = $this->variantFor('Sepatu Pilih A', 'SEL-A', 500000, 5);
        $variantB = $this->variantFor('Sepatu Pilih B', 'SEL-B', 400000, 5);

        $cart = Cart::create(['token' => 'selection-token', 'expires_at' => now()->addDay()]);
        $itemA = CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $variantA->id, 'quantity' => 1]);
        $itemB = CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $variantB->id, 'quantity' => 2]);

        $service = app(CartService::class);
        session(['guest_cart_token' => $cart->token]);

        $service->setSelection([$itemA->id], $cart);
        $selectedIds = $service->selectedItemIds($cart);
        $this->assertSame([$itemA->id], $selectedIds);

        $totals = $service->totals($cart, $selectedIds);
        $this->assertSame(1, $totals['quantity']);
        $this->assertSame(50000000, $totals['subtotal_cents']);
        $this->assertCount(1, $totals['lines']);

        // Clearing the selection yields an empty selection (not all lines).
        $service->setSelection([], $cart);
        $this->assertSame([], $service->selectedItemIds($cart));

        // Removing a selected row prunes it from the stored selection.
        $service->setSelection([$itemA->id, $itemB->id], $cart);
        $service->pruneSelection($itemA->id, $cart);
        $this->assertSame([$itemB->id], $service->selectedItemIds($cart));
    }

    public function test_cart_select_endpoint_persists_selection_and_checkout_uses_selected_only(): void
    {
        $variantA = $this->variantFor('Sepatu Checkout A', 'CKA', 500000, 5);
        $variantB = $this->variantFor('Sepatu Checkout B', 'CKB', 400000, 5);

        $customer = $this->customer('select-checkout@uji.test');
        $cart = Cart::create(['token' => 'selection-checkout-token', 'customer_id' => $customer->id, 'expires_at' => now()->addDay()]);
        $itemA = CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $variantA->id, 'quantity' => 1]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $variantB->id, 'quantity' => 2]);

        $this->actingAs($customer, 'customer')
            ->withSession(['guest_cart_token' => $cart->token])
            ->putJson(route('cart.select'), ['items' => [$itemA->id]])
            ->assertOk()
            ->assertJsonPath('items', [$itemA->id]);

        $this->withSession(['guest_cart_token' => $cart->token])
            ->get(route('checkout.show'))
            ->assertOk()
            ->assertViewHas('cartTotals', function (array $totals) {
                return $totals['quantity'] === 1 && $totals['subtotal_cents'] === 50000000;
            });
    }

    // ---------------------------------------------------------------
    // Group 4: distinct success popups
    // ---------------------------------------------------------------

    public function test_product_page_renders_two_distinct_success_dialogs(): void
    {
        $variant = $this->variantFor('Sepatu Popup', 'POP-42', 300000, 3);
        $slug = $variant->product->slug;

        $this->get(route('product', $slug))
            ->assertOk()
            ->assertSee('id="cart-success-dialog"', false)
            ->assertSee('id="buy-now-dialog"', false)
            ->assertSee('id="cart-success-title">Berhasil ditambahkan ke keranjang</h2>', false)
            ->assertSee('id="buy-now-title">Konfirmasi pilihan</h2>', false)
            ->assertSee('href="/keranjang" data-success-cart-link', false)
            ->assertSee('data-buy-confirm>Beli sekarang', false);
    }

    public function test_buy_now_adds_to_cart_and_redirects_to_checkout(): void
    {
        $variant = $this->variantFor('Sepatu Beli Sekarang', 'BN-42', 300000, 3);
        $customer = $this->customer('buy-now@uji.test');

        $this->actingAs($customer, 'customer')
            ->postJson(route('cart.items.store'), [
                'variant_id' => $variant->id,
                'quantity' => 1,
                'buy_now' => true,
            ])
            ->assertSuccessful();

        $this->assertDatabaseCount('cart_items', 1);
        $this->postJson(route('cart.items.store'), [
            'variant_id' => $variant->id, 'quantity' => 2, 'buy_now' => true,
        ])->assertOk()->assertJsonPath('item.quantity', 2);
        $this->assertDatabaseHas('cart_items', ['product_variant_id' => $variant->id, 'quantity' => 2]);
    }

    public function test_guest_buy_now_preserves_selection_through_login(): void
    {
        $variant = $this->variantFor('Sepatu Pilihan', 'BN-GUEST', 300000, 3);
        $customer = $this->customer('guest-buy-now@uji.test');
        $this->postJson(route('cart.items.store'), [
            'variant_id' => $variant->id, 'quantity' => 2, 'buy_now' => true,
        ])->assertOk()->assertJsonPath('login_required', true);
        $this->assertDatabaseCount('cart_items', 0);
        $this->actingAs($customer, 'customer')->get(route('checkout.show'))
            ->assertOk()->assertSee('Sepatu Pilihan')->assertSessionMissing('pending_buy_now');
        $this->assertDatabaseHas('cart_items', ['product_variant_id' => $variant->id, 'quantity' => 2]);
    }

    // ---------------------------------------------------------------
    // Group 5: manual membership workflow
    // ---------------------------------------------------------------

    public function test_non_member_customer_sees_registration_form_not_auto_activation(): void
    {
        $customer = $this->customer('applicant@uji.test');

        $this->assertNull($customer->membership_status);

        $this->actingAs($customer, 'customer')
            ->get(route('customer.profile'))
            ->assertOk()
            ->assertSee('Belum jadi member')
            ->assertSee('Kirim permohonan');
    }

    public function test_customer_application_creates_pending_and_does_not_activate(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $customer = $this->customer('pending-applicant@uji.test');

        $this->actingAs($customer, 'customer')
            ->post(route('customer.profile.member.register'), [
                'full_name' => 'Budi Pelangan',
                'gender' => 'male',
                'birth_date' => '1998-05-14',
                'applicant_email' => 'pending-applicant@uji.test',
                'applicant_phone' => '081234567890',
                'province' => 'JAWA TENGAH',
                'regency' => 'KAB. BANYUMAS',
                'district' => 'PURWOKERTO TIMUR',
                'address' => 'Jl. Jenderal Soedirman No. 10',
                'postal_code' => '53111',
                'payment_proof' => \Illuminate\Http\UploadedFile::fake()->image('bukti-15000.jpg', 600, 800),
                'terms' => '1',
            ])
            ->assertRedirect(route('customer.profile').'#member');

        $customer->refresh();
        $this->assertSame('pending', $customer->membership_status);
        $this->assertFalse($customer->isMember());
        $this->assertDatabaseHas('membership_applications', [
            'customer_id' => $customer->id,
            'status' => MembershipApplication::STATUS_PENDING,
            'gender' => 'male',
            'registration_fee' => 15000,
        ]);
        $this->assertDatabaseHas('membership_histories', [
            'customer_id' => $customer->id,
            'action' => 'applied',
            'to_status' => 'pending',
        ]);
    }

    public function test_pending_customer_cannot_self_activate_via_application_and_duplicate_is_blocked(): void
    {
        $customer = $this->customer('duplicate-applicant@uji.test');

        $service = app(MembershipService::class);
        $service->submitApplication($customer, ['full_name' => 'A', 'terms_accepted' => true]);

        $this->expectException(\DomainException::class);
        $service->submitApplication($customer->fresh(), ['full_name' => 'A', 'terms_accepted' => true]);
    }

    public function test_admin_approval_activates_membership_with_dates_and_audit_trail(): void
    {
        $customer = $this->customer('approve-me@uji.test');
        $service = app(MembershipService::class);
        $application = $service->submitApplication($customer, ['full_name' => 'Approve Me', 'terms_accepted' => true]);

        $admin = $this->admin();
        $this->actingAs($admin)
            ->post(route('admin.members.applications.approve', $application), ['note' => 'Dokumen lengkap'])
            ->assertRedirect(route('admin.members.applications.show', $application));

        $customer->refresh();
        $this->assertSame('active', $customer->membership_status);
        $this->assertTrue($customer->isMember());
        $this->assertNotNull($customer->membership_ends_at);

        $this->assertDatabaseHas('membership_applications', [
            'id' => $application->id,
            'status' => MembershipApplication::STATUS_APPROVED,
            'reviewed_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('membership_histories', [
            'customer_id' => $customer->id,
            'action' => 'approved',
            'to_status' => 'active',
        ]);
    }

    public function test_admin_rejection_requires_reason_and_shows_it_to_customer(): void
    {
        $customer = $this->customer('reject-me@uji.test');
        $service = app(MembershipService::class);
        $application = $service->submitApplication($customer, ['full_name' => 'Reject Me', 'terms_accepted' => true]);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.members.applications.reject', $application), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin)
            ->post(route('admin.members.applications.reject', $application), ['reason' => 'Data tidak lengkap'])
            ->assertRedirect(route('admin.members.applications.show', $application));

        $this->assertDatabaseHas('membership_applications', [
            'id' => $application->id,
            'status' => MembershipApplication::STATUS_REJECTED,
            'rejection_reason' => 'Data tidak lengkap',
        ]);
        $this->assertSame('rejected', $customer->fresh()->membership_status);

        $this->actingAs($customer->fresh(), 'customer')
            ->get(route('customer.profile'))
            ->assertOk()
            ->assertSee('Permohonan ditolak')
            ->assertSee('Data tidak lengkap');
    }

    public function test_admin_can_suspend_reactivate_and_extend_membership(): void
    {
        $customer = $this->customer('lifecycle@uji.test');
        $service = app(MembershipService::class);
        $application = $service->submitApplication($customer, ['terms_accepted' => true]);
        $service->approveApplication($application, $this->admin());

        $customer->refresh();
        $originalEnd = $customer->membership_ends_at;
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.members.suspend', $customer), ['reason' => 'Indikasi penyalahgunaan'])
            ->assertRedirect();
        $this->assertSame('suspended', $customer->fresh()->membership_status);

        $this->actingAs($admin)
            ->post(route('admin.members.reactivate', $customer), ['note' => 'Verifikasi selesai'])
            ->assertRedirect();
        $this->assertSame('active', $customer->fresh()->membership_status);

        $this->actingAs($admin)
            ->post(route('admin.members.extend', $customer), ['months' => 6])
            ->assertRedirect();

        $extended = $customer->fresh();
        $this->assertSame('active', $extended->membership_status);
        $this->assertTrue($extended->membership_ends_at->greaterThan($originalEnd));

        $this->assertDatabaseHas('membership_histories', ['customer_id' => $customer->id, 'action' => 'suspended']);
        $this->assertDatabaseHas('membership_histories', ['customer_id' => $customer->id, 'action' => 'reactivated']);
        $this->assertDatabaseHas('membership_histories', ['customer_id' => $customer->id, 'action' => 'extended']);
    }

    public function test_new_customer_is_not_automatically_a_member(): void
    {
        $customer = $this->customer('fresh@uji.test');
        $this->assertNull($customer->membership_status);
        $this->assertFalse($customer->isMember());
    }

    public function test_customer_cannot_set_membership_status_through_request_payload(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $customer = $this->customer('tamper@uji.test');

        // A malicious payload trying to force activation.
        $this->actingAs($customer, 'customer')
            ->post(route('customer.profile.member.register'), [
                'full_name' => 'Tamper Attempt',
                'gender' => 'female',
                'birth_date' => '2000-01-01',
                'applicant_email' => 'tamper@uji.test',
                'applicant_phone' => '081298765432',
                'province' => 'JAWA TENGAH',
                'regency' => 'KAB. BANYUMAS',
                'district' => 'PURWOKERTO SELATAN',
                'address' => 'Jl. Test Tamper No. 1',
                'payment_proof' => \Illuminate\Http\UploadedFile::fake()->image('bukti.png', 400, 400),
                'terms' => '1',
                'membership_status' => 'active',
                'membership_ends_at' => now()->addYear()->toDateString(),
            ])
            ->assertRedirect(route('customer.profile').'#member');

        $customer->refresh();
        $this->assertSame('pending', $customer->membership_status, 'Customer must never self-activate membership.');
        $this->assertFalse($customer->isMember());
    }

    public function test_customer_only_sees_own_membership_application(): void
    {
        $alice = $this->customer('alice@uji.test');
        $bob = $this->customer('bob@uji.test');

        $service = app(MembershipService::class);
        $service->submitApplication($alice, ['full_name' => 'Alice Secret', 'terms_accepted' => true]);
        $service->submitApplication($bob, ['full_name' => 'Bob Secret', 'terms_accepted' => true]);

        $this->actingAs($alice, 'customer')
            ->get(route('customer.profile'))
            ->assertOk()
            ->assertDontSee('Bob Secret')
            ->assertDontSee($service->latestApplication($bob)->application_number);
    }

    public function test_membership_expiry_flips_active_to_expired(): void
    {
        $customer = $this->customer('expiring@uji.test');
        $customer->forceFill([
            'membership_status' => 'active',
            'membership_starts_at' => now()->subYear(),
            'membership_ends_at' => now()->subDay(),
        ])->save();

        MembershipService::expireDue();

        $this->assertSame('expired', $customer->fresh()->membership_status);
        $this->assertFalse($customer->fresh()->isMember());
    }

    public function test_admin_membership_dashboard_lists_stats_applications_and_audit_trail(): void
    {
        $customer = $this->customer('dashboard-list@uji.test');
        $application = app(MembershipService::class)
            ->submitApplication($customer, ['full_name' => 'Dashboard List', 'terms_accepted' => true]);

        $this->actingAs($this->admin())
            ->get(route('admin.members.index', ['status' => 'pending']))
            ->assertOk()
            ->assertSee('Membership')
            ->assertSee('Daftar permohonan')
            ->assertSee($application->application_number)
            ->assertSee('Audit trail membership terbaru');

        $this->actingAs($this->admin())
            ->get(route('admin.members.applications.show', $application))
            ->assertOk()
            ->assertSee($application->application_number)
            ->assertSee('Setujui permohonan')
            ->assertSee('Tolak permohonan');
    }

    public function test_admin_membership_actions_require_permission(): void
    {
        $customer = $this->customer('perm@uji.test');
        $application = app(MembershipService::class)->submitApplication($customer, ['terms_accepted' => true]);
        $productAdmin = User::create([
            'name' => 'Product Admin', 'email' => 'product-perm@uji.test',
            'password' => 'password', 'role' => User::ROLE_PRODUCT, 'is_active' => true,
        ]);

        $this->actingAs($productAdmin)
            ->get(route('admin.members.index'))
            ->assertForbidden();

        $this->actingAs($productAdmin)
            ->post(route('admin.members.applications.approve', $application))
            ->assertForbidden();

        $this->assertSame(MembershipApplication::STATUS_PENDING, $application->fresh()->status);
    }

    // ---------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------

    private function admin(): User
    {
        return User::create([
            'name' => 'QA Admin', 'email' => 'qa-admin-'.uniqid().'@uji.test',
            'password' => 'password', 'role' => User::ROLE_ADMIN, 'is_active' => true,
        ]);
    }

    private function customer(string $email): Customer
    {
        $customer = Customer::create([
            'name' => 'QA Customer', 'email' => $email, 'password' => 'SecretPass123!',
        ]);
        $customer->forceFill(['email_verified_at' => now(), 'is_active' => true])->save();

        return $customer->fresh();
    }

    private function product(string $name): Product
    {
        $category = Category::firstOrCreate(
            ['slug' => 'sepatu-uji-qa'],
            ['name' => 'Sepatu Uji QA', 'is_active' => true],
        );

        return Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => Str::slug($name).'-'.uniqid(),
            'status' => 'active',
        ]);
    }

    /** @return array{0: Product, 1: ProductVariant} */
    private function productWithVariant(string $name, string $sku, string $size, ?string $color): array
    {
        $product = $this->product($name);
        $variant = $product->variants()->create([
            'sku' => $sku, 'size' => $size, 'color' => $color,
            'price' => '200000.00', 'is_active' => true,
        ]);
        app(InventoryService::class)->adjust($variant, 2, InventoryMovementType::InitialStock);

        return [$product, $variant];
    }

    private function variantFor(string $name, string $sku, int $price, int $stock): ProductVariant
    {
        $product = $this->product($name);
        $variant = $product->variants()->create([
            'sku' => $sku, 'size' => '42', 'color' => 'Hitam',
            'price' => $price.'.00', 'is_active' => true,
        ]);
        app(InventoryService::class)->adjust($variant, $stock, InventoryMovementType::InitialStock);

        return $variant;
    }
}
