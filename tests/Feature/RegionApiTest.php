<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use Tests\TestCase;

class RegionApiTest extends TestCase
{
    private function seedRegions(): array
    {
        $centralJava = Province::create(['code' => '33', 'name' => 'Jawa Tengah']);
        $papua = Province::create(['code' => '94', 'name' => 'Papua']);

        $banyumas = Regency::create(['province_id' => $centralJava->id, 'code' => '3302', 'name' => 'Kabupaten Banyumas']);
        $cilacap = Regency::create(['province_id' => $centralJava->id, 'code' => '3301', 'name' => 'Kabupaten Cilacap']);
        $papuaRegency = Regency::create(['province_id' => $papua->id, 'code' => '9401', 'name' => 'Kabupaten Merauke']);

        $purwokertoTimur = District::create(['regency_id' => $banyumas->id, 'code' => '330226', 'name' => 'Purwokerto Timur']);
        $cilacapDistrict = District::create(['regency_id' => $cilacap->id, 'code' => '330101', 'name' => 'Kedungreja']);
        $papuaDistrict = District::create(['regency_id' => $papuaRegency->id, 'code' => '940101', 'name' => 'Merauke']);

        $sokanegara = Village::create(['district_id' => $purwokertoTimur->id, 'code' => '3302261001', 'name' => 'Sokanegara', 'postal_code' => '53115']);
        $kranji = Village::create(['district_id' => $purwokertoTimur->id, 'code' => '3302261002', 'name' => 'Kranji', 'postal_code' => '53116']);
        $kedungrejaVillage = Village::create(['district_id' => $cilacapDistrict->id, 'code' => '3301012001', 'name' => 'Kedungreja', 'postal_code' => '53263']);
        $papuaVillage = Village::create(['district_id' => $papuaDistrict->id, 'code' => '9401012001', 'name' => 'Kelapa Lima', 'postal_code' => '99611']);

        return compact(
            'centralJava', 'papua', 'banyumas', 'cilacap', 'papuaRegency',
            'purwokertoTimur', 'cilacapDistrict', 'papuaDistrict',
            'sokanegara', 'kranji', 'kedungrejaVillage', 'papuaVillage',
        );
    }

    public function test_provinces_endpoint_returns_ordered_codes_and_names(): void
    {
        $this->seedRegions();

        $response = $this->getJson(route('regions.provinces'))->assertOk();
        $data = $response->json('data');

        $this->assertSame(['code' => '33', 'name' => 'Jawa Tengah'], ['code' => $data[0]['code'], 'name' => $data[0]['name']]);
        $this->assertSame(['33', '94'], array_column($data, 'code'));
        $this->assertIsString($data[0]['code']);
    }

    public function test_cascading_endpoints_only_return_children_of_selected_parent(): void
    {
        $regions = $this->seedRegions();

        $regencies = $this->getJson(route('regions.regencies', ['province_id' => $regions['centralJava']->id]))
            ->assertOk()
            ->json('data');
        $this->assertSame(['3301', '3302'], array_column($regencies, 'code'));

        $papuaRegencies = $this->getJson(route('regions.regencies', ['province_id' => $regions['papua']->id]))
            ->assertOk()
            ->json('data');
        $this->assertSame(['9401'], array_column($papuaRegencies, 'code'));

        $districts = $this->getJson(route('regions.districts', ['regency_id' => $regions['banyumas']->id]))
            ->assertOk()
            ->json('data');
        $this->assertSame(['330226'], array_column($districts, 'code'));

        $villages = $this->getJson(route('regions.villages', ['district_id' => $regions['purwokertoTimur']->id]))
            ->assertOk()
            ->json('data');
        $this->assertSame(['3302261001', '3302261002'], array_column($villages, 'code'));
        $this->assertSame('53115', $villages[0]['postal_code']);
        $this->assertIsString($villages[0]['code']);
    }

    public function test_region_endpoints_validate_parent_parameters(): void
    {
        $this->seedRegions();

        $this->getJson(route('regions.regencies'))->assertStatus(422)->assertJsonValidationErrors('province_id');
        $this->getJson(route('regions.regencies', ['province_id' => 999999]))->assertStatus(422)->assertJsonValidationErrors('province_id');
        $this->getJson(route('regions.districts', ['regency_id' => 999999]))->assertStatus(422)->assertJsonValidationErrors('regency_id');
        $this->getJson(route('regions.villages', ['district_id' => 'abc']))->assertStatus(422)->assertJsonValidationErrors('district_id');
    }
}
