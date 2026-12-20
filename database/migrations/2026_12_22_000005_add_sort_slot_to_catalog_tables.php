<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['categories', 'brands', 'banners', 'events'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedInteger('sort_slot')->nullable()->after('sort_order');
                $table->unique('sort_slot');
            });
        }

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->default(0)->after('meta_description');
            $table->unsignedInteger('sort_slot')->nullable()->after('sort_order');
            $table->unique('sort_slot');
        });

        $this->backfillSortSlots('categories', 'is_active');
        $this->backfillSortSlots('brands', 'is_active');
        $this->backfillSortSlots('products', 'status', 'active');
        $this->backfillSortSlots('banners', 'is_active');
        $this->backfillSortSlots('events', 'is_active');
    }

    protected function backfillSortSlots(string $table, string $activeColumn, ?string $activeValue = null): void
    {
        $activeRows = DB::table($table)
            ->when($activeValue === null, fn ($q) => $q->where($activeColumn, true))
            ->when($activeValue !== null, fn ($q) => $q->where($activeColumn, $activeValue))
            ->when($table !== 'products', fn ($q) => $q->orderBy('sort_order'))
            ->orderBy('id')
            ->get(['id']);

        $slot = 1;
        foreach ($activeRows as $row) {
            DB::table($table)->where('id', $row->id)->update(['sort_slot' => $slot]);
            $slot++;
        }
    }

    public function down(): void
    {
        foreach (['categories', 'brands', 'banners', 'events'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropUnique(['sort_slot']);
                $table->dropColumn('sort_slot');
            });
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['sort_slot']);
            $table->dropColumn(['sort_slot', 'sort_order']);
        });
    }
};
