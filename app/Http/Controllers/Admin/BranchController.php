<?php

namespace App\Http\Controllers\Admin;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class BranchController extends ResourceController
{
    protected function model(): string
    {
        return Branch::class;
    }

    protected function title(): string
    {
        return 'Cabang';
    }

    protected function routeName(): string
    {
        return 'admin.branches';
    }

    protected function columns(): array
    {
        return ['name' => 'Nama', 'slug' => 'Slug', 'address' => 'Alamat', 'phone' => 'Telepon', 'is_active' => 'Aktif'];
    }

    protected function fields(): array
    {
        return [
            ['name' => 'name', 'label' => 'Nama cabang', 'required' => true],
            ['name' => 'slug', 'label' => 'Slug (opsional)'],
            ['name' => 'address', 'label' => 'Alamat'],
            ['name' => 'phone', 'label' => 'Telepon'],
            ['name' => 'whatsapp', 'label' => 'WhatsApp'],
            ['name' => 'google_maps_url', 'label' => 'Google Maps URL', 'type' => 'url'],
            ['name' => 'opening_hours', 'label' => 'Jam operasional'],
            ['name' => 'latitude', 'label' => 'Lintang (latitude)', 'type' => 'number', 'hint' => 'Gunakan koordinat desimal, contoh: -7.4249'],
            ['name' => 'longitude', 'label' => 'Bujur (longitude)', 'type' => 'number', 'hint' => 'Gunakan koordinat desimal, contoh: 109.2396'],
            ['name' => 'instant_delivery_enabled', 'label' => 'Aktifkan pengiriman instan', 'type' => 'checkbox', 'hint' => 'Kurir internal Planet Shoes gratis untuk alamat dalam radius tertentu.'],
            ['name' => 'instant_delivery_radius_km', 'label' => 'Radius pengiriman instan (km)', 'type' => 'number', 'hint' => 'Default 15 km. Pengiriman gratis untuk alamat di dalam radius ini dari koordinat cabang.'],
            ['name' => 'sort_order', 'label' => 'Urutan', 'type' => 'number'],
            ['name' => 'is_active', 'label' => 'Aktif', 'type' => 'checkbox'],
        ];
    }

    protected function rules(Request $request, ?Model $record = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:branches,slug,'.($record?->id ?? 'NULL')],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'whatsapp' => ['nullable', 'string', 'max:32'],
            'google_maps_url' => ['nullable', 'url', 'max:2048'],
            'opening_hours' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'instant_delivery_enabled' => ['nullable', 'boolean'],
            'instant_delivery_radius_km' => ['nullable', 'integer', 'min:1', 'max:999'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
