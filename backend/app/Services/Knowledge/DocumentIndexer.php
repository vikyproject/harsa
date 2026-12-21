<?php

namespace App\Services\Knowledge;

use App\Jobs\IndexDocument;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Services\Gemini\EmbedQuota;
use App\Services\Gemini\GeminiClient;
use App\Services\Gemini\GeminiException;
use Illuminate\Support\Facades\DB;

class DocumentIndexer
{
    public const DONE = 'done';

    /** Masih ada potongan yang tersisa; lanjutkan di putaran berikutnya. */
    public const CONTINUE = 'continue';

    /** Terhenti karena jatah (harian atau laju); coba lagi nanti. */
    public const WAIT = 'wait';

    public function __construct(
        private GeminiClient $gemini,
        private TextExtractor $extractor,
        private TextChunker $chunker,
        private EmbedQuota $quota,
    ) {}

    // ---------------------------------------------------------------- antrean

    /**
     * Menjadwalkan pengindeksan. Hash dikosongkan: sampai selesai, isi dokumen tidak bisa dicari,
     * sehingga isi versi lama tidak pernah dipakai menjawab.
     */
    public function queue(Document $document): void
    {
        $this->setState($document->document_id, [
            'index_status' => Document::INDEX_ANTRE,
            'index_error' => null,
            'index_hash' => null,
        ]);

        IndexDocument::dispatch($document->document_id)->afterCommit();
    }

    /** Menghapus semua potongan dokumen dan membuatnya tidak bisa dicari. */
    public function purge(Document $document): void
    {
        DocumentChunk::where('document_id', $document->document_id)->delete();
        $this->setState($document->document_id, ['index_hash' => null]);
    }

    public function fail(Document $document, string $message): void
    {
        $this->setState($document->document_id, [
            'index_status' => Document::INDEX_GAGAL,
            'index_error' => mb_substr($message, 0, 500),
            'index_hash' => null,
        ]);
    }

    /** Catatan sementara (misalnya menunggu kuota) tanpa mengubah status. */
    public function note(Document $document, string $message): void
    {
        $this->setState($document->document_id, ['index_error' => mb_substr($message, 0, 500)]);
    }

    /** Menulis status tanpa memicu pengamat dan tanpa mengubah "diperbarui" milik dokumen. */
    private function setState(int $documentId, array $values): void
    {
        DB::table('documents')->where('document_id', $documentId)->update($values);
    }

    // ---------------------------------------------------------------- pengindeksan

    /**
     * Mengindeks sebuah dokumen hingga selesai atau sampai anggaran waktu habis.
     * Hasil tiap batch langsung disimpan, sehingga putaran berikutnya melanjutkan tanpa mengulang.
     *
     * @return array{outcome: string, delay?: int, message?: string}
     *
     * @throws ExtractionException alasan gagal yang pasti (berkas tidak terbaca, tidak didukung, terlalu panjang)
     * @throws GeminiException galat dari Gemini; $e->retryable menentukan perlu dicoba lagi atau tidak
     */
    public function run(Document $document, int $budgetSeconds): array
    {
        $started = microtime(true);
        $document->refresh();

        // Dokumen sudah dihapus, atau event-nya dihapus: bersihkan
        if ($document->trashed() || ($document->event_id && ! $document->event)) {
            $this->purge($document);

            return ['outcome' => self::DONE];
        }

        // Dokumen rahasia tidak pernah dikirim
        if ($document->is_confidential) {
            $this->purge($document);
            $this->setState($document->document_id, ['index_status' => Document::INDEX_DIKECUALIKAN, 'index_error' => null]);

            return ['outcome' => self::DONE];
        }

        if (! $this->gemini->isConfigured()) {
            throw new ExtractionException('Layanan AI belum dikonfigurasi (GEMINI_API_KEY kosong).');
        }

        $extracted = $this->extractor->extractDocument($document);
        $chunks = $this->chunker->chunk($extracted['sections']);
        if ($chunks === []) {
            throw new ExtractionException('Dokumen ini tidak menghasilkan potongan teks.');
        }

        $eventName = $document->event?->name;
        $texts = [];
        foreach ($chunks as $chunk) {
            $texts[$chunk['index']] = $this->embedText($document, $eventName, $chunk);
        }

        $hash = $this->hash($document, $eventName, $chunks);

        // Potongan yang sudah tersimpan untuk "generasi" ini dilewati (melanjutkan, bukan mengulang)
        $done = DocumentChunk::where('document_id', $document->document_id)
            ->where('source_hash', $hash)
            ->pluck('chunk_index')
            ->all();
        $remaining = array_values(array_filter($chunks, fn (array $chunk) => ! in_array($chunk['index'], $done, true)));

        $model = $this->gemini->embeddingModel();
        $batchSize = max(1, (int) config('knowledge.embed_batch'));
        $batches = array_chunk($remaining, $batchSize);

        foreach ($batches as $number => $batch) {
            if (microtime(true) - $started >= $budgetSeconds) {
                return ['outcome' => self::CONTINUE, 'delay' => 2];
            }

            if (! $this->quota->allows(count($batch))) {
                return [
                    'outcome' => self::WAIT,
                    'delay' => $this->quota->secondsUntilReset(),
                    'message' => 'jatah harian embedding habis, dilanjutkan setelah kuota direset (sekitar pukul '.$this->quota->resetTimeJakarta().' WIB)',
                ];
            }

            $vectors = $this->gemini->embedMany(
                array_map(fn (array $chunk) => $texts[$chunk['index']], $batch),
                GeminiClient::TASK_DOCUMENT,
            );

            $rows = [];
            foreach ($batch as $i => $chunk) {
                $rows[] = [
                    'document_id' => $document->document_id,
                    'chunk_index' => $chunk['index'],
                    'section_label' => $chunk['label'],
                    'source_hash' => $hash,
                    'content' => $chunk['content'],
                    'embedding' => json_encode($vectors[$i]),
                    'embedding_model' => $model,
                    'created_at' => now(),
                ];
            }
            DocumentChunk::insertOrIgnore($rows);
            $this->quota->record(count($batch));

            // Pengatur laju: jeda sesuai batas token per menit sebelum batch berikutnya
            if ($number < count($batches) - 1) {
                $pause = $this->pauseSeconds($batch, $texts);
                if ($pause > 0) {
                    if ((microtime(true) - $started) + $pause >= $budgetSeconds) {
                        return ['outcome' => self::CONTINUE, 'delay' => $pause];
                    }
                    sleep($pause);
                }
            }
        }

        $this->complete($document, $hash, $extracted['warnings']);

        return ['outcome' => self::DONE];
    }

    private function complete(Document $document, string $hash, array $warnings): void
    {
        DB::transaction(function () use ($document, $hash, $warnings) {
            // Potongan dari generasi lain (isi lama) dibuang setelah yang baru lengkap
            DocumentChunk::where('document_id', $document->document_id)->where('source_hash', '!=', $hash)->delete();

            $this->setState($document->document_id, [
                'index_status' => Document::INDEX_TERINDEKS,
                'index_hash' => $hash,
                'indexed_at' => now(),
                'index_error' => $warnings === [] ? null : mb_substr('Catatan: '.implode(' ', $warnings), 0, 500),
            ]);
        });
    }

    /** Teks yang dikirim untuk embedding: potongan beserta judul, kategori, event, dan bagiannya agar konteks terbawa. */
    private function embedText(Document $document, ?string $eventName, array $chunk): string
    {
        $head = ['Judul: '.$document->title, 'Kategori: '.$document->category];
        if ($eventName) {
            $head[] = 'Event: '.$eventName;
        }
        if ($chunk['label']) {
            $head[] = 'Bagian: '.$chunk['label'];
        }

        return implode("\n", $head)."\n\n".$chunk['content'];
    }

    /** Pengenal satu "generasi" pengindeksan: berubah bila isi, judul, kategori, event, model, atau dimensi berubah. */
    private function hash(Document $document, ?string $eventName, array $chunks): string
    {
        return sha1(json_encode([
            $this->gemini->embeddingModel(),
            $this->gemini->embeddingDimensions(),
            $document->title,
            $document->category,
            $eventName,
            array_map(fn (array $chunk) => [$chunk['label'], $chunk['content']], $chunks),
        ], JSON_UNESCAPED_UNICODE));
    }

    private function pauseSeconds(array $batch, array $texts): int
    {
        $perToken = max(1, (int) config('knowledge.chars_per_token'));
        $tpm = (int) config('knowledge.embed_tokens_per_minute');
        if ($tpm <= 0) {
            return 0;
        }

        $tokens = 0;
        foreach ($batch as $chunk) {
            $tokens += (int) ceil(mb_strlen($texts[$chunk['index']]) / $perToken);
        }

        return (int) ceil($tokens / $tpm * 60);
    }
}