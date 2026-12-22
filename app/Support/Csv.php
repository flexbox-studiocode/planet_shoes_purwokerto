<?php

namespace App\Support;

final class Csv
{
    /**
     * Neutralize spreadsheet formula injection (CSV/Excel/Calc).
     */
    public static function safeCell(mixed $value): string|int|float|null
    {
        if ($value === null || is_int($value) || is_float($value)) {
            return $value;
        }

        $text = (string) $value;
        $trimmed = ltrim($text, " \t\r\n");

        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)) {
            return "'".$text;
        }

        if ($text !== '' && in_array($text[0], ["\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }

    /**
     * @param  array<int, mixed>  $row
     * @return array<int, string|int|float|null>
     */
    public static function safeRow(array $row): array
    {
        return array_map(self::safeCell(...), $row);
    }
}
