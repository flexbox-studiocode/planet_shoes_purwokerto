<?php

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('testing')
    || DB::connection()->getDatabaseName() !== 'planet_shoes_browser_qa'
    || config('database.connections.mysql.port') !== '33316'
    || config('database.connections.mysql.host') !== '127.0.0.1') {
    throw new RuntimeException('Use the isolated browser QA database on localhost port 33316.');
}

$mode = $argv[1] ?? 'seed';
$sku = 'QA-SECTION06-STOCK-42';

if ($mode === 'stock-out' || $mode === 'stock-restore') {
    $variant = ProductVariant::where('sku', $sku)->firstOrFail();
    $variant->inventory()->update(['quantity_on_hand' => $mode === 'stock-out' ? 0 : 6]);
    echo "Isolated QA inventory updated.\n";

    return;
}

if ($mode !== 'seed') {
    throw new InvalidArgumentException('Unsupported QA fixture action.');
}

foreach (['chromium', 'firefox', 'webkit', 'services-chromium', 'services-firefox', 'services-webkit'] as $engine) {
    Customer::firstOrCreate(['email' => 'qa-section06-'.$engine.'@qa.test'], [
        'name' => 'Pelanggan QA '.$engine,
        'password' => 'qa-password',
        'is_active' => true,
    ]);
}

$source = Product::where('slug', $argv[2] ?? 'qa-storefront-verified-1797672081946')->firstOrFail();
$product = Product::firstOrCreate(['slug' => 'qa-section06-stock'], [
    'name' => 'QA Mobile Stock',
    'category_id' => $source->category_id,
    'brand_id' => $source->brand_id,
    'status' => 'active',
    'description' => 'Isolated QA stock-change fixture.',
]);
$variant = $product->variants()->firstOrCreate(['sku' => $sku], [
    'size' => '42',
    'color' => 'Hitam',
    'price' => 123000,
    'compare_at_price' => 150000,
    'is_active' => true,
]);
$variant->inventory()->updateOrCreate([], ['quantity_on_hand' => 6]);
if ($source->primary_image) {
    $product->images()->firstOrCreate(['path' => $source->primary_image], [
        'is_primary' => true,
        'is_active' => true,
    ]);
}

$paid = Order::where('order_number', 'QA-SECTION01-PAID')->firstOrFail();
$noShipment = Order::firstOrCreate(['order_number' => 'QA-SECTION06-PAID-NO-RESI'], [
    ...$paid->only(['recipient_name', 'recipient_phone', 'address', 'province', 'city', 'district', 'postal_code', 'subtotal', 'discount_total', 'shipping_cost', 'grand_total', 'shipping_service', 'placed_at']),
    'access_token' => hash('sha256', 'section-six-qa-paid-no-resi'),
    'order_status' => 'processing',
    'payment_status' => 'paid',
]);
foreach ($paid->items as $item) {
    $noShipment->items()->firstOrCreate(['sku' => $item->sku], $item->only([
        'product_variant_id', 'product_name', 'variant_size', 'variant_color', 'quantity', 'unit_price', 'line_total',
    ]));
}
$noShipment->payments()->firstOrCreate(['method' => 'mock'], [
    'provider' => 'mock', 'status' => 'paid', 'amount' => $noShipment->grand_total, 'currency' => 'IDR',
]);
$noShipment->histories()->firstOrCreate(['to_status' => 'processing'], ['note' => 'Isolated QA fixture.']);
foreach (['chromium', 'firefox', 'webkit', 'services-chromium', 'services-firefox', 'services-webkit'] as $engine) {
    $customer = Customer::where('email', 'qa-section06-'.$engine.'@qa.test')->firstOrFail();
    foreach (['processing', 'completed'] as $state) {
        $number = 'QA-MOBILE-'.strtoupper($engine).'-'.strtoupper($state);
        $order = Order::firstOrCreate(['order_number' => $number], [
            ...$paid->only(['recipient_name', 'recipient_phone', 'address', 'province', 'city', 'district', 'postal_code', 'subtotal', 'discount_total', 'shipping_cost', 'grand_total', 'shipping_service', 'placed_at']),
            'customer_id' => $customer->id,
            'order_status' => $state,
            'payment_status' => 'paid',
            'access_token' => hash('sha256', $number),
        ]);
        foreach ($paid->items as $item) {
            $order->items()->firstOrCreate(['sku' => $item->sku], $item->only([
                'product_variant_id', 'product_name', 'variant_size', 'variant_color', 'quantity', 'unit_price', 'line_total',
            ]));
        }
        $order->payments()->firstOrCreate(['method' => 'mock'], [
            'provider' => 'mock', 'status' => 'paid', 'amount' => $order->grand_total, 'currency' => 'IDR',
        ]);
        $order->histories()->firstOrCreate(['to_status' => $state], ['note' => 'Isolated QA fixture.']);
    }
}
echo "Section 06–11 QA customer, stock and paid-order fixtures prepared.\n";
