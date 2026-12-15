<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;

/**
 * Two stores only. Address, phone, opening hours, Maps URL and coordinates stay
 * empty until the client confirms them (BLOCKER-BRANCH-01). Fill SEO_BRANCH_* in
 * .env once verified and re-run this seeder.
 */
class BranchSeeder extends Seeder
{
    public function run(): void
    {
        $branches = [
            [
                'slug' => 'purwokerto',
                'name' => 'Planet Shoes Purwokerto',
                'phone' => env('BRANCH_PURWOKERTO_PHONE'),
                'whatsapp' => env('BRANCH_PURWOKERTO_WHATSAPP'),
                'address' => env('SEO_BRANCH_PURWOKERTO_STREET'),
                'opening_hours' => env('SEO_BRANCH_PURWOKERTO_HOURS'),
                'google_maps_url' => env('SEO_BRANCH_PURWOKERTO_MAPS_URL'),
                'sort_order' => 1,
            ],
            [
                'slug' => 'purbalingga',
                'name' => 'Planet Shoes Purbalingga',
                'phone' => env('BRANCH_PURBALINGGA_PHONE'),
                'whatsapp' => env('BRANCH_PURBALINGGA_WHATSAPP'),
                'address' => env('SEO_BRANCH_PURBALINGGA_STREET'),
                'opening_hours' => env('SEO_BRANCH_PURBALINGGA_HOURS'),
                'google_maps_url' => env('SEO_BRANCH_PURBALINGGA_MAPS_URL'),
                'sort_order' => 2,
            ],
        ];

        foreach ($branches as $branch) {
            Branch::query()->updateOrCreate(['slug' => $branch['slug']], $branch + ['is_active' => true]);
        }
    }
}
