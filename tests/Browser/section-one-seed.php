<?php

use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('testing') || DB::connection()->getDatabaseName() !== 'planet_shoes_browser_qa' || config('database.connections.mysql.port') !== '33316') {
    throw new RuntimeException('Use the isolated browser QA database on port 33316.');
}

$variant = ProductVariant::query()->whereHas('product', fn ($query) => $query->where('slug', 'contoh-sepatu-running-lite'))->firstOrFail();

foreach (['pending', 'paid', 'failed', 'expired'] as $state) {
    $order = Order::firstOrCreate(['order_number' => 'QA-SECTION01-'.strtoupper($state)], [
        'access_token' => hash('sha256', 'section-one-qa-'.$state),
        'recipient_name' => 'Penerima Uji',
        'recipient_phone' => '0800000000',
        'address' => 'Alamat Uji',
        'province' => 'Jawa Tengah',
        'city' => 'Banyumas',
        'district' => 'Purwokerto',
        'subtotal' => 100000,
        'discount_total' => 0,
        'shipping_cost' => 10000,
        'grand_total' => 110000,
        'order_status' => $state === 'paid' ? 'shipped' : 'pending_payment',
        'payment_status' => $state,
        'shipping_service' => 'Kurir QA [MOCK]',
        'placed_at' => now(),
    ]);
    $order->items()->firstOrCreate(['sku' => $variant->sku], [
        'product_variant_id' => $variant->id,
        'product_name' => $variant->product->name,
        'variant_size' => $variant->size,
        'quantity' => 1,
        'unit_price' => 100000,
        'line_total' => 100000,
    ]);
    $order->payments()->firstOrCreate(['method' => 'mock'], [
        'provider' => 'mock',
        'amount' => 110000,
        'currency' => 'IDR',
        'status' => $state,
        'instructions' => 'Instruksi fixture untuk pengujian visual lokal.',
        'expires_at' => $state === 'expired' ? now()->subHour() : now()->addHour(),
    ]);
    $order->histories()->firstOrCreate(['to_status' => $order->order_status->value], ['note' => 'Fixture pengujian browser lokal.']);
    if ($state === 'paid') {
        $order->shipment()->firstOrCreate([], ['provider' => 'QA', 'service' => 'Reguler QA', 'tracking_number' => 'QA-SECTION01-RESI', 'shipped_at' => now()]);
    }
}
echo 'Section 01 QA fixtures prepared in '.DB::connection()->getDatabaseName().PHP_EOL;
