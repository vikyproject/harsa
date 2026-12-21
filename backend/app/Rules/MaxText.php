<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Batas panjang teks dengan pesan berbahasa Indonesia. Dihitung dalam karakter, bukan byte. */
class MaxText implements ValidationRule
{
    public function __construct(private int $max) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && mb_strlen($value) > $this->max) {
            $fail('Teks terlalu panjang. Maksimal '.number_format($this->max, 0, ',', '.').' karakter.');
        }
    }
}