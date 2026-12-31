<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AdminUserSeeder::class,
            BranchSeeder::class,
            PaymentMethodSeeder::class,
            CertificateSeeder::class,
            CatalogSeeder::class,
            SampleDataSeeder::class,
            IndonesiaRegionSeeder::class,
        ]);
    }
}
