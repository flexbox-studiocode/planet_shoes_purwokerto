<?php

use App\Services\Account\CustomerAccountDeletionService;
use App\Services\Regions\RegionImporter;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('regions:import {--path= : Optional directory containing the region CSV files}', function (RegionImporter $importer) {
    $counts = $importer->import($this->option('path') ?: null);
    $this->info(sprintf(
        'Imported %d provinces, %d regencies, %d districts, %d villages.',
        $counts['provinces'],
        $counts['regencies'],
        $counts['districts'],
        $counts['villages'],
    ));
})->purpose('Import Indonesian administrative region data into the local database');

Artisan::command('account:purge-deleted', function (CustomerAccountDeletionService $deletion) {
    $count = $deletion->purgeExpired();
    $this->info("Purged {$count} deleted customer account(s) past retention window.");
})->purpose('Hapus permanen akun pelanggan anonim yang sudah melewati masa retensi');

Schedule::command('account:purge-deleted')->dailyAt('02:30');
Schedule::command('payments:process-lifecycle')->everyFifteenMinutes()->withoutOverlapping();
