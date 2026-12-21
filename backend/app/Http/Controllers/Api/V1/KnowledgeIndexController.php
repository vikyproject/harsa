<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Services\Activity\ActivityEvents;
use App\Services\Gemini\GeminiClient;
use App\Services\Knowledge\DocumentIndexer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class KnowledgeIndexController extends Controller
{
    public function __construct(
        private DocumentIndexer $indexer,
        private GeminiClient $gemini,
        private ActivityEvents $activity,
    ) {}

    /** Indeks ulang satu dokumen. Admin dan sekretaris (pengelola dokumen). */
    public function store(Request $request, Document $document): DocumentResource
    {
        abort_if($document->event_id && ! $document->event, 404); // event-nya sudah dihapus
        Gate::authorize('update', $document);

        if ($document->is_confidential) {
            throw ValidationException::withMessages([
                'document' => ['Dokumen rahasia tidak diindeks. Lepas tanda rahasia dulu bila isinya boleh dibaca AI.'],
            ]);
        }
        if (! $this->gemini->isConfigured()) {
            throw ValidationException::withMessages([
                'document' => ['Layanan AI belum dikonfigurasi di server.'],
            ]);
        }

        $this->indexer->queue($document);
        $this->activity->indexRequested($document);

        $document->refresh()->load(['event:event_id,name', 'uploader:user_id,name']);
        $document->setAttribute('abilities', ['can_manage' => true]);

        return new DocumentResource($document);
    }

    /** Mengantrekan semua dokumen yang belum atau gagal diindeks. Hanya Admin. */
    public function all(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403, 'Hanya Admin yang dapat mengindeks semua dokumen sekaligus.');

        if (! $this->gemini->isConfigured()) {
            throw ValidationException::withMessages(['document' => ['Layanan AI belum dikonfigurasi di server.']]);
        }

        // Dibaca dulu semuanya: status dokumen berubah selama diantrekan
        $documents = Document::query()
            ->where('is_confidential', false)
            ->whereIn('index_status', [Document::INDEX_BELUM, Document::INDEX_GAGAL])
            ->where(fn ($query) => $query->whereNotNull('file_path')->orWhereNotNull('content_text'))
            ->where(fn ($query) => $query->whereNull('event_id')->orWhereHas('event'))
            ->orderBy('document_id')
            ->get();

        foreach ($documents as $document) {
            $this->indexer->queue($document);
        }

        if ($documents->isNotEmpty()) {
            $this->activity->indexAll($documents->count());
        }

        return response()->json(['data' => ['queued' => $documents->count()]]);
    }
}