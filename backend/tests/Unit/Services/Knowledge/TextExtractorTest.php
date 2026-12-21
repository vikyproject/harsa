<?php

namespace Tests\Unit\Services\Knowledge;

use App\Services\Knowledge\TextExtractor;
use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class TextExtractorTest extends TestCase
{
    public function test_xlsx_date_cells_are_extracted_as_iso_dates(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx-date-');
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'Tanggal');
        $sheet->setCellValue('B1', 'Angka');
        $serial = Date::PHPToExcel(new DateTimeImmutable('2026-10-18'));
        $sheet->setCellValue('A2', $serial);
        $sheet->setCellValue('B2', $serial);
        $sheet->getStyle('A2')->getNumberFormat()->setFormatCode('dd/mm/yyyy');

        try {
            (new Xlsx($spreadsheet))->save($path);

            $result = (new TextExtractor())->extractFile($path, 'xlsx');

            $this->assertStringContainsString('Tanggal: 2026-10-18', $result['sections'][0]['text']);
            $this->assertStringContainsString('Angka: '.$serial, $result['sections'][0]['text']);
        } finally {
            $spreadsheet->disconnectWorksheets();
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
