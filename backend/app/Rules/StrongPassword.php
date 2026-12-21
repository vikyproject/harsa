<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Kata sandi 8 sampai 64 karakter, memuat huruf dan angka. */
class StrongPassword implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $text = (string) $value;

        if (mb_strlen($text) < 8) {
            $fail('Kata sandi minimal 8 karakter.');
        } elseif (mb_strlen($text) > 64) {
            $fail('Kata sandi maksimal 64 karakter.');
        } elseif (! preg_match('/\p{L}/u', $text) || ! preg_match('/\d/', $text)) {
            $fail('Kata sandi harus memuat huruf dan angka.');
        }
    }
}