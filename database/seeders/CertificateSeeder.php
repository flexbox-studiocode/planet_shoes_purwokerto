<?php

namespace Database\Seeders;

use App\Models\Certificate;
use Illuminate\Database\Seeder;

class CertificateSeeder extends Seeder
{
    public function run(): void
    {
        $path = resource_path('data/certificates.json');
        if (! is_file($path)) {
            return;
        }

        $items = json_decode((string) file_get_contents($path), true);
        if (! is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if (! is_array($item) || empty($item['slug'])) {
                continue;
            }

            Certificate::query()->updateOrCreate(
                ['slug' => (string) $item['slug']],
                [
                    'name' => (string) ($item['name'] ?? ''),
                    'issuer' => (string) ($item['issuer'] ?? ''),
                    'year' => (string) ($item['year'] ?? ''),
                    'type' => (string) ($item['type'] ?? 'Sertifikat'),
                    'description' => (string) ($item['description'] ?? ''),
                    'image_path' => $item['image_path'] ?? null,
                    'sort_order' => (int) ($item['sort_order'] ?? 0),
                    'is_active' => (bool) ($item['is_active'] ?? true),
                ],
            );
        }
    }
}
