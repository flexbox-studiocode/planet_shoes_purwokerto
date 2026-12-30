<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table) {
            if (! Schema::hasColumn('customer_addresses', 'location_source')) {
                $table->string('location_source', 32)->nullable()->after('longitude');
            }
            if (! Schema::hasColumn('customer_addresses', 'location_accuracy_meters')) {
                $table->unsignedInteger('location_accuracy_meters')->nullable()->after('location_source');
            }
            if (! Schema::hasColumn('customer_addresses', 'location_confirmed_at')) {
                $table->timestamp('location_confirmed_at')->nullable()->after('location_accuracy_meters');
            }
        });
    }

    public function down(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table) {
            $drop = array_values(array_filter([
                Schema::hasColumn('customer_addresses', 'location_confirmed_at') ? 'location_confirmed_at' : null,
                Schema::hasColumn('customer_addresses', 'location_accuracy_meters') ? 'location_accuracy_meters' : null,
                Schema::hasColumn('customer_addresses', 'location_source') ? 'location_source' : null,
            ]));

            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
