<?php

namespace App\Services\Knowledge;

use App\Models\Document;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

class TextExtractor
{
    private const NS_WORD = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const NS_DRAWING = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    private const LEGACY = ['doc' => 'Word (.doc)', 'xls' => 'Excel (.xls)', 'ppt' => 'PowerPoint (.ppt)'];

    private const IMAGES = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp'];

    public function supports(string $extension): bool
    {
        return in_array(strtolower($extension), (array) config('knowledge.supported'), true);
    }

    /**
     * Membaca sebuah dokumen (berkas atau materi tulis).
     *
     * @return array{type: string, sections: array<int, array{label: ?string, text: string}>, warnings: string[], chars: int}
     *
     * @throws ExtractionException
     */
    public function extractDocument(Document $document): array
    {
        if ($document->file_path === null) {
            return $this->finish([['label' => null, 'text' => $this->clean((string) $document->content_text)]], [], 'materi');
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($document->file_path)) {
            throw new ExtractionException('Berkas tidak ditemukan di server.');
        }

        $extension = strtolower(pathinfo((string) $document->original_name, PATHINFO_EXTENSION));

        return $this->extractFile($disk->path($document->file_path), $extension);
    }

    /**
     * Membaca satu berkas di disk.
     *
     * @return array{type: string, sections: array<int, array{label: ?string, text: string}>, warnings: string[], chars: int}
     *
     * @throws ExtractionException
     */
    public function extractFile(string $path, string $extension): array
    {
        $extension = strtolower($extension);
        $warnings = [];

        $sections = match ($extension) {
            'txt' => [['label' => null, 'text' => $this->clean($this->readText($path))]],
            'csv' => $this->csv($path, $warnings),
            'pdf' => $this->pdf($path),
            'docx' => $this->docx($path),
            'xlsx' => $this->xlsx($path, $warnings),
            'pptx' => $this->pptx($path),
            default => throw new ExtractionException($this->unsupportedMessage($extension)),
        };

        return $this->finish($sections, $warnings, $extension);
    }

    // ---------------------------------------------------------------- hasil akhir

    private function finish(array $sections, array $warnings, string $type): array
    {
        $sections = array_values(array_filter($sections, fn (array $section) => trim($section['text']) !== ''));
        $chars = array_sum(array_map(fn (array $section) => mb_strlen($section['text']), $sections));

        if ($chars === 0 || ($type === 'pdf' && $chars < 20)) {
            throw new ExtractionException(
                $type === 'pdf'
                    ? 'PDF ini tidak memuat teks yang dapat dibaca. Kemungkinan hasil pindai (berupa gambar); pengenalan teks (OCR) belum didukung.'
                    : 'Dokumen ini tidak memuat teks yang dapat dibaca.'
            );
        }

        $max = (int) config('knowledge.max_chars');
        if ($chars > $max) {
            throw new ExtractionException(sprintf(
                'Dokumen terlalu panjang (%s karakter, batas %s). Pecah menjadi beberapa dokumen yang lebih kecil.',
                number_format($chars, 0, ',', '.'),
                number_format($max, 0, ',', '.'),
            ));
        }

        return ['type' => $type, 'sections' => $sections, 'warnings' => $warnings, 'chars' => $chars];
    }

    private function unsupportedMessage(string $extension): string
    {
        if (isset(self::LEGACY[$extension])) {
            return 'Format lama '.self::LEGACY[$extension].' belum didukung. Simpan ulang dokumennya sebagai .'.$extension.'x lalu unggah sebagai versi baru.';
        }
        if (in_array($extension, self::IMAGES, true)) {
            return 'Gambar tidak dapat dibaca oleh AI (pengenalan teks belum didukung).';
        }

        return $extension === '' ? 'Jenis berkas tidak diketahui.' : "Jenis berkas .{$extension} belum didukung untuk diindeks.";
    }

    // ---------------------------------------------------------------- teks dan CSV

    /** Isi berkas sebagai UTF-8, dengan mengenali BOM UTF-8, UTF-16, dan berkas lama berkode Windows-1252. */
    private function readText(string $path): string
    {
        $raw = @file_get_contents($path);
        if ($raw === false) {
            throw new ExtractionException('Berkas tidak dapat dibaca.');
        }

        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            return substr($raw, 3);
        }
        if (str_starts_with($raw, "\xFF\xFE")) {
            return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
        }
        if (str_starts_with($raw, "\xFE\xFF")) {
            return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
        }
        if (mb_check_encoding($raw, 'UTF-8')) {
            return $raw;
        }

        return mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    }

    private function csv(string $path, array &$warnings): array
    {
        $text = $this->readText($path);

        // Pemisah dipilih dari baris pertama
        $first = (string) strtok($text, "\n");
        $delimiters = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
        arsort($delimiters);
        $delimiter = (string) array_key_first($delimiters);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, 0, $delimiter)) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return [['label' => null, 'text' => $this->rowsToText($rows, 'berkas CSV', $warnings)]];
    }

    // ---------------------------------------------------------------- Excel

    private function xlsx(string $path, array &$warnings): array
    {
        $cap = (int) config('knowledge.max_sheet_rows');

        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadEmptyCells(false);
            $spreadsheet = $reader->load($path);
        } catch (Throwable) {
            throw new ExtractionException('Berkas Excel tidak dapat dibaca. Pastikan berformat .xlsx dan tidak rusak.');
        }

        $sections = [];
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            if ($sheet->getSheetState() !== Worksheet::SHEETSTATE_VISIBLE) {
                continue;
            }

            $highestRow = $sheet->getHighestDataRow();
            $lastRow = min($highestRow, $cap + 20); // sedikit ruang untuk baris judul dan baris kosong
            if ($lastRow < 1) {
                continue;
            }
            $range = 'A1:'.$sheet->getHighestDataColumn().$lastRow;

            try {
                $rows = $sheet->rangeToArray($range, null, true, true, false);
            } catch (Throwable) {
                // Rumus yang tidak bisa dihitung: pakai nilai yang tersimpan
                $rows = $sheet->rangeToArray($range, null, false, true, false);
            }

            foreach ($rows as $rowIndex => &$row) {
                foreach ($row as $columnIndex => &$value) {
                    $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($columnIndex + 1).($rowIndex + 1));
                    $rawValue = $cell->getValue();

                    if (
                        is_numeric($rawValue)
                        && Date::isDateTime($cell, $rawValue)
                        && ! Date::isDateTime($cell, $rawValue, false)
                    ) {
                        $value = Date::excelToDateTimeObject((float) $rawValue, null, $spreadsheet->getExcelCalendar())
                            ->format('Y-m-d');
                    }
                }
                unset($value);
            }
            unset($row);

            $where = 'lembar '.$sheet->getTitle();
            if ($highestRow > $lastRow) {
                $warnings[] = "Hanya sekitar {$cap} baris pertama {$where} yang dibaca.";
            }

            $sections[] = ['label' => 'Lembar '.$sheet->getTitle(), 'text' => $this->rowsToText($rows, $where, $warnings)];
        }

        $spreadsheet->disconnectWorksheets();

        return $sections;
    }

    /** Baris pertama yang berisi menjadi judul kolom; tiap baris berikutnya menjadi "Judul: nilai; Judul: nilai". */
    private function rowsToText(array $rows, string $where, array &$warnings): string
    {
        $cap = (int) config('knowledge.max_sheet_rows');
        $header = null;
        $lines = [];
        $count = 0;

        foreach ($rows as $row) {
            $cells = array_map(
                fn ($value) => trim(str_replace("\n", ' ', $this->clean(is_scalar($value) ? (string) $value : ''))),
                array_values($row),
            );
            if (implode('', $cells) === '') {
                continue;
            }

            if ($header === null) {
                $header = [];
                foreach ($cells as $index => $value) {
                    $header[$index] = $value !== '' ? $value : 'Kolom '.($index + 1);
                }

                continue;
            }

            if (++$count > $cap) {
                $warnings[] = "Hanya {$cap} baris data pertama {$where} yang dibaca.";
                break;
            }

            $parts = [];
            foreach ($cells as $index => $value) {
                if ($value !== '') {
                    $parts[] = ($header[$index] ?? 'Kolom '.($index + 1)).': '.$value;
                }
            }
            $lines[] = implode('; ', $parts);
        }

        return implode("\n", $lines);
    }

    // ---------------------------------------------------------------- PDF

    private function pdf(string $path): array
    {
        // PDF besar memakan banyak memori; batas bawaan PHP (128 MB) sering tidak cukup
        @ini_set('memory_limit', '512M');

        try {
            $config = new Config();
            $config->setRetainImageContent(false);

            $document = (new Parser([], $config))->parseFile($path);

            $sections = [];
            foreach ($document->getPages() as $index => $page) {
                $sections[] = ['label' => 'Halaman '.($index + 1), 'text' => $this->clean($page->getText(), joinLines: true)];
            }
        } catch (Throwable) {
            throw new ExtractionException('PDF tidak dapat dibaca. Mungkin dilindungi kata sandi atau rusak.');
        }

        return $sections;
    }

    // ---------------------------------------------------------------- Word

    private function docx(string $path): array
    {
        $zip = $this->openZip($path, 'Word');
        try {
            $xml = $this->zipEntry($zip, 'word/document.xml');
        } finally {
            $zip->close();
        }
        if ($xml === null) {
            throw new ExtractionException('Berkas Word tidak valid: isi dokumen tidak ditemukan.');
        }

        $xpath = new DOMXPath($this->loadXml($xml));
        $xpath->registerNamespace('w', self::NS_WORD);

        $blocks = [];
        foreach ($xpath->query('/w:document/w:body/*') as $node) {
            switch ($node->localName) {
                case 'p':
                    $blocks[] = $this->wordParagraph($xpath, $node);
                    break;
                case 'tbl':
                    $blocks[] = $this->wordTable($xpath, $node);
                    break;
                case 'sdt': // kontrol isi (misalnya daftar isi)
                    foreach ($xpath->query('.//w:p', $node) as $paragraph) {
                        $blocks[] = $this->wordParagraph($xpath, $paragraph);
                    }
                    break;
            }
        }

        $blocks = array_filter($blocks, fn (string $block) => trim($block) !== '');

        return [['label' => null, 'text' => $this->clean(implode("\n\n", $blocks))]];
    }

    private function wordParagraph(DOMXPath $xpath, \DOMNode $paragraph): string
    {
        $text = '';
        foreach ($xpath->query('.//w:t | .//w:tab | .//w:br | .//w:cr', $paragraph) as $node) {
            $text .= match ($node->localName) {
                't' => $node->textContent,
                'tab' => ' ',
                default => "\n",
            };
        }

        return trim($text);
    }

    private function wordTable(DOMXPath $xpath, \DOMNode $table): string
    {
        $rows = [];
        foreach ($xpath->query('./w:tr', $table) as $row) {
            $cells = [];
            foreach ($xpath->query('./w:tc', $row) as $cell) {
                $parts = [];
                foreach ($xpath->query('.//w:p', $cell) as $paragraph) {
                    $text = $this->wordParagraph($xpath, $paragraph);
                    if ($text !== '') {
                        $parts[] = $text;
                    }
                }
                $joined = trim(str_replace("\n", ' ', implode(' ', $parts)));
                if ($joined !== '') {
                    $cells[] = $joined;
                }
            }
            if ($cells !== []) {
                $rows[] = implode(' | ', $cells);
            }
        }

        return implode("\n", $rows);
    }

    // ---------------------------------------------------------------- PowerPoint

    private function pptx(string $path): array
    {
        $zip = $this->openZip($path, 'PowerPoint');

        try {
            $slides = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', $name, $match)) {
                    $slides[(int) $match[1]] = $name;
                }
            }
            if ($slides === []) {
                throw new ExtractionException('Berkas PowerPoint tidak valid: slide tidak ditemukan.');
            }
            ksort($slides);

            $sections = [];
            foreach ($slides as $number => $name) {
                $xml = $this->zipEntry($zip, $name);
                if ($xml === null) {
                    continue;
                }

                $xpath = new DOMXPath($this->loadXml($xml));
                $xpath->registerNamespace('a', self::NS_DRAWING);

                $paragraphs = [];
                foreach ($xpath->query('//a:p') as $paragraph) {
                    $text = '';
                    foreach ($xpath->query('.//a:t | .//a:br', $paragraph) as $node) {
                        $text .= $node->localName === 't' ? $node->textContent : ' ';
                    }
                    $text = trim($text);
                    if ($text !== '') {
                        $paragraphs[] = $text;
                    }
                }

                $sections[] = ['label' => 'Slide '.$number, 'text' => $this->clean(implode("\n", $paragraphs))];
            }
        } finally {
            $zip->close();
        }

        return $sections;
    }

    // ---------------------------------------------------------------- berkas zip dan XML

    private function openZip(string $path, string $label): ZipArchive
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ExtractionException("Berkas {$label} tidak dapat dibaca. Pastikan berkasnya tidak rusak.");
        }

        return $zip;
    }

    /** Isi satu entri di dalam zip, dibaca dengan batas ukuran (tahan terhadap berkas zip yang dibuat untuk melumpuhkan server). */
    private function zipEntry(ZipArchive $zip, string $name): ?string
    {
        $stream = $zip->getStream($name);
        if ($stream === false) {
            return null;
        }

        $max = (int) config('knowledge.max_zip_entry_bytes');
        $content = stream_get_contents($stream, $max + 1);
        fclose($stream);

        if ($content === false) {
            return null;
        }
        if (strlen($content) > $max) {
            throw new ExtractionException('Isi berkas terlalu besar untuk dibaca.');
        }

        return $content;
    }

    private function loadXml(string $xml): DOMDocument
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // Tanpa LIBXML_NOENT dan dengan LIBXML_NONET: rujukan entitas eksternal dan akses jaringan tidak dijalankan
        $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            throw new ExtractionException('Isi berkas tidak dapat dibaca.');
        }

        return $dom;
    }

    // ---------------------------------------------------------------- pembersihan

    /**
     * Merapikan teks: karakter kontrol dibuang, spasi dirapikan, baris kosong berlebih dipadatkan.
     * $joinLines = true menyatukan baris tunggal menjadi satu paragraf (untuk PDF, yang memotong baris sembarang).
     */
    private function clean(string $text, bool $joinLines = false): string
    {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8'); // buang byte yang bukan UTF-8 yang sah
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = (string) preg_replace('/[^\P{C}\n\t]+/u', '', $text);
        $text = (string) preg_replace('/[\t\x{00A0}\x{2007}\x{202F}]+/u', ' ', $text);

        if ($joinLines) {
            $text = (string) preg_replace('/(?<!\n)\n(?!\n)/', ' ', $text);
        }

        $text = (string) preg_replace('/ {2,}/', ' ', $text);
        $text = (string) preg_replace('/ *\n */', "\n", $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }
}