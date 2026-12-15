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
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
