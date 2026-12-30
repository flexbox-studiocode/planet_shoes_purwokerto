<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Product image integrity audit (Milestone 3).
 *
 * Cross-checks the product_images table against the files actually on the
 * public storage disk and reports, per row:
 *   - MISSING  : DB row references a file that does not exist
 *   - INVALID  : file exists but is not a readable raster image
 *   - OK       : file exists and decodes
 *
 * Also reports active public products without any active image (they render
 * the placeholder on the storefront) and orphan files on disk that no row
 * references. This command NEVER deletes or modifies anything.
 */
class ProductImageReport extends Command
{
    protected $signature = 'products:image-report {--fix-orphans : (not implemented; report only)}';

    protected $description = 'Audit product images: DB rows vs files on the public disk (read-only)';

    public function handle(): int
    {
        $disk = Storage::disk('public');

        $rows = ProductImage::query()->get();
        $missing = $invalid = 0;

        $this->info('Product image rows: '.$rows->count());
        foreach ($rows as $image) {
            if (! $disk->exists($image->path)) {
                $this->warn("  MISSING  #{$image->id} product={$image->product_id} {$image->path}");
                $missing++;

                continue;
            }
            $info = @getimagesize($disk->path($image->path));
            if ($info === false) {
                $this->warn("  INVALID  #{$image->id} product={$image->product_id} {$image->path}");
                $invalid++;
            }
        }

        $noImage = Product::query()
            ->public()
            ->whereDoesntHave('images', fn ($query) => $query->where('is_active', true))
            ->pluck('name');
        $this->info('Active public products without an image: '.$noImage->count());
        foreach ($noImage as $name) {
            $this->line("  NO-IMAGE {$name}");
        }

        $referenced = $rows->pluck('path')->flip();
        $orphans = collect($disk->files('products'))
            ->reject(fn (string $path) => $referenced->has($path));
        $this->info('Orphan files in storage/app/public/products: '.$orphans->count());
        foreach ($orphans as $path) {
            $this->line("  ORPHAN {$path}");
        }

        if ($missing > 0 || $invalid > 0) {
            $this->error("Found {$missing} missing and {$invalid} invalid image(s).");

            return self::FAILURE;
        }

        $this->info('All product image rows resolve to readable files.');

        return self::SUCCESS;
    }
}
