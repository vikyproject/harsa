<?php

namespace App\Services;

use App\Models\Tournament;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use Throwable;

class TeamImport
{
    public const SHEET = 'Tim';

    /** Ukuran berkas maksimal dalam kilobita (2 MB). */
    public const MAX_FILE_KB = 2048;

    /** Jumlah baris data maksimal yang dibaca dari satu berkas. */
    private const MAX_ROWS = 300;

    /** Judul kolom yang dikenali (huruf kecil). */
    private const HEADERS = [
        'name' => ['nama tim', 'tim', 'nama'],
        'captain_name' => ['nama kapten', 'kapten'],
        'seed' => ['nomor unggulan', 'unggulan', 'seed'],
    ];

    // ---------------------------------------------------------------- template

    public function template(Tournament $tournament): Spreadsheet
    {
        $max = Tournament::MAX_TEAMS;
        $existing = $tournament->teams()->count();

        $spreadsheet = new Spreadsheet();

        // Lembar 1: Tim
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::SHEET);
        $sheet->fromArray([['Nama Tim', 'Nama Kapten', 'Nomor Unggulan']], null, 'A1');
        $sheet->getStyle('A1:C1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1B7F5C']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->getColumnDimension('A')->setWidth(36);
        $sheet->getColumnDimension('B')->setWidth(28);
        $sheet->getColumnDimension('C')->setWidth(20);
        $sheet->freezePane('A2');

        // Nama diperlakukan sebagai teks agar "007" tidak berubah menjadi 7
        $sheet->getStyle('A2:B'.($max + 1))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

        // Nomor unggulan: bilangan bulat 1 sampai 64, boleh kosong
        $validation = $sheet->getCell('C2')->getDataValidation();
        $validation->setType(DataValidation::TYPE_WHOLE)
            ->setOperator(DataValidation::OPERATOR_BETWEEN)
            ->setFormula1('1')
            ->setFormula2((string) $max)
            ->setAllowBlank(true)
            ->setShowErrorMessage(true)
            ->setErrorStyle(DataValidation::STYLE_STOP)
            ->setErrorTitle('Nomor tidak valid')
            ->setError("Isi bilangan bulat 1 sampai {$max}, atau kosongkan.");
        for ($row = 3; $row <= $max + 1; $row++) {
            $sheet->getCell("C{$row}")->setDataValidation(clone $validation);
        }

        // Lembar 2: Petunjuk
        $guide = $spreadsheet->createSheet();
        $guide->setTitle('Petunjuk');
        $lines = [
            ['Petunjuk impor tim', true],
            ["Turnamen: {$tournament->name} ({$tournament->game})", false],
            ['', false],
            ['Cara pakai', true],
            ["1. Isi lembar \"".self::SHEET."\" mulai baris 2. Satu baris untuk satu tim.", false],
            ['2. Kolom Nama Tim wajib. Nama Kapten dan Nomor Unggulan boleh dikosongkan.', false],
            ["3. Nomor Unggulan berupa bilangan bulat 1 sampai {$max} dan tidak boleh sama antar tim. 1 berarti unggulan teratas.", false],
            ['4. Nama tim tidak boleh kembar (huruf besar dan kecil dianggap sama), baik di dalam berkas maupun dengan tim yang sudah terdaftar.', false],
            ['5. Jangan mengubah judul kolom di baris 1. Urutan kolom boleh berbeda.', false],
            ['6. Simpan sebagai .xlsx (maksimal 2 MB), lalu unggah lewat tombol Import dari Excel di tab Tournament.', false],
            ['', false],
            ['Kapasitas', true],
            ['Tim terdaftar saat ini: '.$existing.'. Sisa tempat: '.max(0, $max - $existing)." (batas {$max} tim per turnamen).", false],
            ['Bila ada satu baris yang salah, tidak ada tim yang diimpor. Perbaiki berkasnya lalu unggah ulang.', false],
        ];
        foreach ($lines as $index => [$text, $bold]) {
            $cell = 'A'.($index + 1);
            $guide->setCellValue($cell, $text);
            if ($bold) {
                $guide->getStyle($cell)->getFont()->setBold(true)->setSize($index === 0 ? 14 : 12);
            }
            $guide->getStyle($cell)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        }
        $guide->getColumnDimension('A')->setWidth(110);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    // ---------------------------------------------------------------- membaca dan memeriksa

    /**
     * Membaca berkas dan memeriksa setiap baris tanpa menyimpan apa pun.
     *
     * @return array{rows: array, summary: array, can_import: bool, global_errors: array}
     *
     * @throws ValidationException bila berkas tidak bisa dibaca atau strukturnya salah
     */
    public function parse(string $path, Tournament $tournament): array
    {
        $table = $this->readTable($path);
        $columns = $this->mapColumns($table[0] ?? []);

        $entries = [];
        foreach (array_slice($table, 1) as $index => $cells) {
            $name = $this->normalize($this->cellString($cells[$columns['name']] ?? null));
            $captain = isset($columns['captain_name']) ? $this->normalize($this->cellString($cells[$columns['captain_name']] ?? null)) : '';
            $seedRaw = isset($columns['seed']) ? ($cells[$columns['seed']] ?? null) : null;

            // Baris kosong dilewati
            if ($name === '' && $captain === '' && $this->isBlank($seedRaw)) {
                continue;
            }

            $entries[] = ['row' => $index + 2, 'name' => $name, 'captain' => $captain, 'seed_raw' => $seedRaw];
        }

        if (count($entries) > self::MAX_ROWS) {
            $this->fail('Terlalu banyak baris. Maksimal '.self::MAX_ROWS.' baris per berkas.');
        }
        if ($entries === []) {
            $this->fail('Berkas tidak berisi data tim. Isi mulai baris 2.');
        }

        $existingTeams = $tournament->teams()->get(['name', 'seed']);
        $existingNames = [];
        $existingSeeds = [];
        foreach ($existingTeams as $team) {
            $existingNames[mb_strtolower($team->name)] = true;
            if ($team->seed !== null) {
                $existingSeeds[$team->seed] = $team->name;
            }
        }

        $seenNames = [];
        $seenSeeds = [];
        $rows = [];

        foreach ($entries as $entry) {
            $errors = [];
            $name = $entry['name'];
            $key = mb_strtolower($name);

            if ($name === '') {
                $errors[] = 'Nama tim wajib diisi.';
            } elseif (mb_strlen($name) > 255) {
                $errors[] = 'Nama tim maksimal 255 karakter.';
            } elseif (isset($existingNames[$key])) {
                $errors[] = 'Nama tim sudah terdaftar di turnamen ini.';
            } elseif (isset($seenNames[$key])) {
                $errors[] = 'Nama tim sama dengan baris '.$seenNames[$key].'.';
            }
            if ($name !== '') {
                $seenNames[$key] ??= $entry['row'];
            }

            if (mb_strlen($entry['captain']) > 255) {
                $errors[] = 'Nama kapten maksimal 255 karakter.';
            }

            [$seed, $seedError] = $this->parseSeed($entry['seed_raw']);
            if ($seedError) {
                $errors[] = $seedError;
            } elseif ($seed !== null) {
                if (isset($existingSeeds[$seed])) {
                    $errors[] = "Nomor unggulan {$seed} sudah dipakai tim {$existingSeeds[$seed]}.";
                } elseif (isset($seenSeeds[$seed])) {
                    $errors[] = "Nomor unggulan {$seed} sama dengan baris {$seenSeeds[$seed]}.";
                }
                $seenSeeds[$seed] ??= $entry['row'];
            }

            $rows[] = [
                'row' => $entry['row'],
                'name' => $name,
                'captain_name' => $entry['captain'] !== '' ? $entry['captain'] : null,
                'seed' => $seedError ? null : $seed,
                'valid' => $errors === [],
                'errors' => $errors,
            ];
        }

        $existing = $existingTeams->count();
        $after = $existing + count($rows);
        $valid = count(array_filter($rows, fn ($row) => $row['valid']));

        $globalErrors = [];
        if ($after > Tournament::MAX_TEAMS) {
            $globalErrors[] = "Jumlah tim akan menjadi {$after}, melebihi batas ".Tournament::MAX_TEAMS.' (sudah terdaftar '.$existing.').';
        }

        return [
            'rows' => $rows,
            'summary' => [
                'total' => count($rows),
                'valid' => $valid,
                'invalid' => count($rows) - $valid,
                'existing' => $existing,
                'capacity' => Tournament::MAX_TEAMS,
                'after_import' => $after,
            ],
            'can_import' => $valid === count($rows) && $globalErrors === [],
            'global_errors' => $globalErrors,
        ];
    }

    // ---------------------------------------------------------------- pembantu

    /** Seluruh isi lembar sebagai larik dua dimensi (nilai mentah, rumus sudah dihitung). */
    private function readTable(string $path): array
    {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($path);
            $sheet = $spreadsheet->getSheetByName(self::SHEET) ?? $spreadsheet->getSheet(0);

            return $sheet->toArray(null, true, false, false);
        } catch (Throwable) {
            $this->fail('Berkas tidak dapat dibaca. Pastikan berformat .xlsx dan berasal dari template.');
        }
    }

    /** Menentukan nomor kolom untuk tiap isian berdasarkan judul di baris pertama. */
    private function mapColumns(array $header): array
    {
        $columns = [];
        foreach ($header as $index => $title) {
            $normalized = mb_strtolower($this->normalize($this->cellString($title)));
            foreach (self::HEADERS as $field => $aliases) {
                if (! isset($columns[$field]) && in_array($normalized, $aliases, true)) {
                    $columns[$field] = $index;
                }
            }
        }

        if (! isset($columns['name'])) {
            $this->fail('Kolom "Nama Tim" tidak ditemukan di baris pertama. Gunakan template yang tersedia.');
        }

        return $columns;
    }

    /** @return array{0: ?int, 1: ?string} nomor unggulan dan pesan galat bila tidak valid */
    private function parseSeed(mixed $raw): array
    {
        if ($this->isBlank($raw)) {
            return [null, null];
        }

        $max = Tournament::MAX_TEAMS;
        $invalid = [null, 'Nomor unggulan "'.$this->normalize($this->cellString($raw))."\" tidak valid. Isi bilangan bulat 1 sampai {$max}, atau kosongkan."];

        if (is_int($raw)) {
            $number = $raw;
        } elseif (is_float($raw)) {
            if (floor($raw) !== $raw) {
                return $invalid;
            }
            $number = (int) $raw;
        } elseif (is_string($raw) && preg_match('/^\s*\d+\s*$/', $raw) === 1) {
            $number = (int) trim($raw);
        } else {
            return $invalid;
        }

        if ($number < 1 || $number > $max) {
            return $invalid;
        }

        return [$number, null];
    }

    private function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    /** Nilai sel sebagai teks. Angka bulat tidak diberi ekor ".0". */
    private function cellString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            return (string) (int) $value;
        }

        return (string) $value;
    }

    /** Merapikan spasi: awal dan akhir dibuang, spasi ganda menjadi satu. */
    private function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => [$message]]);
    }
}