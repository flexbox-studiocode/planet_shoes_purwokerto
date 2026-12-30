<?php

use App\Models\Complaint;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

// Seed explicit, isolated browser QA fixtures after running existing migrations and seeders.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'planet_shoes_browser_qa') {
    throw new RuntimeException('Run only against the isolated MySQL planet_shoes_browser_qa database in testing.');
}

foreach (['admin_produk', 'admin_pesanan', 'admin_layanan'] as $role) {
    User::firstOrCreate(['email' => $role.'@qa.test'], [
        'name' => 'QA '.$role, 'role' => $role, 'password' => 'qa-password', 'is_active' => true,
    ]);
}

$customer = Customer::firstOrCreate(['email' => 'browser-customer@qa.test'], [
    'name' => 'QA Customer', 'password' => 'qa-password', 'is_active' => true, 'email_verified_at' => now(),
]);
if (! $customer->email_verified_at) {
    $customer->update(['email_verified_at' => now()]);
}
$variant = ProductVariant::firstOrFail();

// Both browser audits open the complaint detail and a published event from these fixtures.
Complaint::firstOrCreate(['ticket_number' => 'QA-BROWSER-1'], [
    'customer_id' => $customer->id, 'subject' => 'Pengiriman QA', 'category' => 'order_shipping',
    'message' => 'Pesanan uji masih menunggu pengiriman.', 'priority' => 'normal', 'status' => 'open',
]);
Event::firstOrCreate(['slug' => 'qa-audit-event'], [
    'title_id' => 'QA Audit Event', 'location' => 'Purwokerto', 'starts_at' => now()->addWeek(),
    'status' => 'published', 'is_active' => true, 'is_published' => true,
]);

for ($i = 1; $i <= 22; $i++) {
    Product::firstOrCreate(['slug' => 'qa-pagination-'.$i], [
        'name' => 'QA pagination '.$i, 'category_id' => $variant->product->category_id,
        'brand_id' => $variant->product->brand_id, 'status' => 'draft',
    ]);
}

foreach (['a' => 'pending', 'b' => 'paid'] as $letter => $status) {
    // Synthetic order status fixture, never a real payment or shipping request.
    $order = Order::firstOrCreate(['order_number' => 'QA-'.strtoupper($letter)], [
        'customer_id' => $customer->id, 'access_token' => str_repeat($letter, 64),
        'recipient_name' => 'QA Recipient', 'recipient_phone' => '0800000000',
        'address' => 'QA Address', 'province' => 'QA', 'city' => 'QA', 'district' => 'QA',
        'subtotal' => 100000, 'discount_total' => 0, 'shipping_cost' => 10000, 'grand_total' => 110000,
        'order_status' => $status === 'paid' ? 'processing' : 'pending_payment',
        'payment_status' => $status, 'placed_at' => now(),
    ]);
    $order->items()->firstOrCreate(['sku' => $variant->sku], [
        'product_variant_id' => $variant->id, 'product_name' => $variant->product->name,
        'variant_size' => $variant->size, 'unit_price' => 100000, 'quantity' => 1, 'line_total' => 100000,
    ]);
    $order->payments()->firstOrCreate(['provider' => 'mock'], [
        'method' => 'mock', 'amount' => 110000, 'status' => $status,
    ]);
}

echo "Isolated admin browser QA fixtures ready.\n";
