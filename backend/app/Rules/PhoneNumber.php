<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Nomor telepon: angka, spasi, dan + ( ) - . saja, berisi 6 sampai 16 angka. */
class PhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $text = (string) $value;
        $digits = preg_match_all('/\d/', $text);

        if (preg_match('/^[0-9+()\-.\s]+$/', $text) !== 1 || $digits < 6 || $digits > 13) {
            $fail('Nomor telepon tidak valid. Gunakan angka, spasi, +, -, atau tanda kurung (6 sampai 13 angka).');
        }
    }
}