<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use App\Services\Regions\RegionImporter;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RegionDataTest extends TestCase
{
    private function readCsv(string $file): array
    {
        $handle = fopen(database_path('data/regions/'.$file), 'rb');
        $this->assertNotFalse($handle);
        $header = fgetcsv($handle, null, ',', '"', '');
        $rows = [];
        while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if ($values === [null]) {
                continue;
            }
            $rows[] = array_combine($header, $values);
        }
        fclose($handle);

        return $rows;
    }

    public function test_region_dataset_has_complete_counts_valid_codes_and_no_orphans_or_duplicates(): void
    {
        $provinces = $this->readCsv('provinces.csv');
        $regencies = $this->readCsv('regencies.csv');
        $districts = $this->readCsv('districts.csv');
        $villages = $this->readCsv('villages.csv');

        $this->assertCount(38, $provinces);
        $this->assertCount(514, $regencies);
        $this->assertCount(7285, $districts);
        $this->assertCount(83762, $villages);

        $provinceIds = [];
        foreach ($provinces as $row) {
            $this->assertMatchesRegularExpression('/^\d{2}$/', $row['id']);
            $this->assertNotSame('', trim($row['name']));
            $this->assertArrayNotHasKey($row['id'], $provinceIds, 'Duplicate province code');
            $provinceIds[$row['id']] = true;
        }

        $regencyParents = [];
        foreach ($regencies as $row) {
            $this->assertMatchesRegularExpression('/^\d{4}$/', $row['id']);
            $this->assertArrayHasKey($row['province_id'], $provinceIds, 'Orphan regency');
            $this->assertStringStartsWith($row['province_id'], $row['id']);
            $this->assertNotSame('', trim($row['name']));
            $this->assertArrayNotHasKey($row['id'], $regencyParents, 'Duplicate regency code');
            $regencyParents[$row['id']] = $row['province_id'];
        }

        $districtParents = [];
        foreach ($districts as $row) {
            $this->assertMatchesRegularExpression('/^\d{6}$/', $row['id']);
            $this->assertArrayHasKey($row['regency_id'], $regencyParents, 'Orphan district');
            $this->assertStringStartsWith($row['regency_id'], $row['id']);
            $this->assertNotSame('', trim($row['name']));
            $this->assertArrayNotHasKey($row['id'], $districtParents, 'Duplicate district code');
            $districtParents[$row['id']] = $row['regency_id'];
        }

        $villageIds = [];
        foreach ($villages as $row) {
            $this->assertMatchesRegularExpression('/^\d{10}$/', $row['id']);
            $this->assertArrayHasKey($row['district_id'], $districtParents, 'Orphan village');
            $this->assertStringStartsWith($row['district_id'], $row['id']);
            $this->assertNotSame('', trim($row['name']));
            $this->assertMatchesRegularExpression('/^\d{5}$/', $row['postal_code']);
            $this->assertArrayNotHasKey($row['id'], $villageIds, 'Duplicate village code');
            $villageIds[$row['id']] = true;
        }
    }

    public function test_dataset_contains_expected_hierarchy_and_outside_java_regions(): void
    {
        $provinces = $this->readCsv('provinces.csv');
        $regencies = $this->readCsv('regencies.csv');
        $districts = $this->readCsv('districts.csv');
        $villages = $this->readCsv('villages.csv');

        $provinceByName = collect($provinces)->keyBy('name');
        $this->assertArrayHasKey('Jawa Tengah', $provinceByName->all());
        $this->assertArrayHasKey('Papua', $provinceByName->all());
        $this->assertArrayHasKey('Papua Barat Daya', $provinceByName->all());

        $centralJava = $provinceByName['Jawa Tengah']['id'];
        $banyumas = collect($regencies)->first(fn ($row) => $row['province_id'] === $centralJava && $row['name'] === 'Kabupaten Banyumas');
        $this->assertNotNull($banyumas);

        $purwokertoTimur = collect($districts)->first(fn ($row) => $row['regency_id'] === $banyumas['id'] && $row['name'] === 'Purwokerto Timur');
        $this->assertNotNull($purwokertoTimur);

        $sokanegara = collect($villages)->first(fn ($row) => $row['district_id'] === $purwokertoTimur['id'] && $row['name'] === 'Sokanegara');
        $this->assertNotNull($sokanegara);
        $this->assertSame('53115', $sokanegara['postal_code']);

        $papua = collect($provinces)->filter(fn ($row) => str_starts_with($row['id'], '9'));
        $this->assertCount(6, $papua);
    }

    public function test_importer_populates_region_tables_with_relations(): void
    {
        $counts = app(RegionImporter::class)->import();

        $this->assertSame([
            'provinces' => 38,
            'regencies' => 514,
            'districts' => 7285,
            'villages' => 83762,
        ], $counts);

        $this->assertSame(38, Province::count());
        $this->assertSame(514, Regency::count());
        $this->assertSame(7285, District::count());
        $this->assertSame(83762, Village::count());
        $this->assertSame(0, DB::table('villages')->whereNull('postal_code')->count());

        $province = Province::where('code', '33')->firstOrFail();
        $this->assertSame('Jawa Tengah', $province->name);
        $regency = $province->regencies()->where('code', '3302')->firstOrFail();
        $this->assertSame('Kabupaten Banyumas', $regency->name);
        $district = $regency->districts()->where('code', '330226')->firstOrFail();
        $this->assertSame('Purwokerto Timur', $district->name);
        $village = $district->villages()->where('code', '3302261001')->firstOrFail();
        $this->assertSame('Sokanegara', $village->name);
        $this->assertSame('53115', $village->postal_code);
    }
}
