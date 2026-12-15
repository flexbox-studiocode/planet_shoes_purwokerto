<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Categories and brands come from the client workbook (Daftar_Brand_&_kategori.xlsx),
 * mirrored in resources/js/taxonomy.js. The workbook lists brands and categories
 * separately, so this does not claim every brand carries every category.
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $categoryGroups = [
            'Sepatu' => [
                'Sepatu Voli', 'Sepatu Trail Run', 'Sepatu Tennis', 'Sepatu Spike',
                'Sepatu Running', 'Sepatu Padel', 'Sepatu Minisoccer', 'Sepatu Hyrox',
                'Sepatu Lifestyle', 'Sepatu Futsal', 'Sepatu Bola', 'Sepatu Basket',
                'Sepatu Badminton',
            ],
            'Apparel' => ['T-shirt', 'Jersey', 'Jaket', 'Celana', 'Kaos Kaki'],
            'Perlengkapan' => ['Tas', 'Sarung Tangan', 'Sandal', 'Bola', 'Aksesoris'],
        ];

        $order = 0;

        foreach ($categoryGroups as $group => $names) {
            foreach ($names as $name) {
                Category::query()->updateOrCreate(
                    ['slug' => Str::slug($name)],
                    [
                        'name' => $name,
                        'description' => "Kategori {$group}: {$name}.",
                        'is_active' => true,
                        'sort_order' => ++$order,
                    ]
                );
            }
        }

        $brands = [
            'ACME', 'Adidas', 'Air Pro', 'Ardiles', 'Asics', 'ASIS', 'Avo', 'Ayres',
            'Desle', 'Diego', 'Eagle', 'FAT', 'Fixch', 'FOX', 'Gavrill', 'GG', 'Gumi',
            'Hundred', 'Jonas', 'KANKY', 'Karge', 'Li-Ning', 'Lycan', 'Mikasa', 'Mills',
            'Mizuno', 'MOLTEN', 'Nike', 'Nineten', 'Ortuseight', 'PGS', 'Piero', 'Pinto',
            'PS', 'PS Apparel', 'Puma', 'Recoir', 'Reush', 'SAIFEINU', 'Specs', 'Speed',
            'Tecra', 'TKB', 'Unerd', 'VEGETO', 'Volt Alva', 'Vpan', 'WHITAKER', 'Yonex',
        ];

        foreach ($brands as $index => $name) {
            Brand::query()->updateOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'is_active' => true, 'sort_order' => $index + 1]
            );
        }
    }
}
