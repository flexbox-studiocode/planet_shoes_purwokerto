<?php

namespace App\Support;

/**
 * Integer-cents money helper. No floating point is used for calculations.
 */
final class Money
{
    public static function toCents(string|int|float|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        $value = trim((string) $amount);
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '+-');

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = substr(str_pad($fraction, 2, '0'), 0, 2);

        $cents = ((int) $whole) * 100 + (int) $fraction;

        return $negative ? -$cents : $cents;
    }

    public static function fromCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        return $sign.intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function rupiah(int $cents): string
    {
        return 'Rp '.number_format(intdiv($cents, 100), 0, ',', '.');
    }

    /**
     * Format a stored decimal amount (e.g. "150000.00") as Indonesian rupiah
     * text without a space, matching the admin/product UI ("Rp150.000").
     */
    public static function rupiahFromAmount(string|int|float|null $amount): string
    {
        return 'Rp'.number_format(intdiv(self::toCents($amount), 100), 0, ',', '.');
    }

    /**
     * Format a stored decimal amount for a rupiah <input>: the value is a
     * grouped "Rp150.000" style string used only for display, while the clean
     * numeric value (150000) is what gets submitted to the backend.
     */
    public static function rupiahInputValue(string|int|float|null $amount): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }

        return number_format(intdiv(self::toCents($amount), 100), 0, ',', '.');
    }

    /**
     * Strip rupiah formatting (dots, "Rp" prefix, spaces) so the backend only
     * ever receives a clean integer amount.
     */
    public static function parseRupiahInput(string|int|float|null $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = preg_replace('/[^0-9,.\-]/', '', (string) $value) ?? '';
        // Indonesian grouping uses dots for thousands and commas for decimals.
        $clean = str_replace('.', '', $clean);
        $clean = str_replace(',', '.', $clean);
        $clean = ltrim($clean, '.');

        return $clean === '' || $clean === '-' ? null : $clean;
    }
}
