<?php

namespace App\Services\Knowledge;

use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\User;
use App\Services\DocumentAccess;
use App\Services\Gemini\EmbedQuota;
use App\Services\Gemini\GeminiClient;
use App\Support\Vector;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class KnowledgeSearch
{
    /** Satu dokumen tidak boleh memenuhi seluruh konteks. */
    private const MAX_PER_DOCUMENT = 3;

    public function __construct(
        private GeminiClient $gemini,
        private DocumentAccess $access,
        private EmbedQuota $quota,
    ) {}

    /**
     * Dokumen yang sudah selesai diindeks DAN boleh dilihat pengguna ini. Inilah satu-satunya wilayah pencarian.
     *
     * @return Collection<int, Document> berkunci nomor dokumen
     */
    public function searchableDocuments(User $user, ?int $eventId = null): Collection
    {
        return $this->access->restrict(Document::query(), $user)
            ->where('documents.is_confidential', false)
            ->whereNotNull('documents.index_hash')
            ->when($eventId, fn ($query) => $query->where('documents.event_id', $eventId))
            ->select([
                'documents.document_id',
                'documents.event_id',
                'documents.title',
                'documents.category',
                'documents.current_version',
                'documents.file_path',
            ])
            ->with('event:event_id,name')
            ->get()
            ->keyBy('document_id');
    }

    /**
     * Mencari potongan yang paling mirip dengan $query.
     *
     * $raw = true mengabaikan ambang dan batas per dokumen (untuk menyetel ambang lewat perintah artisan).
     *
     * @return array{documents: int, considered: int, results: array<int, array{chunk_id: int, score: float, section: ?string, content: string, document: Document}>}
     */
    public function search(User $user, string $query, ?int $eventId = null, bool $raw = false, ?int $limit = null): array
    {
        $documents = $this->searchableDocuments($user, $eventId);
        if ($documents->isEmpty()) {
            return ['documents' => 0, 'considered' => 0, 'results' => []];
        }

        $vector = $this->gemini->embed($query, GeminiClient::TASK_QUERY);
        $this->quota->record(1);

        $topK = max(1, $limit ?? (int) config('knowledge.top_k'));
        $threshold = $raw ? -1.0 : (float) config('knowledge.min_similarity');
        $pool = $topK * 3;

        $candidates = [];
        $considered = 0;

        // Dibaca bertahap agar memori tetap kecil walau potongannya ribuan.
        // Hanya potongan generasi terkini (source_hash = index_hash) dari dokumen yang boleh dilihat.
        DB::table('document_chunks')
            ->join('documents', 'documents.document_id', '=', 'document_chunks.document_id')
            ->whereColumn('document_chunks.source_hash', 'documents.index_hash')
            ->whereIn('document_chunks.document_id', $documents->keys()->all())
            ->select('document_chunks.document_chunk_id', 'document_chunks.document_id', 'document_chunks.embedding')
            ->chunkById(400, function ($rows) use (&$candidates, &$considered, $vector, $threshold, $pool) {
                foreach ($rows as $row) {
                    $embedding = json_decode($row->embedding, true);
                    if (! is_array($embedding) || count($embedding) !== count($vector)) {
                        continue;
                    }

                    $considered++;
                    // Kedua vektor sudah dinormalkan, jadi hasil kali titik = kemiripan kosinus
                    $score = Vector::dot($vector, $embedding);
                    if ($score < $threshold) {
                        continue;
                    }

                    $candidates[] = [
                        'score' => $score,
                        'chunk_id' => (int) $row->document_chunk_id,
                        'document_id' => (int) $row->document_id,
                    ];
                }

                if (count($candidates) > $pool * 2) {
                    usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);
                    $candidates = array_slice($candidates, 0, $pool);
                }
            }, 'document_chunks.document_chunk_id', 'document_chunk_id');

        usort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);

        // Pilih yang terbaik: dekat dengan skor tertinggi, dan tidak didominasi satu dokumen
        $selected = [];
        $perDocument = [];
        $best = $candidates[0]['score'] ?? null;
        $margin = (float) config('knowledge.relative_margin');

        foreach ($candidates as $candidate) {
            if (count($selected) >= $topK) {
                break;
            }
            if (! $raw && $best !== null && $candidate['score'] < $best - $margin) {
                break; // daftar sudah terurut turun, sisanya pasti lebih rendah
            }
            $count = $perDocument[$candidate['document_id']] ?? 0;
            if (! $raw && $count >= self::MAX_PER_DOCUMENT) {
                continue;
            }
            $perDocument[$candidate['document_id']] = $count + 1;
            $selected[] = $candidate;
        }

        $chunks = $selected === []
            ? collect()
            : DocumentChunk::whereIn('document_chunk_id', array_column($selected, 'chunk_id'))
                ->get(['document_chunk_id', 'document_id', 'section_label', 'content'])
                ->keyBy('document_chunk_id');

        $results = [];
        foreach ($selected as $candidate) {
            $chunk = $chunks->get($candidate['chunk_id']);
            $document = $documents->get($candidate['document_id']);
            if (! $chunk || ! $document) {
                continue;
            }

            $results[] = [
                'chunk_id' => $candidate['chunk_id'],
                'score' => $candidate['score'],
                'section' => $chunk->section_label,
                'content' => $chunk->content,
                'document' => $document,
            ];
        }

        return ['documents' => $documents->count(), 'considered' => $considered, 'results' => $results];
    }
}