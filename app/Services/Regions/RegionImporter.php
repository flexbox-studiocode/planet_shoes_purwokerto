<?php

namespace App\Services\Regions;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class RegionImporter
{
    public const CHUNK_SIZE = 1000;

    /**
     * Import all region CSVs from database/data/regions.
     *
     * @return array{provinces:int,regencies:int,districts:int,villages:int}
     */
    public function import(?string $directory = null): array
    {
        $dir = $directory ?? database_path('data/regions');
        $counts = [
            'provinces' => $this->importProvinces($dir.'/provinces.csv'),
            'regencies' => $this->importRegencies($dir.'/regencies.csv'),
            'districts' => $this->importDistricts($dir.'/districts.csv'),
            'villages' => $this->importVillages($dir.'/villages.csv'),
        ];

        return $counts;
    }

    private function importProvinces(string $path): int
    {
        $rows = [];
        foreach ($this->readCsv($path, ['id', 'name']) as $row) {
            $rows[] = [
                'code' => $row['id'],
                'name' => $this->clean($row['name']),
            ];
        }

        foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
            DB::table('provinces')->upsert($chunk, ['code'], ['name']);
        }

        return count($rows);
    }

    private function importRegencies(string $path): int
    {
        $provinceIds = DB::table('provinces')->pluck('id', 'code');
        $rows = [];
        foreach ($this->readCsv($path, ['id', 'province_id', 'name']) as $row) {
            $provinceId = $provinceIds[$row['province_id']] ?? null;
            if ($provinceId === null) {
                throw new RuntimeException("Regency {$row['id']} references unknown province {$row['province_id']}.");
            }
            $rows[] = [
                'province_id' => $provinceId,
                'code' => $row['id'],
                'name' => $this->clean($row['name']),
            ];
        }

        foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
            DB::table('regencies')->upsert($chunk, ['code'], ['province_id', 'name']);
        }

        return count($rows);
    }

    private function importDistricts(string $path): int
    {
        $regencyIds = DB::table('regencies')->pluck('id', 'code');
        $rows = [];
        foreach ($this->readCsv($path, ['id', 'regency_id', 'name']) as $row) {
            $regencyId = $regencyIds[$row['regency_id']] ?? null;
            if ($regencyId === null) {
                throw new RuntimeException("District {$row['id']} references unknown regency {$row['regency_id']}.");
            }
            $rows[] = [
                'regency_id' => $regencyId,
                'code' => $row['id'],
                'name' => $this->clean($row['name']),
            ];
        }

        foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
            DB::table('districts')->upsert($chunk, ['code'], ['regency_id', 'name']);
        }

        return count($rows);
    }

    private function importVillages(string $path): int
    {
        $districtIds = DB::table('districts')->pluck('id', 'code');
        $total = 0;
        $chunk = [];
        foreach ($this->readCsv($path, ['id', 'district_id', 'name', 'postal_code']) as $row) {
            $districtId = $districtIds[$row['district_id']] ?? null;
            if ($districtId === null) {
                throw new RuntimeException("Village {$row['id']} references unknown district {$row['district_id']}.");
            }
            $chunk[] = [
                'district_id' => $districtId,
                'code' => $row['id'],
                'name' => $this->clean($row['name']),
                'postal_code' => $row['postal_code'] !== '' ? $row['postal_code'] : null,
            ];
            $total++;
            if (count($chunk) >= self::CHUNK_SIZE) {
                DB::table('villages')->upsert($chunk, ['code'], ['district_id', 'name', 'postal_code']);
                $chunk = [];
            }
        }
        if ($chunk !== []) {
            DB::table('villages')->upsert($chunk, ['code'], ['district_id', 'name', 'postal_code']);
        }

        return $total;
    }

    /**
     * @param  array<int, string>  $expected
     * @return \Generator<int, array<string, string>>
     */
    private function readCsv(string $path, array $expected): \Generator
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("Region dataset file not found: {$path}");
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Unable to open region dataset file: {$path}");
        }
        try {
            $header = fgetcsv($handle, null, ',', '"', '');
            if ($header === false) {
                throw new RuntimeException("Region CSV is empty: {$path}");
            }
            $header = array_map(fn ($value) => trim((string) $value), $header);
            if ($header !== $expected) {
                throw new RuntimeException("Unexpected CSV header in {$path}: ".implode(',', $header));
            }
            while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
                if ($values === [null] || $values === false) {
                    continue;
                }
                if (count($values) !== count($expected)) {
                    throw new RuntimeException("Malformed CSV row in {$path}");
                }
                yield array_combine($expected, array_map(fn ($v) => (string) $v, $values));
            }
        } finally {
            fclose($handle);
        }
    }

    private function clean(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', $value));
    }
}
