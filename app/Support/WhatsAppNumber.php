<?php

namespace App\Support;

/**
 * Normalises Indonesian WhatsApp numbers to the wa.me format (62…).
 */
final class WhatsAppNumber
{
    /**
     * Return the canonical 62… number, or null when the input is not a valid
     * Indonesian mobile number.
     */
    public static function normalizeIndonesian(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?? '';
        if ($digits === '') {
            return null;
        }

        // 08… / +62 8… / 62 8… / 8… all normalise to 628…
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return preg_match('/^628\d{7,11}$/', $digits) ? $digits : null;
    }

    /**
     * Build a clickable wa.me link. Callers must open it in a new tab; the
     * system never sends a WhatsApp message automatically.
     */
    public static function link(?string $number, ?string $message = null): ?string
    {
        $normalized = self::normalizeIndonesian($number);
        if ($normalized === null) {
            return null;
        }

        return 'https://wa.me/'.$normalized.($message ? '?text='.rawurlencode($message) : '');
    }
}
