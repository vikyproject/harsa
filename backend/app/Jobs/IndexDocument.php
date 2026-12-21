<?php

namespace App\Jobs;

use App\Models\Document;
use App\Services\Gemini\GeminiException;
use App\Services\Knowledge\DocumentIndexer;
use App\Services\Knowledge\ExtractionException;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class IndexDocument implements ShouldQueue
{
    use InteractsWithQueue, Queueable;

    /** Batas waktu satu putaran (detik). DB_QUEUE_RETRY_AFTER harus lebih besar dari ini. */
    public int $timeout = 280;

    /** Tanpa batas jumlah percobaan; berhenti lewat retryUntil(). */
    public int $tries = 0;

    /** Jeda antarpercobaan (detik) saat menunggu kuota: makin lama makin panjang. */
    private const LADDER = [60, 180, 600, 1800, 3600, 7200];

    public function __construct(public int $documentId) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDays(2);
    }

    public function handle(DocumentIndexer $indexer): void
    {
        $document = Document::withTrashed()->find($this->documentId);
        if (! $document) {
            return;
        }

        try {
            $result = $indexer->run($document, (int) config('knowledge.run_budget_seconds'));
        } catch (ExtractionException $e) {
            $indexer->fail($document, $e->getMessage());
            $this->resetWaits();

            return;
        } catch (GeminiException $e) {
            if ($e->retryable) {
                $this->waitLater($indexer, $document, null, $e->getMessage());

                return;
            }
            $indexer->fail($document, $e->getMessage());
            $this->resetWaits();

            return;
        }

        switch ($result['outcome']) {
            case DocumentIndexer::CONTINUE:
                $this->resetWaits();
                $this->release((int) ($result['delay'] ?? 2));
                break;
            case DocumentIndexer::WAIT:
                $this->waitLater($indexer, $document, $result['delay'] ?? null, $result['message'] ?? 'menunggu kuota Gemini');
                break;
            default:
                $this->resetWaits();
        }
    }

    /** Dipanggil bila tugas berhenti total: waktu habis, atau galat yang tidak terduga. */
    public function failed(Throwable $e): void
    {
        Log::error('Pengindeksan dokumen berhenti', ['document_id' => $this->documentId, 'error' => $e->getMessage()]);

        $document = Document::withTrashed()->find($this->documentId);
        if ($document) {
            app(DocumentIndexer::class)->fail(
                $document,
                'Pengindeksan berhenti sebelum selesai (waktu habis, atau kuota Gemini tidak kunjung tersedia). Klik Indeks ulang untuk mencoba lagi.'
            );
        }
    }

    private function waitLater(DocumentIndexer $indexer, Document $document, ?int $explicitDelay, string $reason): void
    {
        $store = Cache::store('file');
        $count = (int) $store->get($this->waitKey(), 0);
        $store->put($this->waitKey(), $count + 1, now()->addDay());

        $delay = max((int) $explicitDelay, self::LADDER[min($count, count(self::LADDER) - 1)]);

        $indexer->note($document, 'Menunggu: '.$reason.'. Dicoba lagi otomatis sekitar '.$this->human($delay).'.');
        $this->release($delay);
    }

    private function resetWaits(): void
    {
        Cache::store('file')->forget($this->waitKey());
    }

    private function waitKey(): string
    {
        return 'knowledge:waits:'.$this->documentId;
    }

    private function human(int $seconds): string
    {
        return $seconds < 3600
            ? max(1, (int) round($seconds / 60)).' menit lagi'
            : max(1, (int) round($seconds / 3600)).' jam lagi';
    }
}