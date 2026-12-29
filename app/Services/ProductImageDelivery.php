<?php

namespace App\Services;

use App\Models\ProductImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Non-destructive, content-versioned storefront image derivatives. */
class ProductImageDelivery
{
    public const WIDTHS = [160, 320, 640, 1200];

    public const CARD_SIZES = '(max-width: 760px) 45vw, 248px';

    public const DETAIL_SIZES = '(max-width: 760px) calc(100vw - 40px), (max-width: 1280px) 50vw, 640px';

    public function presentation(?ProductImage $image): ?array
    {
        if (! $image) {
            return null;
        }

        $original = $this->originalUrl($image);
        $source = $this->source($image);
        if ($source === null || ! function_exists('imagewebp')) {
            return ['src' => $original, 'thumbnail' => $original, 'original' => $original, 'srcset' => '', 'width' => $source['width'] ?? null, 'height' => $source['height'] ?? null];
        }

        $url = fn (int $width) => route('product.image', ['image' => $image->id, 'version' => $source['version'], 'width' => $width], false);
        $candidates = [];
        foreach (self::WIDTHS as $width) {
            $candidates[min($width, $source['width'])] ??= $url($width);
        }

        return [
            'src' => $url(640),
            'thumbnail' => $url(160),
            'original' => $original,
            'srcset' => implode(', ', array_map(fn ($candidate, $width) => "$candidate {$width}w", $candidates, array_keys($candidates))),
            'width' => $source['width'],
            'height' => $source['height'],
        ];
    }

    public function originalUrl(ProductImage $image): string
    {
        $path = $image->path;

        return Str::startsWith($path, ['https://', 'http://', '/']) ? $path : '/storage/'.ltrim($path, '/');
    }

    /** Resolve only genuine local product photographs, never arbitrary filesystem paths. */
    public function source(ProductImage $image): ?array
    {
        if (! $image->is_active || ! str_starts_with($image->path, 'products/')) {
            return null;
        }
        $root = realpath(Storage::disk('public')->path('products'));
        $file = realpath(Storage::disk('public')->path($image->path));
        if ($root === false || $file === false || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || ! is_file($file)) {
            return null;
        }
        $info = @getimagesize($file, $segments);
        if (! $info || ! in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) || $info[0] * $info[1] > 20000000) {
            return null;
        }
        $orientation = 1;
        if ($info['mime'] === 'image/jpeg' && isset($segments['APP1']) && str_starts_with($segments['APP1'], "Exif\0\0")) {
            if (! function_exists('exif_read_data')) {
                // A browser can still display the original with its orientation intact.
                return null;
            }
            $orientation = (int) (@exif_read_data($file)['Orientation'] ?? 1);
        }
        $rotated = in_array($orientation, [5, 6, 7, 8], true);
        // Source filenames are immutable uploads; stat and row revision also invalidate replacements.
        $version = substr(hash('sha256', implode('|', ['webp-v1', $image->id, $image->path, $image->updated_at, filesize($file), filemtime($file)])), 0, 24);

        return ['file' => $file, 'version' => $version, 'width' => $rotated ? $info[1] : $info[0], 'height' => $rotated ? $info[0] : $info[1], 'mime' => $info['mime'], 'orientation' => $orientation];
    }

    public function derivative(array $source, int $width): ?string
    {
        if (! function_exists('imagewebp') || ! in_array($width, self::WIDTHS, true)) {
            return null;
        }
        $directory = storage_path('app/private/product-image-derivatives');
        $path = $directory.DIRECTORY_SEPARATOR.$source['version'].'-'.$width.'.webp';
        if (is_file($path)) {
            return $path;
        }
        if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            return null;
        }

        $data = @file_get_contents($source['file']);
        if ($data === false) {
            return null;
        }
        $original = @imagecreatefromstring($data);
        if ($original === false) {
            return null;
        }
        if (in_array($source['orientation'], [2, 5, 7], true)) {
            imageflip($original, IMG_FLIP_HORIZONTAL);
        } elseif ($source['orientation'] === 4) {
            imageflip($original, IMG_FLIP_VERTICAL);
        }
        $angle = match ($source['orientation']) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };
        if ($angle !== 0) {
            $original = imagerotate($original, $angle, 0);
            if ($original === false) {
                return null;
            }
        }
        $targetWidth = min($source['width'], $width);
        $targetHeight = max(1, (int) round($source['height'] * $targetWidth / $source['width']));
        $resized = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($resized === false) {
            return null;
        }
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $original, 0, 0, 0, 0, $targetWidth, $targetHeight, $source['width'], $source['height']);

        $temporary = tempnam($directory, 'image-');
        if ($temporary === false) {
            return null;
        }
        try {
            if (! @imagewebp($resized, $temporary, 82) || filesize($temporary) === 0) {
                return null;
            }
            // Each request writes its own temporary file. A simultaneous request may finish first.
            if (! @rename($temporary, $path) && ! is_file($path)) {
                return null;
            }

            return $path;
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
