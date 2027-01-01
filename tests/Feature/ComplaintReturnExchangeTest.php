<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ReturnPolicy;
use App\Models\ReturnRequest;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComplaintReturnExchangeTest extends TestCase
{
    use RefreshDatabase;

    private Branch $pur;

    private Branch $pbg;

    private Category $category;

    private ProductVariant $origVariant;

    private ProductVariant $replVariant;

    private Customer $customer;

    private Order $purOrder;

    private Order $pbgOrder;

    private User $superAdmin;

    private User $purAdmin;

    private User $pbgAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pur = Branch::query()->firstOrCreate(
            ['slug' => Branch::PURWOKERTO],
            ['code' => 'PUR', 'name' => 'Planet Shoes Purwokerto', 'address' => 'Purwokerto', 'is_active' => true],
        );
        $this->pbg = Branch::query()->firstOrCreate(
            ['slug' => Branch::PURBALINGGA],
            ['code' => 'PBG', 'name' => 'Planet Shoes Purbalingga', 'address' => 'Purbalingga', 'is_active' => true],
        );

        $brand = Brand::create(['name' => 'Adidas', 'slug' => 'adidas', 'is_active' => true]);
        $this->category = Category::create(['name' => 'Sneakers', 'slug' => 'sneakers', 'is_active' => true]);

        $product = Product::create([
            'branch_id' => $this->pur->id,
            'brand_id' => $brand->id,
            'category_id' => $this->category->id,
            'name' => 'Samba OG',
            'slug' => 'samba-og',
            'status' => ProductStatus::Active,
        ]);

        $this->origVariant = ProductVariant::create([
            'branch_id' => $this->pur->id,
            'product_id' => $product->id,
            'sku' => 'SMB-41',
            'size' => '41',
            'color' => 'Putih',
            'price' => 500000,
            'weight_grams' => 800,
            'is_active' => true,
        ]);
        $this->replVariant = ProductVariant::create([
            'branch_id' => $this->pur->id,
            'product_id' => $product->id,
            'sku' => 'SMB-42',
            'size' => '42',
            'color' => 'Putih',
            'price' => 550000,
            'weight_grams' => 800,
            'is_active' => true,
        ]);

        app(InventoryService::class)->adjust($this->origVariant, 2, InventoryMovementType::InitialStock);
        app(InventoryService::class)->adjust($this->replVariant, 3, InventoryMovementType::InitialStock);

        $this->customer = Customer::create([
            'name' => 'Customer Retur',
            'email' => 'retur@example.test',
            'password' => 'StrongPass123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->purOrder = Order::create([
            'customer_id' => $this->customer->id,
            'branch_id' => $this->pur->id,
            'order_number' => 'PS-PUR-RET-001',
            'access_token' => str_repeat('r', 48),
            'recipient_name' => 'Customer Retur',
            'recipient_phone' => '081234567890',
            'address' => 'Jl. Test',
            'province' => 'Jawa Tengah',
            'city' => 'Banyumas',
            'district' => 'Purwokerto Timur',
            'village' => 'Purwokerto Lor',
            'subtotal' => 500000,
            'discount_total' => 0,
            'shipping_cost' => 15000,
            'grand_total' => 515000,
            'order_status' => OrderStatus::Completed,
            'payment_status' => PaymentStatus::Paid,
            'placed_at' => now(),
        ]);
        $this->purOrder->items()->create([
            'product_variant_id' => $this->origVariant->id,
            'product_name' => 'Samba OG',
            'sku' => 'SMB-41',
            'variant_size' => '41',
            'variant_color' => 'Putih',
            'unit_price' => 500000,
            'quantity' => 1,
            'line_total' => 500000,
        ]);

        $this->pbgOrder = Order::create([
            'customer_id' => $this->customer->id,
            'branch_id' => $this->pbg->id,
            'order_number' => 'PS-PBG-RET-001',
            'access_token' => str_repeat('p', 48),
            'recipient_name' => 'Customer Retur',
            'recipient_phone' => '081234567890',
            'address' => 'Jl. PBG',
            'province' => 'Jawa Tengah',
            'city' => 'Purbalingga',
            'district' => 'Purbalingga',
            'village' => 'Purbalingga Wetan',
            'subtotal' => 300000,
            'discount_total' => 0,
            'shipping_cost' => 15000,
            'grand_total' => 315000,
            'order_status' => OrderStatus::Completed,
            'payment_status' => PaymentStatus::Paid,
            'placed_at' => now(),
        ]);

        $this->superAdmin = User::create([
            'name' => 'Super',
            'email' => 'super-ret@example.test',
            'password' => 'StrongPass123!',
            'role' => User::ROLE_ADMIN,
            'branch_id' => null,
            'is_active' => true,
        ]);
        $this->purAdmin = User::create([
            'name' => 'Admin PUR',
            'email' => 'pur-ret@example.test',
            'password' => 'StrongPass123!',
            'role' => User::ROLE_ADMIN,
            'branch_id' => $this->pur->id,
            'is_active' => true,
        ]);
        $this->pbgAdmin = User::create([
            'name' => 'Admin PBG',
            'email' => 'pbg-ret@example.test',
            'password' => 'StrongPass123!',
            'role' => User::ROLE_ADMIN,
            'branch_id' => $this->pbg->id,
            'is_active' => true,
        ]);
    }

    public function test_complaint_inherits_order_branch_and_is_isolated_between_branches(): void
    {
        $this->actingAs($this->customer, 'customer')
            ->postJson(route('customer.complaints.store'), [
                'category' => 'product_size',
                'subject' => 'Ukuran terlalu kecil',
                'message' => 'Saya membeli ukuran 41 tapi terlalu sempit, ingin tukar ukuran.',
                'order_number' => $this->pbgOrder->order_number,
            ])
            ->assertCreated();

        $complaint = Complaint::query()->sole();
        $this->assertSame($this->pbg->id, $complaint->branch_id);

        // Admin PUR must NOT view PBG complaint.
        $this->actingAs($this->purAdmin, 'web')
            ->get(route('admin.complaints.editor', $complaint))
            ->assertForbidden();

        // Admin PBG CAN view and save WhatsApp consultation notes.
        $this->actingAs($this->pbgAdmin, 'web')
            ->get(route('admin.complaints.editor', $complaint))
            ->assertOk();

        $this->actingAs($this->pbgAdmin, 'web')
            ->post(route('admin.complaints.update', $complaint), [
                'whatsapp_consultation_notes' => 'Sudah dikonfirmasi lewat WA pukul 10:00 WIB.',
            ])
            ->assertRedirect();

        $this->assertNotNull($complaint->fresh()->last_whatsapp_contact_at);
        $this->assertStringContainsString('WA', $complaint->fresh()->whatsapp_consultation_notes);
    }

    public function test_scenario_h_exchange_reserves_replacement_waits_for_inspection_and_completes(): void
    {
        ReturnPolicy::create([
            'name' => 'Kebijakan Pusat',
            'scope' => ReturnPolicy::SCOPE_CENTRAL,
            'allow_return' => true,
            'allow_exchange' => true,
            'return_window_days' => null,
            'is_active' => true,
        ]);

        $orderItem = $this->purOrder->items()->sole();

        // 1. Customer submits exchange request for size 42 (+Rp50.000 price diff).
        $this->actingAs($this->customer, 'customer')
            ->postJson(route('customer.returns.store'), [
                'order_id' => $this->purOrder->id,
                'type' => 'exchange',
                'reason_category' => 'size_exchange',
                'reason_detail' => 'Mohon tukar ke ukuran 42 karena 41 kurang nyaman.',
                'items' => [
                    [
                        'order_item_id' => $orderItem->id,
                        'quantity' => 1,
                        'replacement_variant_id' => $this->replVariant->id,
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.price_difference', 50000);

        $returnReq = ReturnRequest::query()->sole();
        $this->assertSame($this->pur->id, $returnReq->branch_id);

        // Replacement stock is RESERVED immediately, original NOT restocked yet!
        $replInv = Inventory::query()->where('product_variant_id', $this->replVariant->id)->firstOrFail();
        $origInv = Inventory::query()->where('product_variant_id', $this->origVariant->id)->firstOrFail();
        $this->assertSame(3, $replInv->quantity_on_hand);
        $this->assertSame(1, $replInv->quantity_reserved);
        $this->assertSame(2, $origInv->quantity_on_hand);

        // Cross-branch Admin PBG is blocked.
        $this->actingAs($this->pbgAdmin, 'web')
            ->get(route('admin.returns.show', $returnReq))
            ->assertForbidden();

        // 2. Admin PUR approves.
        $this->actingAs($this->purAdmin, 'web')
            ->post(route('admin.returns.approve', $returnReq), [
                'return_instructions' => 'Kirim ke Planet Shoes Purwokerto.',
            ])
            ->assertRedirect();
        $this->assertSame(2, $origInv->fresh()->quantity_on_hand);

        // 3. Branch marks item received (still NOT restocked!).
        $this->actingAs($this->purAdmin, 'web')
            ->post(route('admin.returns.receive', $returnReq), [
                'return_tracking_number' => 'RET-AWB-01',
            ])
            ->assertRedirect();
        $this->assertSame(2, $origInv->fresh()->quantity_on_hand);

        // 4. Physical inspection approved & resellable -> original restocked ONCE.
        $this->actingAs($this->purAdmin, 'web')
            ->post(route('admin.returns.inspect', $returnReq), [
                'item_condition' => 'good_resellable',
                'packaging_condition' => 'intact',
                'is_resellable' => '1',
                'restock_approved' => '1',
                'decision' => 'approve_exchange',
                'notes' => 'Barang mulus lengkap.',
            ])
            ->assertRedirect();

        $this->assertSame(3, $origInv->fresh()->quantity_on_hand);

        // 5. Complete exchange -> replacement stock committed (3 -> 2, reserved 1 -> 0).
        $this->actingAs($this->purAdmin, 'web')
            ->post(route('admin.returns.complete', $returnReq), [
                'exchange_courier' => 'JNE',
                'exchange_tracking_number' => 'EXC-AWB-99',
            ])
            ->assertRedirect();

        $this->assertSame(ReturnRequest::STATUS_COMPLETED, $returnReq->fresh()->status);
        $this->assertSame(2, $replInv->fresh()->quantity_on_hand);
        $this->assertSame(0, $replInv->fresh()->quantity_reserved);
    }

    public function test_rejected_exchange_releases_replacement_reservation_and_wa_setting_is_super_admin_only(): void
    {
        $orderItem = $this->purOrder->items()->sole();

        $this->actingAs($this->customer, 'customer')
            ->postJson(route('customer.returns.store'), [
                'order_id' => $this->purOrder->id,
                'type' => 'exchange',
                'reason_category' => 'size_exchange',
                'reason_detail' => 'Tukar ukuran karena terlalu sempit.',
                'items' => [['order_item_id' => $orderItem->id, 'quantity' => 1, 'replacement_variant_id' => $this->replVariant->id]],
            ])->assertCreated();

        $returnReq = ReturnRequest::query()->sole();
        $this->actingAs($this->purAdmin, 'web')
            ->post(route('admin.returns.reject', $returnReq), ['rejection_reason' => 'Tidak memenuhi syarat'])
            ->assertRedirect();

        $replInv = Inventory::query()->where('product_variant_id', $this->replVariant->id)->firstOrFail();
        $this->assertSame(0, $replInv->quantity_reserved);

        // Branch admin cannot update central WhatsApp CS setting.
        $this->actingAs($this->purAdmin, 'web')
            ->post(route('admin.returns.whatsapp.update'), ['support_whatsapp_number' => '628111111111'])
            ->assertForbidden();

        // Super Admin can update central WhatsApp CS setting.
        $this->actingAs($this->superAdmin, 'web')
            ->post(route('admin.returns.whatsapp.update'), ['support_whatsapp_number' => '628123456789'])
            ->assertRedirect();

        $this->assertSame('628123456789', StoreSetting::getValue('support_whatsapp_number'));
    }
}
