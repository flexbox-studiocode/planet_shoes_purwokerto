<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\LoyaltyPointsEntry;
use App\Models\MembershipApplication;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Inventory\InventoryService;
use App\Services\Mail\BrevoMailService;
use App\Services\Mail\OrderEmailNotifier;
use App\Services\Member\LoyaltyPointService;
use App\Services\Member\MembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberIdentityAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCheckoutRegions();

        $category = Category::create(['name' => 'Running', 'slug' => 'running', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Sepatu Uji Member',
            'slug' => 'sepatu-uji-member',
            'status' => 'active',
        ]);
        $this->variant = $product->variants()->create([
            'sku' => 'MBR-UJI-42',
            'size' => '42',
            'color' => 'Hitam',
            'price' => '60000.00',
            'is_active' => true,
        ]);
        app(InventoryService::class)->adjust($this->variant, 10, InventoryMovementType::InitialStock);
    }

    private function makeCustomer(bool $isMember = true, int $points = 0): Customer
    {
        return Customer::create([
            'name' => $isMember ? 'Rainer Member' : 'Rainer Reguler',
            'email' => ($isMember ? 'member-' : 'reg-').uniqid().'@example.test',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
            'membership_status' => $isMember ? 'active' : null,
            'membership_starts_at' => $isMember ? now()->subMonth() : null,
            'membership_ends_at' => $isMember ? now()->addMonths(35) : null,
            'membership_points' => $points,
        ]);
    }

    private function makeOrder(Customer $customer, string $grandTotal = '60000.00', PaymentStatus $paymentStatus = PaymentStatus::Paid): Order
    {
        return Order::create([
            'customer_id' => $customer->id,
            'order_number' => 'PS-NOTIF-'.uniqid(),
            'access_token' => uniqid('tok_', true),
            'recipient_name' => $customer->name,
            'recipient_phone' => '081200000000',
            'address' => 'Jalan Uji 1',
            'province' => 'Jawa Tengah',
            'city' => 'Purwokerto',
            'district' => 'Purwokerto Timur',
            'subtotal' => $grandTotal,
            'discount_total' => '0.00',
            'shipping_cost' => '0.00',
            'grand_total' => $grandTotal,
            'order_status' => $paymentStatus === PaymentStatus::Paid ? OrderStatus::Processing : OrderStatus::PendingPayment,
            'payment_status' => $paymentStatus,
            'placed_at' => now(),
        ]);
    }

    public function test_header_and_profile_differentiate_active_member_from_regular_account(): void
    {
        $member = $this->makeCustomer(true, 1250);
        $regular = $this->makeCustomer(false, 0);

        $this->actingAs($member, 'customer')
            ->get(route('customer.profile'))
            ->assertOk()
            ->assertSee('is-member-crown')
            ->assertSee('ps-member-crown-mark')
            ->assertSee('Member Aktif')
            ->assertSee('1.250 Poin')
            ->assertSee('open-notifications');

        $this->actingAs($regular, 'customer')
            ->get(route('customer.profile'))
            ->assertOk()
            ->assertDontSee('is-member-crown')
            ->assertDontSee('ps-member-crown-mark')
            ->assertSee('Akun Reguler')
            ->assertSee('Daftar member');
    }

    public function test_checkout_renders_clean_member_strip_for_member_and_regular(): void
    {
        $member = $this->makeCustomer(true, 500);
        $cart = Cart::create(['token' => 'cart-member-'.uniqid(), 'customer_id' => $member->id, 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);

        $this->actingAs($member, 'customer')
            ->withSession(['guest_cart_token' => $cart->token])
            ->get(route('checkout.show'))
            ->assertOk()
            ->assertSee('checkout-member-strip')
            ->assertSee('Member Aktif')
            ->assertSee('+600 poin');

        $regular = $this->makeCustomer(false, 0);
        $regCart = Cart::create(['token' => 'cart-reg-'.uniqid(), 'customer_id' => $regular->id, 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $regCart->id, 'product_variant_id' => $this->variant->id, 'quantity' => 1]);

        $this->actingAs($regular, 'customer')
            ->withSession(['guest_cart_token' => $regCart->token])
            ->get(route('checkout.show'))
            ->assertOk()
            ->assertSee('checkout-member-strip is-regular')
            ->assertSee('Akun Reguler');
    }

    public function test_paid_order_awards_600_points_per_60000_and_creates_toast_notification_for_member_only(): void
    {
        $regular = $this->makeCustomer(false, 0);
        $regOrder = $this->makeOrder($regular, '60000.00');
        $this->assertNull(app(LoyaltyPointService::class)->earnForPaidOrder($regOrder));
        $this->assertSame(0, (int) $regular->fresh()->membership_points);
        $this->assertSame(0, CustomerNotification::query()->where('customer_id', $regular->id)->count());

        $member = $this->makeCustomer(true, 1000);
        $order = $this->makeOrder($member, '60000.00');

        $entry = app(LoyaltyPointService::class)->earnForPaidOrder($order);
        $this->assertNotNull($entry);
        $this->assertSame(600, $entry->points);
        $this->assertSame(1600, (int) $member->fresh()->membership_points);

        $notification = CustomerNotification::query()
            ->where('customer_id', $member->id)
            ->where('type', CustomerNotification::TYPE_POINTS_EARNED)
            ->first();
        $this->assertNotNull($notification);
        $this->assertTrue($notification->show_toast);
        $this->assertNull($notification->toast_shown_at);
        $this->assertStringContainsString('+600 poin', $notification->title);

        $this->actingAs($member, 'customer')
            ->get(route('order.status', $order))
            ->assertOk()
            ->assertSee('Kamu berhasil mendapatkan +600 poin!')
            ->assertSee('data-notif-toast');
    }

    public function test_refund_reverses_earned_points_idempotently_and_notifies_customer(): void
    {
        $member = $this->makeCustomer(true, 200);
        $order = $this->makeOrder($member, '60000.00');

        $loyalty = app(LoyaltyPointService::class);
        $loyalty->earnForPaidOrder($order);
        $this->assertSame(800, (int) $member->fresh()->membership_points);

        $reversal = $loyalty->reverseEarnedPoints($order, 'pembayaran di-refund');
        $this->assertNotNull($reversal);
        $this->assertSame(-600, $reversal->points);
        $this->assertSame(200, (int) $member->fresh()->membership_points);

        // Second reversal is idempotent
        $this->assertNull($loyalty->reverseEarnedPoints($order, 'pembayaran di-refund'));
        $this->assertSame(200, (int) $member->fresh()->membership_points);
        $this->assertSame(1, LoyaltyPointsEntry::query()
            ->where('order_id', $order->id)
            ->where('type', LoyaltyPointsEntry::TYPE_EARN_REVERSAL)
            ->count());

        $this->assertDatabaseHas('customer_notifications', [
            'customer_id' => $member->id,
            'order_id' => $order->id,
            'type' => CustomerNotification::TYPE_POINTS_REVERSED,
        ]);

        // Reward card is hidden on order page once reversed
        $this->actingAs($member, 'customer')
            ->get(route('order.status', $order))
            ->assertOk()
            ->assertDontSee('order-points-reward-card');
    }

    public function test_refund_webhook_reverses_earned_points_automatically(): void
    {
        $member = $this->makeCustomer(true, 0);
        $order = $this->makeOrder($member, '60000.00');
        $payment = Payment::create([
            'order_id' => $order->id,
            'provider' => 'mock',
            'method' => 'mock',
            'provider_reference' => 'MOCK-REF-'.uniqid(),
            'amount' => '60000.00',
            'currency' => 'IDR',
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
        ]);

        app(LoyaltyPointService::class)->earnForPaidOrder($order);
        $this->assertSame(600, (int) $member->fresh()->membership_points);

        $payload = [
            'event_id' => 'evt-refund-'.uniqid(),
            'reference' => $payment->provider_reference,
            'status' => 'refunded',
            'amount' => '60000.00',
        ];
        $sig = hash_hmac('sha256', json_encode($payload), (string) config('app.key'));

        $this->postJson('/webhooks/payment/mock', $payload, ['X-Mock-Signature' => $sig])
            ->assertOk();

        $this->assertSame(0, (int) $member->fresh()->membership_points);
        $this->assertSame(PaymentStatus::Refunded, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->order_status);
    }

    public function test_payment_success_email_includes_earned_points_summary(): void
    {
        $member = $this->makeCustomer(true, 400);
        $order = $this->makeOrder($member, '60000.00');
        app(LoyaltyPointService::class)->earnForPaidOrder($order);

        $captured = [];
        $fakeMail = new class($captured) extends BrevoMailService
        {
            public function __construct(public array &$captured) {}

            public function queue(string $template, array $data, string $toEmail, string $subject, ?string $toName = null, bool $securitySensitive = false): void
            {
                $this->captured[] = compact('template', 'data', 'toEmail', 'subject', 'toName');
            }
        };

        (new OrderEmailNotifier($fakeMail))->paymentSuccess($order->fresh('customer'));

        $this->assertCount(1, $captured);
        $this->assertSame('payment-success', $captured[0]['template']);
        $this->assertSame($member->email, $captured[0]['toEmail']);
        $this->assertSame(600, $captured[0]['data']['pointsEarned']);
        $this->assertSame(1000, $captured[0]['data']['pointsBalance']);
        $this->assertStringContainsString('+600 Poin!', $captured[0]['subject']);
    }

    public function test_customer_notification_endpoints_enforce_ownership_and_update_read_and_toast_state(): void
    {
        $owner = $this->makeCustomer(true, 600);
        $other = $this->makeCustomer(true, 0);

        $notif = CustomerNotification::create([
            'customer_id' => $owner->id,
            'type' => CustomerNotification::TYPE_POINTS_EARNED,
            'title' => 'Kamu berhasil mendapatkan +600 poin!',
            'body' => 'Poin masuk.',
            'action_url' => '/akun#member',
            'show_toast' => true,
        ]);

        // Other customer cannot read/dismiss owner's notification
        $this->actingAs($other, 'customer')
            ->postJson(route('customer.notifications.read', $notif))
            ->assertNotFound();

        $this->actingAs($other, 'customer')
            ->postJson(route('customer.notifications.toast-seen', $notif))
            ->assertNotFound();

        // Owner marks toast seen, then marks read, then read-all
        $this->actingAs($owner, 'customer')
            ->postJson(route('customer.notifications.toast-seen', $notif))
            ->assertOk();
        $this->assertNotNull($notif->fresh()->toast_shown_at);

        $this->actingAs($owner, 'customer')
            ->getJson(route('customer.notifications.index'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('pending_toast', null);

        $this->actingAs($owner, 'customer')
            ->postJson(route('customer.notifications.read', $notif))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
        $this->assertNotNull($notif->fresh()->read_at);
    }

    public function test_membership_approval_creates_in_app_notification(): void
    {
        $customer = $this->makeCustomer(false, 0);
        $app = MembershipApplication::create([
            'customer_id' => $customer->id,
            'application_number' => 'MBR-TEST-'.uniqid(),
            'applicant_name' => $customer->name,
            'applicant_email' => $customer->email,
            'status' => MembershipApplication::STATUS_PENDING,
            'submitted_at' => now(),
        ]);

        app(MembershipService::class)->approveApplication($app, null, 'Disetujui uji');

        $this->assertDatabaseHas('customer_notifications', [
            'customer_id' => $customer->id,
            'type' => CustomerNotification::TYPE_MEMBERSHIP_APPROVED,
            'show_toast' => 1,
        ]);
    }
}
