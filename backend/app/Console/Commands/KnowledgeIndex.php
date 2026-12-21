<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Models\DocumentChunk;
use App\Services\Gemini\GeminiException;
use App\Services\Knowledge\DocumentIndexer;
use App\Services\Knowledge\ExtractionException;
use Illuminate\Console\Command;

class KnowledgeIndex extends Command
{
    protected $signature = 'knowledge:index {document : Nomor dokumen}';

    protected $description = 'Mengindeks satu dokumen langsung (tanpa antrean) ke Gemini';

    public function handle(DocumentIndexer $indexer): int
    {
        $document = Document::find((int) $this->argument('document'));
        if (! $document) {
            $this->error('Dokumen tidak ditemukan.');

            return self::FAILURE;
        }
        if ($document->is_confidential) {
            $this->error('Dokumen rahasia tidak diindeks.');

            return self::FAILURE;
        }

        $this->line('Dokumen: '.$document->title.' ('.($document->original_name ?: 'materi tulis').')');
        $indexer->queue($document); // menandai antre dan mengosongkan hash; tugasnya dijalankan di bawah

        try {
            do {
                $result = $indexer->run($document, 600);
                $this->line('  ... '.DocumentChunk::where('document_id', $document->document_id)->count().' potongan tersimpan');
            } while ($result['outcome'] === DocumentIndexer::CONTINUE);
        } catch (ExtractionException $e) {
            $indexer->fail($document, $e->getMessage());
            $this->error('Gagal: '.$e->getMessage());

            return self::FAILURE;
        } catch (GeminiException $e) {
            $this->error('Gemini: '.$e->getMessage());
            if ($e->detail) {
                $this->line('Rincian: '.$e->detail);
            }
            $this->warn('Status dokumen tetap "antre". Jalankan lagi nanti, hasil yang sudah tersimpan tidak diulang.');

            return self::FAILURE;
        }

        if ($result['outcome'] === DocumentIndexer::WAIT) {
            $this->warn('Berhenti: '.($result['message'] ?? 'menunggu kuota').'. Jalankan lagi nanti; potongan yang sudah tersimpan tidak diulang.');

            return self::FAILURE;
        }

        $document->refresh();
        $this->info(sprintf('Selesai. Status: %s, %d potongan.', $document->index_status, $document->chunks()->count()));

        return self::SUCCESS;
    }
}