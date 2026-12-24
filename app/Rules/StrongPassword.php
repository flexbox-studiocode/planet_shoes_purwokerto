<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Kebijakan kata sandi ketat Planet Shoes:
 * minimal 8 karakter, huruf besar, huruf kecil, angka, dan simbol.
 * Dipakai di registrasi, ubah kata sandi, dan reset kata sandi.
 */
class StrongPassword implements ValidationRule
{
    public const MIN_LENGTH = 8;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = (string) $value;

        $missing = [];

        if (mb_strlen($value) < self::MIN_LENGTH) {
            $missing[] = 'minimal '.self::MIN_LENGTH.' karakter';
        }
        if (! preg_match('/\p{Lu}/u', $value)) {
            $missing[] = 'satu huruf besar';
        }
        if (! preg_match('/\p{Ll}/u', $value)) {
            $missing[] = 'satu huruf kecil';
        }
        if (! preg_match('/\p{N}/u', $value)) {
            $missing[] = 'satu angka';
        }
        if (! preg_match('/[^\p{L}\p{N}\s]/u', $value)) {
            $missing[] = 'satu simbol';
        }

        if ($missing !== []) {
            $fail('Kata sandi wajib mengandung '.implode(', ', $missing).'.');
        }
    }
}
