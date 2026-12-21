<?php

namespace Database\Seeders;

use App\Services\Regions\RegionImporter;
use Illuminate\Database\Seeder;

/**
 * Idempotent Indonesian administrative region seeder.
 *
 * The dataset (database/data/regions/*.csv) is sourced from
 * Kepmendagri 300.2.2-2138 & cahyadsn/wilayah (MIT) — see
 * database/data/regions/README.md for details.
 *
 * This seeder reuses the RegionImporter which upserts by `code`
 * (the official Kemendagri region code), so running it again never
 * duplicates rows and never touches customer_addresses or any data
 * that references the region tables. Existing rows are only updated
 * in place (name/parent) so foreign keys stay valid.
 */
class IndonesiaRegionSeeder extends Seeder
{
    public function run(): void
    {
        $counts = app(RegionImporter::class)->import();

        $this->command?->info(sprintf(
            'Region seeder: %d provinces, %d regencies, %d districts, %d villages.',
            $counts['provinces'],
            $counts['regencies'],
            $counts['districts'],
            $counts['villages'],
        ));
    }
}
