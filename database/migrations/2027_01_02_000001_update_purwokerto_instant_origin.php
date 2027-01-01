<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('branches')->where('slug', 'purwokerto')->update([
            'latitude' => -7.41683976,
            'longitude' => 109.24276048,
            'instant_config_version' => DB::raw('COALESCE(instant_config_version, 1) + 1'),
            'updated_at' => now(),
        ]);

        DB::table('branches')->where('slug', 'purwokerto')->where('instant_delivery_radius_km', '>', 15)
            ->update(['instant_delivery_radius_km' => 15]);
    }

    public function down(): void
    {
        // Keep the corrected store coordinates and operational settings on rollback.
    }
};
