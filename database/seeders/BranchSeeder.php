<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Services\Shipping\InstantDeliveryProvider;
use Illuminate\Database\Seeder;

/**
 * Official Planet Shoes branch master data.
 *
 * This is the single source of truth for branch identity, address,
 * coordinates, maps link, WhatsApp and opening hours. Addresses and
 * coordinates are the client-confirmed values; they are deliberately
 * hard-coded here (the seeder is code, not per-controller hard-coding) so
 * every surface reads them from the branches table.
 *
 * Environment overrides (BRANCH_PURWOKERTO_PHONE etc.) still apply when set.
 */
class BranchSeeder extends Seeder
{
    public const BRANCHES = [
        'purwokerto' => [
            'code' => 'PUR',
            'name' => 'Planet Shoes Purwokerto',
            'address' => 'Glempang, Purwokerto Lor, Kec. Purwokerto Timur, Kabupaten Banyumas, Jawa Tengah 53114',
            'latitude' => -7.416839764183315,
            'longitude' => 109.24276047527043,
            'google_maps_url' => 'https://maps.app.goo.gl/sxdBLd9Rt18hWR4Z8',
            'sort_order' => 1,
        ],
        'purbalingga' => [
            'code' => 'PBG',
            'name' => 'Planet Shoes Purbalingga',
            'address' => 'Jl. Jend. Sudirman No.162, Purbalingga Wetan, Kec. Purbalingga, Kabupaten Purbalingga, Jawa Tengah 53317',
            'latitude' => -7.390294135230141,
            'longitude' => 109.36816395089798,
            'google_maps_url' => 'https://maps.app.goo.gl/W7xuAe4ABowzvxXp6',
            'sort_order' => 2,
        ],
    ];

    public function run(): void
    {
        $instantEnabled = filter_var(env('SHIPPING_INSTANT_ENABLED', true), FILTER_VALIDATE_BOOL);
        $radiusKm = (int) env('SHIPPING_INSTANT_RADIUS_KM', 15);

        foreach (self::BRANCHES as $slug => $data) {
            $upper = strtoupper($slug);
            $isPurwokerto = $slug === Branch::PURWOKERTO;
            $existing = Branch::query()->where('slug', $slug)->first();

            $envPhone = env('BRANCH_'.$upper.'_PHONE');
            $envWhatsapp = env('BRANCH_'.$upper.'_WHATSAPP');
            $envHours = env('BRANCH_'.$upper.'_HOURS');

            $attributes = [
                'code' => $data['code'],
                'name' => $data['name'],
                'address' => $data['address'],
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'google_maps_url' => $existing?->google_maps_url ?: $data['google_maps_url'],
                'phone' => filled($envPhone) ? $envPhone : $existing?->phone,
                'whatsapp' => filled($envWhatsapp) ? $envWhatsapp : $existing?->whatsapp,
                'opening_hours' => filled($envHours) ? $envHours : ($existing?->opening_hours ?: 'Setiap hari 09.00 – 21.00 WIB'),
                // Instant Planet Shoes is strictly Purwokerto-only; Purbalingga is ALWAYS disabled.
                'instant_delivery_enabled' => $isPurwokerto
                    ? ($existing !== null ? (bool) $existing->instant_delivery_enabled : $instantEnabled)
                    : false,
                'instant_delivery_radius_km' => max(1, min(InstantDeliveryProvider::MAX_RADIUS_KM, $existing?->instant_delivery_radius_km ?: $radiusKm)),
                'instant_open_time' => $isPurwokerto ? ($existing?->instant_open_time ?: '09:00') : null,
                'instant_close_time' => $isPurwokerto ? ($existing?->instant_close_time ?: '21:00') : null,
                'instant_cutoff_time' => $isPurwokerto ? ($existing?->instant_cutoff_time ?: '20:00') : null,
                'instant_eta_text' => $isPurwokerto ? ($existing?->instant_eta_text ?: 'Estimasi 1–3 jam pada jam operasional toko') : null,
                'sort_order' => $data['sort_order'],
                'is_active' => $existing !== null ? (bool) $existing->is_active : true,
            ];

            Branch::query()->updateOrCreate(['slug' => $slug], $attributes);
        }
    }
}
