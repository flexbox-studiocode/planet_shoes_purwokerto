<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductReviewTest extends TestCase
{
    private function createProductFixture(): array
    {
        $category = Category::query()->create(['name' => 'Lifestyle', 'slug' => 'lifestyle-review', 'is_active' => true]);
        $brand = Brand::query()->create(['name' => 'Adidas', 'slug' => 'adidas-review', 'is_active' => true]);
        $product = Product::query()->create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => 'Samba QA',
            'slug' => 'samba-qa',
            'description' => 'Produk pengujian ulasan terverifikasi.',
            'status' => ProductStatus::Active,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'SAMBA-QA-42',
            'size' => '42',
            'color' => 'Hitam',
            'color_hex' => '#171717',
            'price' => 1200000,
            'is_active' => true,
        ]);
        Inventory::query()->create(['product_variant_id' => $variant->id, 'quantity_on_hand' => 5]);

        return [$product, $variant];
    }

    private function createCustomer(string $email, bool $verified = true): Customer
    {
        return Customer::query()->create([
            'name' => 'Customer '.Str::before($email, '@'),
            'email' => $email,
            'phone' => '081234567890',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
            'email_verified_at' => $verified ? now() : null,
        ]);
    }

    private function createOrder(Customer $customer, ProductVariant $variant, OrderStatus $status, PaymentStatus $paymentStatus): Order
    {
        $order = Order::query()->create([
            'customer_id' => $customer->id,
            'order_number' => 'PS-REV-'.Str::upper(Str::random(6)),
            'access_token' => Str::random(64),
            'recipient_name' => $customer->name,
            'recipient_phone' => '081234567890',
            'address' => 'Jl. QA No. 1',
            'province' => 'Jawa Tengah',
            'city' => 'Banyumas',
            'district' => 'Purwokerto',
            'subtotal' => 1200000,
            'grand_total' => 1200000,
            'order_status' => $status,
            'payment_status' => $paymentStatus,
            'placed_at' => now()->subDays(3),
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'product_name' => $variant->product->name,
            'sku' => $variant->sku,
            'variant_size' => $variant->size,
            'variant_color' => $variant->color,
            'unit_price' => 1200000,
            'quantity' => 1,
            'line_total' => 1200000,
        ]);

        return $order;
    }

    private function admin(): User
    {
        return User::query()->create([
            'name' => 'Admin Review QA',
            'email' => 'admin-review-'.Str::random(4).'@planetshoes.id',
            'password' => Hash::make('AdminPass123!'),
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }

    public function test_guest_and_unverified_customer_cannot_submit_review(): void
    {
        [$product] = $this->createProductFixture();

        $this->postJson(route('product.reviews.store', $product->slug), [
            'rating' => 5,
            'comment' => 'Sepatu sangat nyaman digunakan setiap hari.',
        ])->assertUnauthorized();

        $this->post(route('product.reviews.store', $product->slug), [
            'rating' => 5,
            'comment' => 'Sepatu sangat nyaman digunakan setiap hari.',
        ])->assertRedirect(route('customer.login'));

        $unverified = $this->createCustomer('unverified@example.com', false);
        $this->actingAs($unverified, 'customer')
            ->postJson(route('product.reviews.store', $product->slug), [
                'rating' => 5,
                'comment' => 'Sepatu sangat nyaman digunakan setiap hari.',
            ])
            ->assertForbidden();
    }

    public function test_customer_without_eligible_completed_paid_order_is_rejected(): void
    {
        [$product, $variant] = $this->createProductFixture();
        $buyer = $this->createCustomer('buyer-no-order@example.com');
        $other = $this->createCustomer('other-owner@example.com');

        // No order at all
        $this->actingAs($buyer, 'customer')
            ->postJson(route('product.reviews.store', $product->slug), [
                'rating' => 5,
                'comment' => 'Mencoba memberi ulasan tanpa membeli.',
            ])->assertForbidden();

        // Pending / processing / cancelled / unpaid orders
        foreach ([
            [OrderStatus::PendingPayment, PaymentStatus::Pending],
            [OrderStatus::Processing, PaymentStatus::Paid],
            [OrderStatus::Cancelled, PaymentStatus::Paid],
            [OrderStatus::Completed, PaymentStatus::Pending],
        ] as [$status, $paymentStatus]) {
            $order = $this->createOrder($buyer, $variant, $status, $paymentStatus);
            $this->actingAs($buyer, 'customer')
                ->postJson(route('product.reviews.store', $product->slug), [
                    'rating' => 4,
                    'comment' => 'Mencoba memberi ulasan pada pesanan belum selesai.',
                    'order_id' => $order->id,
                ])->assertForbidden();
        }

        // Another customer's completed paid order cannot be spoofed
        $otherOrder = $this->createOrder($other, $variant, OrderStatus::Completed, PaymentStatus::Paid);
        $this->actingAs($buyer, 'customer')
            ->postJson(route('product.reviews.store', $product->slug), [
                'rating' => 5,
                'comment' => 'Mencoba memakai order milik orang lain.',
                'order_id' => $otherOrder->id,
            ])->assertForbidden();
    }

    public function test_eligible_customer_submits_review_moderated_by_admin_and_duplicate_is_blocked(): void
    {
        $this->withoutVite();
        [$product, $variant] = $this->createProductFixture();
        $customer = $this->createCustomer('verified-buyer@example.com');
        $order = $this->createOrder($customer, $variant, OrderStatus::Completed, PaymentStatus::Paid);

        $response = $this->actingAs($customer, 'customer')
            ->postJson(route('product.reviews.store', $product->slug), [
                'rating' => 5,
                'comment' => 'Kualitas kulit dan sol sangat baik, ukuran pas di kaki.',
                'order_id' => $order->id,
            ])
            ->assertCreated()
            ->assertJsonPath('review.is_approved', false)
            ->assertJsonPath('reviews.summary.count', 0)
            ->assertJsonPath('reviews.viewer.can_review', false)
            ->assertJsonPath('reviews.viewer.reason', 'already_reviewed');

        $reviewId = (int) $response->json('review.id');
        $this->assertDatabaseHas('reviews', [
            'id' => $reviewId,
            'product_id' => $product->id,
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'author_name' => $customer->name,
            'rating' => 5,
            'is_approved' => false,
        ]);

        // Duplicate submission for the same order is rejected with 409 Conflict
        $this->actingAs($customer, 'customer')
            ->postJson(route('product.reviews.store', $product->slug), [
                'rating' => 4,
                'comment' => 'Percobaan ulasan kedua pada pesanan yang sama.',
                'order_id' => $order->id,
            ])->assertStatus(409);

        $this->assertSame(1, Review::query()->where('product_id', $product->id)->count());

        // Author sees their own pending review under viewer.existing_reviews, while public items stay empty
        $this->getJson(route('product.reviews.index', $product->slug))
            ->assertOk()
            ->assertJsonPath('items', [])
            ->assertJsonPath('summary.count', 0)
            ->assertJsonPath('viewer.existing_reviews.0.is_approved', false);

        // Guest must NOT see the pending review anywhere on the product page
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get('/produk/'.$product->slug)
            ->assertOk()
            ->assertDontSee('Kualitas kulit dan sol sangat baik, ukuran pas di kaki.');

        // Admin filters pending vs approved cleanly and approves the review
        $admin = $this->admin();
        $this->actingAs($admin, 'web')
            ->get(route('admin.reviews.index', ['status' => 'pending']))
            ->assertOk()
            ->assertSee($order->order_number);

        $this->actingAs($admin, 'web')
            ->get(route('admin.reviews.index', ['status' => 'approved']))
            ->assertOk()
            ->assertDontSee($order->order_number);

        $this->actingAs($admin, 'web')
            ->post(route('admin.reviews.approve', $reviewId))
            ->assertRedirect();

        $this->actingAs($admin, 'web')
            ->get(route('admin.reviews.index', ['status' => 'approved']))
            ->assertOk()
            ->assertSee($order->order_number);

        // Published review now appears on the product page & updates rating average on home card
        $this->get('/produk/'.$product->slug)
            ->assertOk()
            ->assertSee('Kualitas kulit dan sol sangat baik, ukuran pas di kaki.')
            ->assertSee('Ulasan (1)');

        $this->getJson(route('product.reviews.index', $product->slug))
            ->assertOk()
            ->assertJsonPath('summary.count', 1)
            ->assertJsonPath('summary.average', 5);

        $this->get('/')->assertOk()->assertSee('Rating 5.0 / 5');

        // Soft deleting removes it from public storefront
        $this->actingAs($admin, 'web')
            ->delete(route('admin.reviews.destroy', $reviewId))
            ->assertRedirect();

        $this->getJson(route('product.reviews.index', $product->slug))
            ->assertOk()
            ->assertJsonPath('summary.count', 0);
    }
}
