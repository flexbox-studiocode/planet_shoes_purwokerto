<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerAddressController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $customer = $this->customer($request);

        return response()->json([
            'data' => $this->payload($customer),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $customer = $this->customer($request);
        $data = $this->validated($request);

        $address = DB::transaction(function () use ($customer, $data) {
            // Lock the customer row so concurrent primary switches never end up
            // with two primary addresses for the same customer.
            Customer::query()->whereKey($customer->id)->lockForUpdate()->first();

            $makePrimary = $data['is_primary'] || ! $customer->addresses()->exists();

            if ($makePrimary) {
                $customer->addresses()->update(['is_primary' => false]);
            }

            $address = $customer->addresses()->create(array_merge($data, ['is_primary' => $makePrimary]));

            if (! $customer->addresses()->where('is_primary', true)->exists()) {
                $address->update(['is_primary' => true]);
            }

            return $address;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Alamat berhasil disimpan.',
                'address' => $this->one($address),
                'data' => $this->payload($customer),
            ], 201);
        }

        return back()->with('success', 'Alamat berhasil disimpan.');
    }

    public function update(Request $request, int $address): JsonResponse|RedirectResponse
    {
        $customer = $this->customer($request);
        $model = $this->owned($customer, $address);
        $data = $this->validated($request, $model);

        DB::transaction(function () use ($customer, $model, $data) {
            Customer::query()->whereKey($customer->id)->lockForUpdate()->first();

            $model->refresh();
            $wasPrimary = $model->is_primary;

            if ($data['is_primary']) {
                $customer->addresses()->whereKeyNot($model->id)->update(['is_primary' => false]);
                $model->update(array_merge($data, ['is_primary' => true]));
            } else {
                // A customer must always keep exactly one primary address.
                // Un-checking "primary" never demotes an existing primary; it stays
                // primary unless another address is explicitly promoted.
                $model->update(array_merge($data, ['is_primary' => $wasPrimary]));

                if (! $customer->addresses()->where('is_primary', true)->exists()) {
                    $fallback = $customer->addresses()->orderBy('id')->first();
                    $fallback?->update(['is_primary' => true]);
                }
            }
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Alamat berhasil diperbarui.',
                'address' => $this->one($model->fresh()),
                'data' => $this->payload($customer),
            ]);
        }

        return back()->with('success', 'Alamat berhasil diperbarui.');
    }

    public function destroy(Request $request, int $address): JsonResponse|RedirectResponse
    {
        $customer = $this->customer($request);
        $model = $this->owned($customer, $address);

        DB::transaction(function () use ($customer, $model) {
            Customer::query()->whereKey($customer->id)->lockForUpdate()->first();

            $wasPrimary = $model->is_primary;
            $model->delete();

            if ($wasPrimary) {
                $next = $customer->addresses()->orderBy('id')->first();
                $next?->update(['is_primary' => true]);
            }
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Alamat berhasil dihapus.',
                'data' => $this->payload($customer),
            ]);
        }

        return back()->with('success', 'Alamat berhasil dihapus.');
    }

    public function setPrimary(Request $request, int $address): JsonResponse|RedirectResponse
    {
        $customer = $this->customer($request);
        $model = $this->owned($customer, $address);

        DB::transaction(function () use ($customer, $model) {
            Customer::query()->whereKey($customer->id)->lockForUpdate()->first();

            $customer->addresses()->whereKeyNot($model->id)->update(['is_primary' => false]);
            $model->update(['is_primary' => true]);
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Alamat utama berhasil diperbarui.',
                'address' => $this->one($model->fresh()),
                'data' => $this->payload($customer),
            ]);
        }

        return back()->with('success', 'Alamat utama berhasil diperbarui.');
    }

    private function customer(Request $request): Customer
    {
        $customer = $request->user('customer');
        abort_unless($customer instanceof Customer, 403);

        return $customer;
    }

    private function owned(Customer $customer, int $address): CustomerAddress
    {
        $model = CustomerAddress::query()->whereKey($address)->where('customer_id', $customer->id)->first();
        abort_unless($model, 404);

        return $model;
    }

    private function validated(Request $request, ?CustomerAddress $address = null): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'recipient_name' => ['required', 'string', 'max:255'],
            'recipient_phone' => ['required', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{8,32}$/'],
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
            'regency_id' => ['required', 'integer', 'exists:regencies,id'],
            'district_id' => ['required', 'integer', 'exists:districts,id'],
            'village_id' => ['required', 'integer', 'exists:villages,id'],
            'postal_code' => ['required', 'string', 'regex:/^[0-9]{5}$/'],
            'address' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'location_source' => ['nullable', 'string', 'in:'.implode(',', [CustomerAddress::SOURCE_GPS, CustomerAddress::SOURCE_MAP_PIN, CustomerAddress::SOURCE_MANUAL])],
            'location_accuracy_meters' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'location_confirmed' => ['nullable', 'boolean'],
            'is_primary' => ['nullable', 'boolean'],
        ], [
            'label.required' => 'Label alamat wajib diisi.',
            'recipient_name.required' => 'Nama penerima wajib diisi.',
            'recipient_phone.required' => 'Nomor WhatsApp wajib diisi.',
            'recipient_phone.regex' => 'Nomor WhatsApp tidak valid.',
            'province_id.required' => 'Provinsi wajib dipilih.',
            'province_id.exists' => 'Provinsi yang dipilih tidak ditemukan.',
            'regency_id.required' => 'Kabupaten/kota wajib dipilih.',
            'regency_id.exists' => 'Kabupaten/kota yang dipilih tidak ditemukan.',
            'district_id.required' => 'Kecamatan wajib dipilih.',
            'district_id.exists' => 'Kecamatan yang dipilih tidak ditemukan.',
            'village_id.required' => 'Desa/kelurahan wajib dipilih.',
            'village_id.exists' => 'Desa/kelurahan yang dipilih tidak ditemukan.',
            'postal_code.required' => 'Kode pos wajib diisi.',
            'postal_code.regex' => 'Kode pos harus 5 digit angka.',
            'address.required' => 'Alamat lengkap wajib diisi.',
            'latitude.between' => 'Lintang harus antara -90 sampai 90.',
            'latitude.required_with' => 'Lintang wajib diisi jika bujur diisi.',
            'longitude.between' => 'Bujur harus antara -180 sampai 180.',
            'longitude.required_with' => 'Bujur wajib diisi jika lintang diisi.',
            'location_source.in' => 'Sumber titik lokasi tidak valid.',
        ]);

        $province = Province::find($data['province_id']);
        $regency = Regency::find($data['regency_id']);
        $district = District::find($data['district_id']);
        $village = Village::find($data['village_id']);

        if ($regency->province_id !== $province->id) {
            throw ValidationException::withMessages(['regency_id' => 'Kabupaten/kota tidak berada di provinsi yang dipilih.']);
        }
        if ($district->regency_id !== $regency->id) {
            throw ValidationException::withMessages(['district_id' => 'Kecamatan tidak berada di kabupaten/kota yang dipilih.']);
        }
        if ($village->district_id !== $district->id) {
            throw ValidationException::withMessages(['village_id' => 'Desa/kelurahan tidak berada di kecamatan yang dipilih.']);
        }

        $latitude = isset($data['latitude']) && $data['latitude'] !== '' ? round((float) $data['latitude'], 8) : null;
        $longitude = isset($data['longitude']) && $data['longitude'] !== '' ? round((float) $data['longitude'], 8) : null;
        $hasCoords = $latitude !== null && $longitude !== null;

        $locationSource = $hasCoords
            ? ($data['location_source'] ?? $address?->location_source ?? CustomerAddress::SOURCE_MANUAL)
            : null;
        $locationAccuracy = $hasCoords && isset($data['location_accuracy_meters']) && $data['location_accuracy_meters'] !== ''
            ? (int) $data['location_accuracy_meters']
            : ($hasCoords && $locationSource === CustomerAddress::SOURCE_GPS ? $address?->location_accuracy_meters : null);

        $coordsChanged = $address === null
            || ($address->latitude !== null ? round((float) $address->latitude, 8) : null) !== $latitude
            || ($address->longitude !== null ? round((float) $address->longitude, 8) : null) !== $longitude;
        $locationConfirmedAt = $hasCoords
            ? (! empty($data['location_confirmed']) || $coordsChanged ? now() : ($address?->location_confirmed_at ?? now()))
            : null;

        return [
            'label' => trim($data['label']),
            'recipient_name' => trim($data['recipient_name']),
            'recipient_phone' => trim($data['recipient_phone']),
            'province_id' => $province->id,
            'regency_id' => $regency->id,
            'district_id' => $district->id,
            'village_id' => $village->id,
            'postal_code' => $data['postal_code'],
            'address' => trim($data['address']),
            'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'location_source' => $locationSource,
            'location_accuracy_meters' => $locationAccuracy,
            'location_confirmed_at' => $locationConfirmedAt,
            'is_primary' => (bool) ($data['is_primary'] ?? false),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function payload(Customer $customer): array
    {
        return $customer->addresses()
            ->with(['province', 'regency', 'district', 'village'])
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get()
            ->map(fn (CustomerAddress $address) => $this->one($address))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function one(CustomerAddress $address): array
    {
        $address->loadMissing(['province', 'regency', 'district', 'village']);

        return [
            'id' => $address->id,
            'label' => $address->label,
            'recipient_name' => $address->recipient_name,
            'recipient_phone' => $address->recipient_phone,
            'province_id' => $address->province_id,
            'province' => $address->province?->name,
            'province_code' => $address->province?->code,
            'regency_id' => $address->regency_id,
            'regency' => $address->regency?->name,
            'regency_code' => $address->regency?->code,
            'district_id' => $address->district_id,
            'district' => $address->district?->name,
            'district_code' => $address->district?->code,
            'village_id' => $address->village_id,
            'village' => $address->village?->name,
            'village_code' => $address->village?->code,
            'postal_code' => $address->postal_code,
            'address' => $address->address,
            'notes' => $address->notes,
            'latitude' => $address->latitude !== null ? (float) $address->latitude : null,
            'longitude' => $address->longitude !== null ? (float) $address->longitude : null,
            'location_source' => $address->location_source,
            'location_accuracy_meters' => $address->location_accuracy_meters,
            'location_confirmed_at' => $address->location_confirmed_at?->toIso8601String(),
            'is_primary' => $address->is_primary,
        ];
    }
}
