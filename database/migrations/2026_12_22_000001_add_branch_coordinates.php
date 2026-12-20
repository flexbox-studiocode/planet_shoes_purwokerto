<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->decimal('latitude', 10, 8)->nullable()->after('opening_hours');
            $table->decimal('longitude', 11, 8)->nullable()->after('latitude');
            $table->boolean('instant_delivery_enabled')->default(false)->after('longitude');
            $table->integer('instant_delivery_radius_km')->default(15)->after('instant_delivery_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'instant_delivery_enabled', 'instant_delivery_radius_km']);
        });
    }
};
