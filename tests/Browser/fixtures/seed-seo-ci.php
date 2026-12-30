<?php

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Storage;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing')
    || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1'
    || config('database.connections.mysql.database') !== 'planet_shoes_testing') {
    throw new RuntimeException('Seed only the isolated MySQL test database.');
}

$category = Category::where('slug', 'sepatu-running')->firstOrFail();
$brand = Brand::where('name', 'Nike')->firstOrFail();
foreach (['purwokerto', 'purbalingga'] as $slug) {
    $branch = Branch::where('slug', $slug)->firstOrFail();
    $product = Product::updateOrCreate(['slug' => 'seo-ci-'.$slug], [
        'name' => 'Sepatu Fixture '.ucfirst($slug),
        'description' => 'Produk sintetis untuk menguji metadata di '.ucfirst($slug).'.',
        'category_id' => $category->id,
        'brand_id' => $brand->id,
        'branch_id' => $branch->id,
        'status' => 'active',
    ]);
    $variant = $product->variants()->updateOrCreate(['sku' => 'SEO-CI-'.$slug], [
        'branch_id' => $branch->id,
        'size' => '42',
        'color' => 'Hitam',
        'price' => 425000,
        'is_active' => true,
    ]);
    $variant->inventory()->updateOrCreate([], ['quantity_on_hand' => 5]);

    $image = imagecreatetruecolor(640, 640);
    imagefill($image, 0, 0, imagecolorallocate($image, 55, 56, 58));
    ob_start();
    imagejpeg($image);
    $imagePath = 'products/seo-ci-'.$slug.'.jpg';
    Storage::disk('public')->put($imagePath, ob_get_clean());
    $product->images()->updateOrCreate(['path' => $imagePath], [
        'alt' => 'Foto samping sepatu fixture '.ucfirst($slug),
        'is_primary' => true,
        'is_active' => true,
        'sort_order' => 1,
    ]);
}
