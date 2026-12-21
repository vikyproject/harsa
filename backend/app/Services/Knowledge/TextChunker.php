<?php

namespace App\Services\Knowledge;

class TextChunker
{
    /**
     * @param  array<int, array{label: ?string, text: string}>  $sections
     * @return array<int, array{index: int, label: ?string, content: string, chars: int}>
     *
     * @throws ExtractionException bila jumlah potongan melebihi batas
     */
    public function chunk(array $sections): array
    {
        $size = max(100, (int) config('knowledge.chunk_size'));
        $overlap = max(0, (int) config('knowledge.chunk_overlap'));
        $min = max(0, (int) config('knowledge.min_chunk_chars'));
        $maxChunks = (int) config('knowledge.max_chunks');

        $chunks = [];
        foreach ($sections as $section) {
            foreach ($this->chunkSection((string) $section['text'], $size, $overlap, $min) as $content) {
                $chunks[] = [
                    'index' => count($chunks),
                    'label' => $section['label'] ?? null,
                    'content' => $content,
                    'chars' => mb_strlen($content),
                ];

                if (count($chunks) > $maxChunks) {
                    throw new ExtractionException(
                        "Dokumen terlalu panjang: menghasilkan lebih dari {$maxChunks} potongan. Pecah menjadi beberapa dokumen yang lebih kecil."
                    );
                }
            }
        }

        return $chunks;
    }

    /** @return string[] */
    private function chunkSection(string $text, int $size, int $overlap, int $min): array
    {
        $units = $this->units($text, $size);
        if ($units === []) {
            return [];
        }

        $chunks = [];
        $buffer = ''; // potongan yang sedang disusun (sudah termasuk tumpang tindih)
        $fresh = '';  // bagian buffer yang benar-benar baru

        foreach ($units as $unit) {
            if ($buffer === '') {
                $buffer = $unit;
                $fresh = $unit;

                continue;
            }

            if (mb_strlen($buffer) + 1 + mb_strlen($unit) <= $size) {
                $buffer .= "\n".$unit;
                $fresh .= "\n".$unit;

                continue;
            }

            $chunks[] = $buffer;
            $tail = $this->tail($buffer, $overlap);
            $buffer = $tail === '' ? $unit : $tail."\n".$unit;
            $fresh = $unit;
        }

        // Sisa yang terlalu pendek digabung ke potongan sebelumnya, bukan dijadikan potongan sendiri
        if ($chunks !== [] && mb_strlen($fresh) < $min) {
            $chunks[count($chunks) - 1] .= "\n".$fresh;
        } else {
            $chunks[] = $buffer;
        }

        return $chunks;
    }

    /** Akhir sebuah potongan yang diulang di awal potongan berikutnya, dimulai pada batas kata. */
    private function tail(string $text, int $overlap): string
    {
        if ($overlap <= 0 || mb_strlen($text) <= $overlap * 2) {
            return '';
        }

        $tail = mb_substr($text, -$overlap);
        $before = mb_substr($text, -$overlap - 1, 1);

        // Kalau awalnya jatuh di tengah kata, kata yang terpotong dibuang
        if ($before !== '' && ! preg_match('/\s/u', $before)) {
            $tail = (string) preg_replace('/^\S*\s*/u', '', $tail);
        }

        return trim($tail);
    }

    /**
     * Teks menjadi satuan yang masing-masing tidak lebih panjang dari $size:
     * paragraf utuh bila muat, kalau tidak per baris, per kalimat, lalu per kata.
     *
     * @return string[]
     */
    private function units(string $text, int $size): array
    {
        $units = [];

        foreach (preg_split('/\n{2,}/', trim($text)) ?: [] as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                continue;
            }
            if (mb_strlen($paragraph) <= $size) {
                $units[] = $paragraph;

                continue;
            }

            foreach (explode("\n", $paragraph) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                if (mb_strlen($line) <= $size) {
                    $units[] = $line;

                    continue;
                }
                foreach ($this->splitLong($line, $size) as $piece) {
                    $units[] = $piece;
                }
            }
        }

        return $units;
    }

    /** Satu baris yang terlalu panjang: dipecah per kalimat, lalu dikemas lagi sampai batas ukuran. */
    private function splitLong(string $line, int $size): array
    {
        $pieces = [];
        $current = '';

        foreach (preg_split('/(?<=[.!?;:])\s+/u', $line) ?: [$line] as $sentence) {
            foreach ($this->splitWords($sentence, $size) as $part) {
                if ($current === '') {
                    $current = $part;
                } elseif (mb_strlen($current) + 1 + mb_strlen($part) <= $size) {
                    $current .= ' '.$part;
                } else {
                    $pieces[] = $current;
                    $current = $part;
                }
            }
        }
        if ($current !== '') {
            $pieces[] = $current;
        }

        return $pieces;
    }

    /** Kalimat yang masih terlalu panjang: dipecah per kata; kata yang lebih panjang dari batas dipotong paksa. */
    private function splitWords(string $text, int $size): array
    {
        if (mb_strlen($text) <= $size) {
            return [$text];
        }

        $parts = [];
        $current = '';

        foreach (preg_split('/\s+/u', $text) ?: [] as $word) {
            if ($word === '') {
                continue;
            }

            if (mb_strlen($word) > $size) {
                if ($current !== '') {
                    $parts[] = $current;
                    $current = '';
                }
                foreach (mb_str_split($word, $size) as $slice) {
                    $parts[] = $slice;
                }

                continue;
            }

            if ($current === '') {
                $current = $word;
            } elseif (mb_strlen($current) + 1 + mb_strlen($word) <= $size) {
                $current .= ' '.$word;
            } else {
                $parts[] = $current;
                $current = $word;
            }
        }
        if ($current !== '') {
            $parts[] = $current;
        }

        return $parts;
    }
}