<?php

namespace App\Support;

use InvalidArgumentException;

final class Vector
{
    /** Panjang vektor (norma L2). */
    public static function norm(array $vector): float
    {
        $sum = 0.0;
        foreach ($vector as $value) {
            $sum += $value * $value;
        }

        return sqrt($sum);
    }

    /** Vektor dengan panjang 1. Embedding Gemini yang dimensinya dipangkas belum ternormalkan dari API. */
    public static function normalize(array $vector): array
    {
        $norm = self::norm($vector);
        if ($norm <= 0.0) {
            throw new InvalidArgumentException('Vektor kosong tidak dapat dinormalkan.');
        }

        return array_map(fn ($value) => $value / $norm, $vector);
    }

    public static function dot(array $a, array $b): float
    {
        if (count($a) !== count($b)) {
            throw new InvalidArgumentException('Dimensi vektor tidak sama.');
        }

        $sum = 0.0;
        foreach ($a as $i => $value) {
            $sum += $value * $b[$i];
        }

        return $sum;
    }

    /** Kemiripan kosinus: 1 = searah, 0 = tidak berhubungan. */
    public static function cosine(array $a, array $b): float
    {
        $denominator = self::norm($a) * self::norm($b);

        return $denominator > 0.0 ? self::dot($a, $b) / $denominator : 0.0;
    }
}