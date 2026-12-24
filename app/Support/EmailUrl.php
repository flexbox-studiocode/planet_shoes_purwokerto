<?php

namespace App\Support;

/**
 * Membantu menghasilkan URL email yang aman dan valid.
 *
 * - route(): menghasilkan URL absolut dari config('app.url') + named route path.
 * - external(): mengvalidasi tautan eksternal; hanya host yang terdaftar di
 *   config('services.email_links.allowed_external_hosts') yang diterima.
 *   Semua host lain digantikan dengan string kosong untuk mencegah leak URL
 *   user-supplied atau domain tidak dikenal.
 */
class EmailUrl
{
    public static function route(string $name, array $parameters = []): string
    {
        $base = rtrim((string) config('app.url'), '/');
        $path = route($name, $parameters, false);
        if ($base === '') {
            return $path;
        }

        return $base.'/'.ltrim($path, '/');
    }

    public static function external(?string $url, ?array $allowedHosts = null): ?string
    {
        if (! $url) {
            return null;
        }
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        // Ambil host dari URL
        $parsed = parse_url($url);
        if (! isset($parsed['host'])) {
            return null;
        }
        $host = $parsed['host'];
        // Pastikan https (atau http untuk localhost)
        $scheme = $parsed['scheme'] ?? 'https';
        if ($scheme !== 'https' && ! str_contains($host, 'localhost') && ! str_contains($host, '127.0.0.1')) {
            return null;
        }
        // Default allowed hosts dari config
        $configHosts = config('services.email_links.allowed_external_hosts', []);
        $allowed = $allowedHosts ?? $configHosts;
        // Cek pengecocokan: host harus berakhir sama persis atau mencakup subdomain
        foreach ($allowed as $allowedHost) {
            // Cocok jika sama persis atau host berakhir dengan .allowedHost
            if ($host === $allowedHost || (str_ends_with($host, '.'.$allowedHost))) {
                return $url;
            }
        }

        // Tidak cocok → hapus (return string kosong / null)
        return null;
    }
}
