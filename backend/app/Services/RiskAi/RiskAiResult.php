<?php

namespace App\Services\RiskAi;

use App\Models\Risk;

/** Memeriksa dan merapikan keluaran model. Apa pun yang dikatakan model tidak dipercaya begitu saja. */
class RiskAiResult
{
    /**
     * @param  array  $raw  hasil JSON dari model
     * @param  string[]  $existingTitles  judul semua risiko yang sudah ada di event ini
     * @return array{summary: string, priorities: string[], suggestions: array}
     *
     * @throws RiskAiException bila tidak ada satu pun isi yang dapat dipakai
     */
    public static function normalize(array $raw, array $existingTitles, int $max): array
    {
        $summary = RiskAiContext::clean(is_string($raw['summary'] ?? null) ? $raw['summary'] : '', 600);

        $priorities = [];
        foreach (is_array($raw['priorities'] ?? null) ? $raw['priorities'] : [] as $item) {
            $text = is_string($item) ? RiskAiContext::clean($item, 220) : '';
            if ($text !== '') {
                $priorities[] = $text;
            }
            if (count($priorities) >= 3) {
                break;
            }
        }

        $suggestions = [];
        $seen = $existingTitles; // risiko yang sudah ada, ditambah usulan yang sudah diterima

        foreach (is_array($raw['suggestions'] ?? null) ? $raw['suggestions'] : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $title = RiskAiContext::clean(is_string($item['title'] ?? null) ? $item['title'] : '', 120);
            $likelihood = self::scale($item['likelihood'] ?? null);
            $impact = self::scale($item['impact'] ?? null);

            if (mb_strlen($title) < 3 || $likelihood === null || $impact === null) {
                continue;
            }
            if (self::duplicate($title, $seen)) {
                continue;
            }
            $seen[] = $title;

            $category = is_string($item['category'] ?? null) ? RiskAiContext::clean($item['category'], 50) : '';
            $score = $likelihood * $impact;

            $suggestions[] = [
                'title' => $title,
                'category' => $category !== '' ? $category : null,
                'likelihood' => $likelihood,
                'impact' => $impact,
                'score' => $score,
                'level' => Risk::levelFor($score),
                'reason' => RiskAiContext::clean(is_string($item['reason'] ?? null) ? $item['reason'] : '', 400),
                'mitigation' => RiskAiContext::clean(is_string($item['mitigation'] ?? null) ? $item['mitigation'] : '', 400),
            ];
        }

        // Skor tertinggi dulu; usort stabil, jadi urutan model dipertahankan bila skornya sama
        usort($suggestions, fn ($a, $b) => $b['score'] <=> $a['score']);
        $suggestions = array_slice($suggestions, 0, max(1, $max));

        if ($summary === '' && $priorities === [] && $suggestions === []) {
            throw new RiskAiException('AI tidak memberikan hasil yang dapat dipakai. Coba lagi.', 502);
        }

        return ['summary' => $summary, 'priorities' => $priorities, 'suggestions' => $suggestions];
    }

    /** Angka 1 sampai 5; teks berisi angka diterima, nilai di luar rentang dijepit, selain angka ditolak. */
    private static function scale(mixed $value): ?int
    {
        if (is_string($value) && is_numeric(trim($value))) {
            $value = (float) trim($value);
        }
        if (! is_int($value) && ! is_float($value)) {
            return null;
        }
        if (is_float($value) && (is_nan($value) || is_infinite($value))) {
            return null;
        }

        return (int) max(1, min(5, round($value)));
    }

    private static function normalizeTitle(string $text): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text)));
    }

    /** @return string[] kata yang cukup panjang untuk dibandingkan */
    private static function words(string $normalized): array
    {
        return array_values(array_unique(array_filter(explode(' ', $normalized), fn ($word) => mb_strlen($word) >= 4)));
    }

    /** Sama, saling memuat (judul pendek minimal 8 huruf), atau kata-katanya sangat banyak yang sama. */
    private static function duplicate(string $title, array $others): bool
    {
        $a = self::normalizeTitle($title);
        $wordsA = self::words($a);

        foreach ($others as $other) {
            $b = self::normalizeTitle((string) $other);
            if ($b === '') {
                continue;
            }
            if ($a === $b) {
                return true;
            }

            [$short, $long] = mb_strlen($a) <= mb_strlen($b) ? [$a, $b] : [$b, $a];
            if (mb_strlen($short) >= 8 && str_contains($long, $short)) {
                return true;
            }

            $wordsB = self::words($b);
            $union = count(array_unique(array_merge($wordsA, $wordsB)));
            if ($union > 0 && count(array_intersect($wordsA, $wordsB)) / $union >= 0.6) {
                return true;
            }
        }

        return false;
    }
}