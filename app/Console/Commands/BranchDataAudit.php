<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Branch data audit (read-only).
 *
 * The multi-branch migration adds a NULLABLE branch_id to every operational
 * table so existing rows survive. This command classifies those existing rows
 * so the team can decide, per row, which branch owns them — it NEVER deletes
 * or mutates anything and NEVER guesses a branch.
 *
 * Safe to run before and after the migration; tables without a branch_id
 * column are simply reported as "belum ada kolom branch_id".
 */
class BranchDataAudit extends Command
{
    protected $signature = 'branch:audit {--json : Output machine-readable JSON}';

    protected $description = 'Audit existing rows for branch ownership (read-only, no changes)';

    /** Operational tables that carry a branch_id after migration 000001/000002. */
    private const TABLES = [
        'products' => 'Produk',
        'product_variants' => 'Varian produk',
        'inventories' => 'Stok (inventories)',
        'inventory_movements' => 'Mutasi stok',
        'carts' => 'Keranjang',
        'promotions' => 'Promosi / voucher',
        'orders' => 'Pesanan',
        'payments' => 'Pembayaran',
        'shipments' => 'Pengiriman',
        'events' => 'Event',
        'complaints' => 'Pengaduan',
        'banners' => 'Banner',
        'users' => 'User admin',
    ];

    public function handle(): int
    {
        $rows = [];
        $branches = DB::table('branches')->orderBy('sort_order')->orderBy('id')->get(['id', 'code', 'slug', 'name']);

        foreach (self::TABLES as $table => $label) {
            $entry = [
                'table' => $table,
                'label' => $label,
                'has_branch_column' => false,
                'total' => 0,
                'assigned' => 0,
                'unassigned' => 0,
                'per_branch' => [],
            ];

            if (! DB::getSchemaBuilder()->hasColumn($table, 'branch_id')) {
                $rows[] = $entry;

                continue;
            }

            $entry['has_branch_column'] = true;
            $entry['total'] = DB::table($table)->count();
            $entry['assigned'] = DB::table($table)->whereNotNull('branch_id')->count();
            $entry['unassigned'] = DB::table($table)->whereNull('branch_id')->count();

            foreach ($branches as $branch) {
                $entry['per_branch'][$branch->slug] = DB::table($table)->where('branch_id', $branch->id)->count();
            }

            $rows[] = $entry;
        }

        if ($this->option('json')) {
            $this->line(json_encode([
                'branches' => $branches->map(fn ($b) => [
                    'id' => $b->id,
                    'code' => $b->code,
                    'slug' => $b->slug,
                    'name' => $b->name,
                ])->all(),
                'tables' => $rows,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->info('Audit kepemilikan cabang (hanya membaca, tidak mengubah data).');
        $this->line('Cabang: '.($branches->isEmpty()
            ? 'belum ada data cabang (jalankan BranchSeeder)'
            : $branches->map(fn ($b) => ($b->code ?: '-').' '.$b->slug)->implode(', ')));

        $table = [];
        foreach ($rows as $row) {
            if (! $row['has_branch_column']) {
                $table[] = [$row['label'], '-', '-', '-', 'belum ada kolom branch_id'];

                continue;
            }

            $perBranch = collect($row['per_branch'])
                ->map(fn ($count, $slug) => $slug.':'.$count)
                ->implode(' ');

            $table[] = [
                $row['label'],
                $row['total'],
                $row['assigned'],
                $row['unassigned'],
                $perBranch ?: '-',
            ];
        }

        $this->table(
            ['Tabel', 'Total', 'Sudah ada cabang', 'Belum ada cabang', 'Per cabang'],
            $table,
        );

        $unassignedTotal = collect($rows)->sum('unassigned');
        $this->line('');
        $this->line($unassignedTotal === 0
            ? 'Semua baris operasional sudah memiliki cabang.'
            : "Terdapat {$unassignedTotal} baris tanpa cabang. Command ini TIDAK mengubah data — putuskan pemetaan cabang secara manual (jangan berasumsi semua data lama milik Purwokerto).");

        return self::SUCCESS;
    }
}
