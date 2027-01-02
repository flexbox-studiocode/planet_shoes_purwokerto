<?php

namespace App\Support;

final class ProductColor
{
    private const COLORS = [
        'hitam' => '#171717', 'black' => '#171717',
        'putih' => '#ffffff', 'white' => '#ffffff',
        'abu' => '#9c9c9c', 'abu-abu' => '#9c9c9c', 'abu abu' => '#9c9c9c', 'grey' => '#9c9c9c', 'gray' => '#9c9c9c',
        'merah' => '#d52027', 'red' => '#d52027',
        'biru' => '#1769c2', 'blue' => '#1769c2',
        'biru tua' => '#172753', 'navy' => '#172753', 'dark blue' => '#172753',
        'biru muda' => '#79bfe8', 'light blue' => '#79bfe8',
        'tosca' => '#2fb8ac', 'toska' => '#2fb8ac', 'turquoise' => '#2fb8ac', 'teal' => '#2fb8ac',
        'hijau' => '#378c43', 'green' => '#378c43', 'lime' => '#b5d629',
        'kuning' => '#ffea00', 'yellow' => '#ffea00',
        'oranye' => '#f47e23', 'orange' => '#f47e23', 'oren' => '#f47e23',
        'ungu' => '#8357a5', 'purple' => '#8357a5',
        'pink' => '#e9a0be', 'merah muda' => '#e9a0be',
        'cokelat' => '#805438', 'coklat' => '#805438', 'brown' => '#805438',
        'krem' => '#e5d8bf', 'cream' => '#e5d8bf', 'beige' => '#e5d8bf',
        'silver' => '#b9bdc2', 'gold' => '#c5a34f', 'maroon' => '#800000',
    ];

    /** @return list<string> */
    public static function swatches(?string $value): array
    {
        $name = strtolower(trim(preg_replace('/\s+/u', ' ', (string) $value)));
        if (preg_match('/^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/i', $name)) {
            return [$name];
        }
        if (isset(self::COLORS[$name])) {
            return [self::COLORS[$name]];
        }

        $colors = [];
        foreach (preg_split('~\s*[/,+&|]\s*~u', $name) as $part) {
            if (isset(self::COLORS[$part])) {
                $colors[] = self::COLORS[$part];
            }
        }

        return array_values(array_unique($colors));
    }

    public static function background(?string $value): string
    {
        $colors = self::swatches($value);
        if (count($colors) < 2) {
            return $colors[0] ?? 'transparent';
        }
        $stops = [];
        foreach ($colors as $index => $hex) {
            $stops[] = $hex.' '.round($index * 100 / count($colors), 3).'% '.round(($index + 1) * 100 / count($colors), 3).'%';
        }

        return 'linear-gradient(135deg, '.implode(', ', $stops).')';
    }
}
