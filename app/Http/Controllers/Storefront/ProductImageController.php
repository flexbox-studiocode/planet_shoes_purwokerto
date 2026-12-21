<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\ProductImage;
use App\Services\ProductImageDelivery;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductImageController extends Controller
{
    public function __invoke(Request $request, int $image, string $version, int $width, ProductImageDelivery $delivery): BinaryFileResponse
    {
        abort_unless(in_array($width, ProductImageDelivery::WIDTHS, true), 404);
        $record = ProductImage::query()->where('is_active', true)
            ->whereHas('product', fn ($query) => $query->public())->findOrFail($image);
        $source = $delivery->source($record);
        abort_unless($source && hash_equals($source['version'], $version), 404);

        $derivative = $delivery->derivative($source, $width);
        $response = response()->file($derivative ?? $source['file'], [
            'Content-Type' => $derivative ? 'image/webp' : $source['mime'],
            'Cache-Control' => $derivative ? 'public, max-age=31536000, immutable' : 'public, max-age=3600',
        ]);
        $response->setEtag($version.'-'.$width.($derivative ? '-webp' : '-original'));
        $response->isNotModified($request);

        return $response;
    }
}
