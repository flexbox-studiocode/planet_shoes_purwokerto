<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Backfill official Planet Shoes Purwokerto & Purbalingga origin
     * coordinates, branch codes, and addresses ONLY where missing or invalid.
     *
     * Idempotent & additive: never truncates, never overwrites existing phone,
     * WhatsApp, opening hours, or valid admin-saved coordinates.
     */
    public function up(): void
    {
        if (! Schema::hasTable('branches')) {
            return;
        }

        $official = [
            'purwokerto' => [
                'code' => 'PUR',
                'address' => 'Glempang, Purwokerto Lor, Kec. Purwokerto Timur, Kabupaten Banyumas, Jawa Tengah 53114',
                'latitude' => -7.416791134734331,
                'longitude' => 109.24327861071106,
            ],
            'purbalingga' => [
                'code' => 'PBG',
                'address' => 'Jl. Jend. Sudirman No.162, Purbalingga Wetan, Kec. Purbalingga, Kabupaten Purbalingga, Jawa Tengah 53317',
                'latitude' => -7.390294135230141,
                'longitude' => 109.36816395089798,
            ],
        ];

        $hasCode = Schema::hasColumn('branches', 'code');
        $hasLat = Schema::hasColumn('branches', 'latitude');
        $hasLng = Schema::hasColumn('branches', 'longitude');
        $hasInstant = Schema::hasColumn('branches', 'instant_delivery_enabled');

        foreach ($official as $slug => $defaults) {
            $branch = DB::table('branches')->where('slug', $slug)->first();
            if (! $branch) {
                continue;
            }

            $updates = [];

            if ($hasCode && (empty($branch->code) || trim((string) $branch->code) === '')) {
                $updates['code'] = $defaults['code'];
            }

            if (empty($branch->address) || trim((string) $branch->address) === '') {
                $updates['address'] = $defaults['address'];
            }

            if ($hasLat && $hasLng) {
                $lat = is_numeric($branch->latitude) ? (float) $branch->latitude : null;
                $lng = is_numeric($branch->longitude) ? (float) $branch->longitude : null;
                $valid = $lat !== null
                    && $lng !== null
                    && $lat >= -90.0 && $lat <= 90.0
                    && $lng >= -180.0 && $lng <= 180.0
                    && ! ($lat === 0.0 && $lng === 0.0);

                if (! $valid) {
                    $updates['latitude'] = $defaults['latitude'];
                    $updates['longitude'] = $defaults['longitude'];
                }
            }

            if ($slug === 'purbalingga' && $hasInstant && (bool) $branch->instant_delivery_enabled) {
                $updates['instant_delivery_enabled'] = false;
            }

            if ($updates !== []) {
                $updates['updated_at'] = now();
                DB::table('branches')->where('id', $branch->id)->update($updates);
            }
        }
    }

    public function down(): void
    {
        // Intentional no-op: never erase verified branch origin coordinates on rollback.
    }
};
