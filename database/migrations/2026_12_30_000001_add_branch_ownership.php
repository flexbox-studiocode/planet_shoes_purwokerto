<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-branch core: add branch ownership to the operational tables.
 *
 * Additive only. Every column is nullable so existing rows survive the
 * migration and can be classified by the data-audit command before being
 * assigned to a branch. Nothing is dropped and no existing index is removed.
 *
 * down() is defensive: each step checks information_schema before touching a
 * column / foreign key / index, so a partially-applied upgrade can always be
 * rolled back cleanly on MySQL.
 */
return new class extends Migration
{
    /** Tables that receive only a nullable branch_id FK. */
    private array $branchOnly = [
        'products',
        'product_variants',
        'inventories',
        'inventory_movements',
        'payments',
        'events',
        'complaints',
        'banners',
    ];

    public function up(): void
    {
        // ---- Branches: code --------------------------------------------
        Schema::table('branches', function (Blueprint $table) {
            $table->string('code', 8)->nullable()->after('slug');
        });

        foreach ($this->branchOnly as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->foreignId('branch_id')->nullable()->after('id')->constrained('branches')->nullOnDelete();
            });
        }

        // ---- Carts (one cart per branch per identity) --------------------
        Schema::table('carts', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('id')->constrained('branches')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->after('branch_id')->constrained('customers')->nullOnDelete();
        });

        // ---- Promotions / vouchers ---------------------------------------
        Schema::table('promotions', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('id')->constrained('branches')->nullOnDelete();
            $table->boolean('applies_to_all_branches')->default(false)->after('branch_id');
        });

        // ---- Orders ------------------------------------------------------
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('customer_id')->constrained('branches')->nullOnDelete();
            $table->string('branch_code', 8)->nullable()->after('order_number');
        });

        // ---- Shipments: origin snapshot tied to the branch ---------------
        Schema::table('shipments', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('order_id')->constrained('branches')->nullOnDelete();
            $table->json('origin_snapshot')->nullable()->after('branch_id');
        });
    }

    public function down(): void
    {
        $extra = [
            'shipments' => ['origin_snapshot'],
            'orders' => ['branch_code'],
            'promotions' => ['applies_to_all_branches'],
            'carts' => ['customer_id'],
        ];

        $tables = array_merge($this->branchOnly, ['carts', 'promotions', 'orders', 'shipments']);

        foreach ($tables as $table) {
            $this->dropBranchForeign($table);

            foreach ($extra[$table] ?? [] as $column) {
                $this->dropForeignForColumn($table, $column);
                $this->dropColumnIfExists($table, $column);
            }

            $this->dropColumnIfExists($table, 'branch_id');
        }

        $this->dropColumnIfExists('branches', 'code');
    }

    /**
     * Drop every foreign key on a specific column (and its supporting index)
     * so the column can be removed. Used for carts.customer_id etc.
     */
    private function dropForeignForColumn(string $table, string $column): void
    {
        if (! Schema::hasColumn($table, $column)) {
            return;
        }

        $constraints = DB::table('information_schema.key_column_usage')
            ->select('constraint_name as cname')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('column_name', $column)
            ->whereNotNull('referenced_table_name')
            ->get();

        foreach ($constraints as $row) {
            $name = $row->cname ?? null;
            if ($name) {
                DB::statement(sprintf('ALTER TABLE `%s` DROP FOREIGN KEY `%s`', $table, $name));
            }
        }

        $indexes = DB::table('information_schema.statistics')
            ->select('index_name as iname')
            ->distinct()
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('column_name', $column)
            ->pluck('iname')
            ->all();

        foreach ($indexes as $name) {
            if (strtoupper($name) === 'PRIMARY') {
                continue;
            }
            DB::statement(sprintf('ALTER TABLE `%s` DROP INDEX `%s`', $table, $name));
        }
    }

    /**
     * Drop the branch_id foreign key on a table if it exists, then any index
     * MySQL created for it. MySQL names the FK {table}_branch_id_foreign and
     * auto-creates an index of the same name.
     */
    private function dropBranchForeign(string $table): void
    {
        if (! Schema::hasColumn($table, 'branch_id')) {
            return;
        }

        $constraints = DB::table('information_schema.key_column_usage')
            ->select('constraint_name as cname')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('column_name', 'branch_id')
            ->whereNotNull('referenced_table_name')
            ->get();

        foreach ($constraints as $row) {
            $name = $row->cname ?? null;
            if ($name) {
                DB::statement(sprintf('ALTER TABLE `%s` DROP FOREIGN KEY `%s`', $table, $name));
            }
        }

        // Drop any remaining index that references branch_id so the column can
        // be removed without a "needed in a foreign key constraint" error.
        $indexes = DB::table('information_schema.statistics')
            ->select('index_name as iname')
            ->distinct()
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('column_name', 'branch_id')
            ->pluck('iname')
            ->all();

        foreach ($indexes as $name) {
            if (strtoupper($name) === 'PRIMARY') {
                continue;
            }

            DB::statement(sprintf('ALTER TABLE `%s` DROP INDEX `%s`', $table, $name));
        }
    }

    private function dropColumnIfExists(string $table, string $column): void
    {
        if (Schema::hasColumn($table, $column)) {
            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->dropColumn($column);
            });
        }
    }
};
