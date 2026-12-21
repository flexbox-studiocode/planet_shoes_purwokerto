<?php

namespace App\Services;

class AssetManifest
{
    private static ?array $cache = null;

    private static ?int $mtime = null;

    /** @return array<string, string> */
    public function all(): array
    {
        $dir = public_path('assets');
        $mtime = @filemtime($dir) ?: 0;

        if (self::$cache !== null && self::$mtime === $mtime) {
            return self::$cache;
        }

        $assets = [];
        foreach (glob($dir.'/*') ?: [] as $path) {
            if (is_file($path) && preg_match('/\.(?:png|jpe?g|webp|avif|gif|svg)$/i', basename($path))) {
                $assets[basename($path)] = config('app.asset_url') ? asset('assets/'.basename($path)) : '/assets/'.basename($path);
            }
        }

        self::$mtime = $mtime;

        return self::$cache = $assets;
    }
}
