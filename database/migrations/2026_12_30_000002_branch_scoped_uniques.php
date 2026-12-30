<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Branch-scoped uniqueness + admin branch assignment.
 *
 * The original schema had global UNIQUE on products.slug, product_variants.sku
 * and promotions.code. With per-branch catalogs the same slug/SKU/code must be
 * allowed to exist independently in both branches, so the global unique is
 * swapped for a (branch_id, …) composite unique.
 *
 * MySQL will not drop an index that backs a foreign key. Since branch_id is
 * the leading column of each composite unique, MySQL reuses that index for
 * the FK. down() therefore drops the FK, drops the composite unique, drops the
 * branch_id column (via migration 000001's safe helper logic inline), and
 * restores the original global unique — all guarded by information_schema so
 * a partially-applied state can always be rolled back.
 */
return new class extends Migration
{
    /** @var array<int, array{table: string, old_unique: string, old_columns: array<int, string>, columns: array<int, string>, name: string}> */
    private array $scoped = [
        ['table' => 'products', 'old_unique' => 'products_slug_unique', 'old_columns' => ['slug'], 'columns' => ['branch_id', 'slug'], 'name' => 'products_branch_slug_unique'],
        ['table' => 'product_variants', 'old_unique' => 'product_variants_sku_unique', 'old_columns' => ['sku'], 'columns' => ['branch_id', 'sku'], 'name' => 'product_variants_branch_sku_unique'],
        ['table' => 'promotions', 'old_unique' => 'promotions_code_unique', 'old_columns' => ['code'], 'columns' => ['branch_id', 'code'], 'name' => 'promotions_branch_code_unique'],
    ];

    public function up(): void
    {
        foreach ($this->scoped as $spec) {
            $this->dropIndexIfExists($spec['table'], $spec['old_unique']);

            Schema::table($spec['table'], function (Blueprint $table) use ($spec) {
                $table->unique($spec['columns'], $spec['name']);
            });
        }

        // Admin branch assignment: null = super admin (all branches).
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('role')->constrained('branches')->nullOnDelete();
        });

        // Cart identity: a guest keeps ONE token but may hold a separate cart
        // per branch, so carts.token can no longer be globally unique. The
        // uniqueness guarantee moves to (branch_id, token).
        Schema::table('carts', function (Blueprint $table) {
            $table->dropUnique('carts_token_unique');
            $table->unique(['branch_id', 'token'], 'carts_branch_token_unique');
        });
    }

    public function down(): void
    {
        // 0. carts.branch_id carries a FK from 000001; MySQL will refuse to
        // drop carts_branch_token_unique while that FK borrows the index.
        $this->dropBranchForeignKeys('carts');

        // 1. Restore the original global unique on carts.token.
        $this->dropIndexIfExists('carts', 'carts_branch_token_unique');
        $this->dropIndexIfExists('carts', 'carts_branch_token_index');

        if (! $this->indexExists('carts', 'carts_token_unique')) {
            Schema::table('carts', function (Blueprint $table) {
                $table->unique('token', 'carts_token_unique');
            });
        }

        // 2. Drop users.branch_id (FK + column).
        $this->dropBranchColumn('users');

        // 3. Restore the original global uniques.
        foreach ($this->scoped as $spec) {
            $this->dropBranchForeignKeys($spec['table']);

            $this->dropIndexIfExists($spec['table'], $spec['name']);

            $this->dropIndexIfExists($spec['table'], $spec['old_unique']);

            // Re-add the original global unique only when the column exists.
            if (Schema::hasColumn($spec['table'], $spec['old_columns'][0])) {
                Schema::table($spec['table'], function (Blueprint $table) use ($spec) {
                    $table->unique($spec['old_columns'], $spec['old_unique']);
                });
            }
        }
    }

    /**
     * Drop the branch_id foreign key(s) and any index on which it leads,
     * then drop the column. Safe if the column is already gone.
     */
    private function dropBranchColumn(string $table): void
    {
        if (! Schema::hasColumn($table, 'branch_id')) {
            return;
        }

        $this->dropBranchForeignKeys($table);

        if (DB::getDriverName() === 'sqlite') {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('branch_id'));

            return;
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

        foreach ($indexes as $idxName) {
            if (strtoupper($idxName) === 'PRIMARY') {
                continue;
            }

            DB::statement(sprintf('ALTER TABLE `%s` DROP INDEX `%s`', $table, $idxName));
        }

        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->dropColumn('branch_id');
        });
    }

    /**
     * Drop all foreign keys on branch_id and their index attachments,
     * using information_schema to fetch the real constraint names.
     * Uses array-style access to avoid object-to-string coercion bugs.
     */
    private function dropBranchForeignKeys(string $table): void
    {
        if (! Schema::hasColumn($table, 'branch_id')) {
            return;
        }

        if (DB::getDriverName() === 'sqlite') {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropForeign(['branch_id']));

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
    }

    private function indexExists(string $table, string $index): bool
    {
        if (DB::getDriverName() === 'sqlite') {
            return Schema::hasIndex($table, $index);
        }

        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $index)
            ->exists();
    }

    private function dropIndexIfExists(string $table, string $index): void
    {
        if (! $this->indexExists($table, $index)) {
            return;
        }

        if (DB::getDriverName() === 'sqlite') {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($index));

            return;
        }

        DB::statement(sprintf('ALTER TABLE `%s` DROP INDEX `%s`', $table, $index));
    }
};
