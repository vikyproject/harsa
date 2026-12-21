<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Membatasi angka di belakang koma, supaya nominal tidak dibulatkan diam-diam oleh database. */
class MaxDecimals implements ValidationRule
{
    public function __construct(private int $places = 2) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $text = rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.');
        $decimals = str_contains($text, '.') ? strlen(substr($text, strpos($text, '.') + 1)) : 0;

        if ($decimals > $this->places) {
            $fail("Nominal maksimal {$this->places} angka di belakang koma.");
        }
    }
}