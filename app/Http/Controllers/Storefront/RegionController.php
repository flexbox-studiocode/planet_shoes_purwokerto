<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RegionController extends Controller
{
    public function provinces(): JsonResponse
    {
        $provinces = Province::query()
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Province $province) => [
                'id' => $province->id,
                'code' => $province->code,
                'name' => $province->name,
            ]);

        return response()->json(['data' => $provinces]);
    }

    public function regencies(Request $request): JsonResponse
    {
        $data = $request->validate([
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
        ]);

        $regencies = Regency::query()
            ->where('province_id', $data['province_id'])
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Regency $regency) => [
                'id' => $regency->id,
                'code' => $regency->code,
                'name' => $regency->name,
            ]);

        return response()->json(['data' => $regencies]);
    }

    public function districts(Request $request): JsonResponse
    {
        $data = $request->validate([
            'regency_id' => ['required', 'integer', 'exists:regencies,id'],
        ]);

        $districts = District::query()
            ->where('regency_id', $data['regency_id'])
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (District $district) => [
                'id' => $district->id,
                'code' => $district->code,
                'name' => $district->name,
            ]);

        return response()->json(['data' => $districts]);
    }

    public function villages(Request $request): JsonResponse
    {
        $data = $request->validate([
            'district_id' => ['required', 'integer', 'exists:districts,id'],
        ]);

        $villages = Village::query()
            ->where('district_id', $data['district_id'])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'postal_code'])
            ->map(fn (Village $village) => [
                'id' => $village->id,
                'code' => $village->code,
                'name' => $village->name,
                'postal_code' => $village->postal_code,
            ]);

        return response()->json(['data' => $villages]);
    }
}
