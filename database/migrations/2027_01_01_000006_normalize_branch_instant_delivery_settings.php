<?php

use App\Models\Branch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PURWOKERTO_LAT = -7.416791134734331;

    private const PURWOKERTO_LNG = 109.24327861071106;

    public function up(): void
    {
        if (! Schema::hasTable('branches')) {
            return;
        }

        // Enforce Purbalingga instant delivery strictly disabled.
        DB::table('branches')
            ->where('slug', Branch::PURBALINGGA)
            ->update([
                'instant_delivery_enabled' => false,
                'instant_config_version' => DB::raw('COALESCE(instant_config_version, 1) + 1'),
                'updated_at' => now(),
            ]);

        // Normalize Purwokerto official origin + default operational hours only when unconfigured (NULL),
        // preserving any hours or toggle state already set by an admin.
        $purwokerto = DB::table('branches')->where('slug', Branch::PURWOKERTO)->first();
        if (! $purwokerto) {
            return;
        }

        $updates = [
            'latitude' => self::PURWOKERTO_LAT,
            'longitude' => self::PURWOKERTO_LNG,
            'instant_config_version' => ((int) ($purwokerto->instant_config_version ?? 1)) + 1,
            'updated_at' => now(),
        ];

        if (! $purwokerto->instant_delivery_radius_km || (int) $purwokerto->instant_delivery_radius_km <= 0) {
            $updates['instant_delivery_radius_km'] = 15;
        }
        if (empty($purwokerto->instant_open_time)) {
            $updates['instant_open_time'] = '09:00';
        }
        if (empty($purwokerto->instant_close_time)) {
            $updates['instant_close_time'] = '21:00';
        }
        if (empty($purwokerto->instant_cutoff_time)) {
            $updates['instant_cutoff_time'] = '20:00';
        }
        if (empty($purwokerto->instant_eta_text)) {
            $updates['instant_eta_text'] = 'Estimasi 1–3 jam pada jam operasional toko';
        }

        DB::table('branches')->where('id', $purwokerto->id)->update($updates);
    }

    public function down(): void
    {
        // Data normalization migration: keep branch operational data intact on rollback.
    }
};
