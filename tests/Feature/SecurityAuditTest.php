<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Brand;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\District;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Shipment;
use App\Models\ShippingWebhookEvent;
use App\Models\User;
use App\Models\Village;
use App\Services\Payment\PaymentService;
use App\Support\Csv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role): User
    {
        return User::create([
            'name' => ucfirst($role).' QA',
            'email' => $role.'-'.Str::random(6).'@audit.test',
            'password' => 'password',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function customer(string $email = 'cust@audit.test', bool $active = true): Customer
    {
        return Customer::create([
            'name' => 'Pelanggan Audit',
            'email' => $email,
            'password' => 'password123',
            'is_active' => $active,
            'email_verified_at' => now(),
        ]);
    }

    private function makeOrder(?Customer $customer = null, string $status = 'pending_payment', string $paymentStatus = 'pending', string $number = 'PS-SEC-001'): Order
    {
        return Order::create([
            'customer_id' => $customer?->id,
            'order_number' => $number,
            'access_token' => Str::random(48),
            'recipient_name' => 'Penerima Audit',
            'recipient_phone' => '081234567890',
            'address' => 'Jl. Audit No. 1',
            'province' => 'Jawa Tengah',
            'city' => 'Banyumas',
            'district' => 'Purwokerto',
            'village' => 'Purwokerto Wetan',
            'postal_code' => '53111',
            'subtotal' => 100000,
            'discount_total' => 0,
            'shipping_cost' => 10000,
            'grand_total' => 110000,
            'order_status' => $status,
            'payment_status' => $paymentStatus,
            'shipping_service' => 'Reguler',
            'placed_at' => now(),
        ]);
    }

    public function test_sec01_biteship_webhook_cannot_be_poisoned_by_unauthorized_delivery_id(): void
    {
        config([
            'shipping.biteship.webhook_signature_key' => 'X-Biteship-Signature',
            'shipping.biteship.webhook_signature_secret' => 'biteship-secret-audit',
        ]);

        $order = $this->makeOrder(null, OrderStatus::Processing->value, PaymentStatus::Paid->value, 'PS-SEC-SHIP');
        $shipment = Shipment::create([
            'order_id' => $order->id,
            'provider' => 'biteship',
            'biteship_order_id' => 'ord-poison-1',
            'creation_status' => Shipment::CREATION_CREATED,
            'shipping_status' => 'confirmed',
        ]);

        $payload = [
            'id' => 'evt-poison-1',
            'event' => 'order.waybill_id',
            'order_id' => 'ord-poison-1',
            'courier_waybill_id' => 'JNE123456',
            'status' => 'confirmed',
        ];

        // 1. Attacker sends unauthorized webhook first with the same delivery_id.
        $this->withHeaders(['X-Biteship-Signature' => 'attacker-wrong'])
            ->postJson(route('webhooks.shipping.biteship'), $payload)
            ->assertStatus(401);

        $this->assertSame(ShippingWebhookEvent::STATUS_REJECTED, ShippingWebhookEvent::query()->where('delivery_id', 'evt-poison-1')->sole()->processing_status);

        // 2. Genuine authorized webhook with the same delivery_id MUST still process.
        $this->withHeaders(['X-Biteship-Signature' => 'biteship-secret-audit'])
            ->postJson(route('webhooks.shipping.biteship'), $payload)
            ->assertOk()
            ->assertSee('OK');

        $event = ShippingWebhookEvent::query()->where('delivery_id', 'evt-poison-1')->sole();
        $this->assertTrue($event->signature_valid);
        $this->assertSame(ShippingWebhookEvent::STATUS_PROCESSED, $event->processing_status);
        $this->assertSame('JNE123456', $shipment->fresh()->waybill_id);

        // 3. Unauthorized replay of a processed delivery_id MUST return 401 (no duplicate oracle) and never overwrite it.
        $this->withHeaders(['X-Biteship-Signature' => 'attacker-wrong'])
            ->postJson(route('webhooks.shipping.biteship'), array_merge($payload, ['courier_waybill_id' => 'FAKE999']))
            ->assertStatus(401);

        $this->assertTrue($event->fresh()->signature_valid);
        $this->assertSame('JNE123456', $shipment->fresh()->waybill_id);
    }

    public function test_sec02_doit_webhook_cannot_mark_manual_payment_as_paid(): void
    {
        config([
            'payment.doit.enabled' => true,
            'payment.doit.webhook_secret' => 'doit-secret-audit',
            'payment.doit.webhook_tolerance_seconds' => 300,
        ]);

        $order = $this->makeOrder(null, OrderStatus::PendingPayment->value, PaymentStatus::Pending->value, 'PS-SEC-MAN');
        $manualPayment = Payment::create([
            'order_id' => $order->id,
            'provider' => 'manual',
            'method' => 'manual',
            'amount' => 110000,
            'currency' => 'IDR',
            'status' => PaymentStatus::Pending,
        ]);

        $body = json_encode([
            'id' => 'evt-doit-cross',
            'type' => 'payment.paid',
            'data' => [
                'id' => 'pay_cross_1',
                'reference' => $order->order_number.'-'.$manualPayment->id,
                'amount' => 110000,
            ],
        ], JSON_THROW_ON_ERROR);

        $ts = (string) time();
        $sig = hash_hmac('sha256', $ts.'.'.$body, 'doit-secret-audit');

        $this->call(
            'POST',
            route('webhooks.payment', ['provider' => 'doit']),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_PAYBRIDGE_SIGNATURE' => "t={$ts},v1={$sig}",
            ],
            $body
        )->assertOk();

        $this->assertSame(PaymentStatus::Pending, $manualPayment->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $order->fresh()->payment_status);
    }

    public function test_sec02_reconcile_returns_string_status_and_never_downgrades_paid_payment(): void
    {
        config([
            'payment.doit.enabled' => true,
            'payment.doit.api_key' => 'pb_test_audit',
            'payment.doit.base_url' => 'https://doit.example.test',
        ]);

        $order = $this->makeOrder(null, OrderStatus::PendingPayment->value, PaymentStatus::Pending->value, 'PS-SEC-REC');
        $payment = Payment::create([
            'order_id' => $order->id,
            'provider' => 'doit',
            'method' => 'doit_qris',
            'provider_reference' => 'PS-SEC-REC-1',
            'amount' => 110000,
            'currency' => 'IDR',
            'status' => PaymentStatus::Pending,
            'metadata' => ['doit_payment_id' => 'pay_audit_1'],
        ]);

        Http::fake([
            'https://doit.example.test/v1/payments/pay_audit_1' => Http::sequence()
                ->push(['status' => 'paid', 'reference' => 'PS-SEC-REC-1', 'amount' => 110000, 'paid_at' => now()->toIso8601String()], 200)
                ->push(['status' => 'pending', 'reference' => 'PS-SEC-REC-1', 'amount' => 110000], 200),
        ]);

        $admin = $this->admin(User::ROLE_ADMIN);
        $this->actingAs($admin)
            ->post(route('admin.payments.reconcile', $payment))
            ->assertRedirect()
            ->assertSessionHas('success', 'Status pembayaran diperbarui menjadi paid.');

        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);

        // Second reconcile reporting stale "pending" must never downgrade Paid payment.
        $result = app(PaymentService::class)->reconcile('pay_audit_1');
        $this->assertSame('paid', $result['status']);
        $this->assertFalse($result['updated']);
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
    }

    public function test_sec03_deactivated_customer_session_is_terminated_immediately(): void
    {
        $customer = $this->customer('inactive-session@audit.test', true);
        $this->actingAs($customer, 'customer');

        $customer->update(['is_active' => false]);

        $this->get(route('customer.profile'))->assertRedirect(route('customer.login'));
        $this->assertGuest('customer');

        $this->actingAs($customer->fresh(), 'customer');
        $this->getJson(route('customer.addresses.index'))->assertStatus(403);
        $this->assertGuest('customer');

        $this->actingAs($customer->fresh(), 'customer');
        $this->get(route('checkout.show'))->assertRedirect(route('customer.login'));
        $this->assertGuest('customer');
    }

    public function test_sec04_security_headers_and_sensitive_referrer_protection(): void
    {
        $this->withoutVite();

        $public = $this->get(route('home'));
        $public->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $order = $this->makeOrder();
        $orderResp = $this->get(route('order.status', $order));
        $orderResp->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', (string) $orderResp->headers->get('Cache-Control'));

        $adminLogin = $this->get(route('admin.login'));
        $adminLogin->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', (string) $adminLogin->headers->get('Cache-Control'));
    }

    public function test_sec05_voucher_preview_endpoint_is_rate_limited(): void
    {
        $customer = Customer::create([
            'name' => 'Security Test Customer',
            'email' => 'security-voucher@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->actingAs($customer, 'customer');

        $last = null;
        for ($i = 0; $i < 31; $i++) {
            $last = $this->postJson(route('checkout.promotion-quote'), ['code' => 'CHECK'.$i]);
        }

        $last->assertStatus(429);
    }

    public function test_sec06_csv_formula_injection_is_neutralized_in_exports(): void
    {
        $this->assertSame("'=CMD|' /C calc'!A0", Csv::safeCell("=CMD|' /C calc'!A0"));
        $this->assertSame("'+1+1", Csv::safeCell('+1+1'));
        $this->assertSame("'-2+3", Csv::safeCell('-2+3'));
        $this->assertSame("'@SUM(A1)", Csv::safeCell('@SUM(A1)'));
        $this->assertSame(125000, Csv::safeCell(125000));
        $this->assertSame('Sepatu Lari', Csv::safeCell('Sepatu Lari'));

        $order = $this->makeOrder(null, OrderStatus::Processing->value, PaymentStatus::Paid->value, '=HYPERLINK("http://evil")');
        $order->items()->create([
            'product_name' => '=CMD|calc',
            'sku' => '+SKU-1',
            'variant_size' => '42',
            'unit_price' => 100000,
            'quantity' => 1,
            'line_total' => 100000,
        ]);

        $admin = $this->admin(User::ROLE_ADMIN);
        $ordersCsv = $this->actingAs($admin)->get(route('admin.orders.export'))->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK(", $ordersCsv);

        $reportCsv = $this->actingAs($admin)->get(route('admin.reports.export'))->streamedContent();
        $this->assertStringContainsString("'=CMD|calc", $reportCsv);
        $this->assertStringContainsString("'+SKU-1", $reportCsv);
    }

    public function test_sec07_profile_email_normalization_and_password_session_rotation(): void
    {
        $alice = $this->customer('alice@audit.test');
        $this->customer('other@audit.test');

        $this->actingAs($alice, 'customer')
            ->from(route('customer.profile'))
            ->put(route('customer.profile.update'), [
                'name' => 'Alice',
                'phone' => '081234567890',
                'email' => '  OTHER@AUDIT.TEST  ',
            ])
            ->assertRedirect(route('customer.profile'))
            ->assertSessionHasErrors('email');

        $oldSessionId = session()->getId();
        $this->actingAs($alice, 'customer')
            ->put(route('customer.password.change'), [
                'current_password' => 'password123',
                'password' => 'new-strong-password-123',
                'password_confirmation' => 'new-strong-password-123',
            ])
            ->assertRedirect();

        $this->assertNotSame($oldSessionId, session()->getId());
    }

    public function test_sec08_unsafe_hosted_url_scheme_is_not_rendered_as_anchor(): void
    {
        $this->withoutVite();

        $order = $this->makeOrder();
        Payment::create([
            'order_id' => $order->id,
            'provider' => 'doit',
            'method' => 'doit_qris',
            'amount' => 110000,
            'currency' => 'IDR',
            'status' => PaymentStatus::Pending,
            'metadata' => ['hosted_url' => 'javascript:alert(1)'],
        ]);

        $this->get(route('order.status', $order))
            ->assertOk()
            ->assertDontSee('javascript:alert(1)', false);
    }

    public function test_customer_idor_and_admin_rbac_boundaries(): void
    {
        $this->withoutVite();

        $alice = $this->customer('alice-idor@audit.test');
        $bob = $this->customer('bob-idor@audit.test');

        $prov = Province::create(['code' => '33', 'name' => 'Jawa Tengah']);
        $reg = Regency::create(['province_id' => $prov->id, 'code' => '3302', 'name' => 'Banyumas']);
        $dist = District::create(['regency_id' => $reg->id, 'code' => '330224', 'name' => 'Purwokerto Timur']);
        $vil = Village::create(['district_id' => $dist->id, 'code' => '3302241001', 'name' => 'Sokanegara']);

        $bobAddress = CustomerAddress::create([
            'customer_id' => $bob->id,
            'label' => 'Rumah Bob',
            'recipient_name' => 'Bob',
            'recipient_phone' => '081234567890',
            'province_id' => $prov->id,
            'regency_id' => $reg->id,
            'district_id' => $dist->id,
            'village_id' => $vil->id,
            'postal_code' => '53115',
            'address' => 'Jl. Bob',
            'is_primary' => true,
        ]);

        $bobOrder = $this->makeOrder($bob, OrderStatus::PendingPayment->value, PaymentStatus::Pending->value, 'PS-BOB-001');

        $cat = Category::create(['name' => 'Running', 'slug' => 'running', 'is_active' => true]);
        $brand = Brand::create(['name' => 'Nike', 'slug' => 'nike', 'is_active' => true]);
        $product = Product::create(['name' => 'Shoe', 'slug' => 'shoe-sec', 'category_id' => $cat->id, 'brand_id' => $brand->id, 'status' => ProductStatus::Active]);
        $variant = $product->variants()->create(['sku' => 'SEC-42', 'size' => '42', 'price' => 100000, 'is_active' => true]);
        $bobCart = Cart::create(['token' => Str::random(48), 'expires_at' => now()->addDay()]);
        $bobCartItem = $bobCart->items()->create(['product_variant_id' => $variant->id, 'quantity' => 1]);

        // Alice cannot touch Bob's address, order, cart item, or admin panel.
        $this->actingAs($alice, 'customer');
        $this->putJson(route('customer.addresses.update', $bobAddress->id), ['label' => 'Hacked'])->assertStatus(404);
        $this->deleteJson(route('customer.addresses.destroy', $bobAddress->id))->assertStatus(404);
        $this->postJson(route('customer.addresses.primary', $bobAddress->id))->assertStatus(404);
        $this->get(route('order.status', $bobOrder))->assertStatus(404);
        $this->post(route('order.payment', $bobOrder), ['method' => 'mock'])->assertStatus(404);
        $this->patchJson(route('cart.items.update', $bobCartItem->id), ['quantity' => 2])->assertStatus(404);
        $this->deleteJson(route('cart.items.destroy', $bobCartItem->id))->assertStatus(404);
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));

        // Admin RBAC matrix (explicitly target the 'web' guard after customer guard assertions)
        $productAdmin = $this->admin(User::ROLE_PRODUCT);
        $this->actingAs($productAdmin, 'web')->get(route('admin.orders.index'))->assertForbidden();
        $this->actingAs($productAdmin, 'web')->get(route('admin.payments.index'))->assertForbidden();
        $this->actingAs($productAdmin, 'web')->get(route('admin.members.index'))->assertForbidden();
        $this->actingAs($productAdmin, 'web')->get(route('admin.settings.index'))->assertForbidden();

        $orderAdmin = $this->admin(User::ROLE_ORDER);
        $this->actingAs($orderAdmin, 'web')->get(route('admin.products.create'))->assertForbidden();
        $this->actingAs($orderAdmin, 'web')->get(route('admin.settings.index'))->assertForbidden();
        $manualPayment = Payment::create(['order_id' => $bobOrder->id, 'provider' => 'manual', 'method' => 'manual', 'amount' => 110000, 'currency' => 'IDR', 'status' => PaymentStatus::Pending]);
        $this->actingAs($orderAdmin, 'web')->post(route('admin.payments.approve', $manualPayment))->assertForbidden();

        $serviceAdmin = $this->admin(User::ROLE_SERVICE);
        $this->actingAs($serviceAdmin, 'web')->get(route('admin.orders.index'))->assertForbidden();
        $this->actingAs($serviceAdmin, 'web')->get(route('admin.products.index'))->assertForbidden();
        $this->actingAs($serviceAdmin, 'web')->get(route('admin.members.index'))->assertForbidden();
    }
}
