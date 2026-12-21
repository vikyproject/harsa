<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Services\Knowledge\ExtractionException;
use App\Services\Knowledge\TextChunker;
use App\Services\Knowledge\TextExtractor;
use Illuminate\Console\Command;

class DocumentsExtract extends Command
{
    protected $signature = 'documents:extract
        {target : Nomor dokumen, atau lokasi berkas di dalam kontainer}
        {--show=3 : Jumlah potongan yang ditampilkan}
        {--raw : Tampilkan 1.000 karakter pertama teks hasil pembacaan}';

    protected $description = 'Memeriksa hasil pembacaan teks dan pemotongan sebuah dokumen (tanpa memanggil Gemini)';

    public function handle(TextExtractor $extractor, TextChunker $chunker): int
    {
        $target = (string) $this->argument('target');
        $document = null;

        if (ctype_digit($target)) {
            $document = Document::find((int) $target);
            if (! $document) {
                $this->error("Dokumen {$target} tidak ditemukan.");

                return self::FAILURE;
            }
            $this->line('Dokumen   : '.$document->title.' ('.($document->original_name ?: 'materi tulis').')');
            $this->line('Kategori  : '.$document->category.'  |  Akses: '.$document->access_level.'  |  Rahasia: '.($document->is_confidential ? 'ya' : 'tidak'));
        } elseif (! is_file($target)) {
            $this->error("Berkas tidak ditemukan: {$target}");

            return self::FAILURE;
        }

        try {
            $result = $document
                ? $extractor->extractDocument($document)
                : $extractor->extractFile($target, pathinfo($target, PATHINFO_EXTENSION));
            $chunks = $chunker->chunk($result['sections']);
        } catch (ExtractionException $e) {
            $this->error('Gagal dibaca: '.$e->getMessage());
            $this->line('(Pesan inilah yang akan tampil sebagai alasan "Gagal" di status indeks.)');

            return self::FAILURE;
        }

        $lengths = array_column($chunks, 'chars');
        $this->info('Jenis     : '.$result['type']);
        $this->info(sprintf(
            'Bagian    : %d (%s)',
            count($result['sections']),
            implode(', ', array_slice(array_map(fn ($s) => $s['label'] ?? 'tanpa label', $result['sections']), 0, 6)).(count($result['sections']) > 6 ? ', ...' : ''),
        ));
        $this->info('Karakter  : '.number_format($result['chars'], 0, ',', '.'));
        $this->info(sprintf(
            'Potongan  : %d (terpendek %d, rata-rata %d, terpanjang %d karakter)',
            count($chunks),
            min($lengths),
            (int) round(array_sum($lengths) / count($lengths)),
            max($lengths),
        ));
        $this->line('Perkiraan: '.max(1, (int) ceil(count($chunks) / 100)).' permintaan batch embedding ke Gemini.');

        foreach ($result['warnings'] as $warning) {
            $this->warn('Peringatan: '.$warning);
        }

        if ($this->option('raw')) {
            $this->newLine();
            $this->line('--- 1.000 karakter pertama ---');
            $this->line(mb_substr(implode("\n\n", array_column($result['sections'], 'text')), 0, 1000));
        }

        $show = max(0, (int) $this->option('show'));
        foreach (array_slice($chunks, 0, $show) as $chunk) {
            $this->newLine();
            $this->line(sprintf('--- Potongan %d%s (%d karakter) ---', $chunk['index'] + 1, $chunk['label'] ? ' · '.$chunk['label'] : '', $chunk['chars']));
            $this->line(mb_substr($chunk['content'], 0, 400).($chunk['chars'] > 400 ? ' ...' : ''));
        }

        return self::SUCCESS;
    }
}