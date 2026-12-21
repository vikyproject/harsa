<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDocumentRequest;
use App\Http\Requests\StoreDocumentVersionRequest;
use App\Http\Requests\UpdateDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\DocumentVersionResource;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Transaction;
use App\Models\User;
use App\Services\DocumentAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DocumentController extends Controller
{
    public function __construct(private DocumentAccess $access) {}

    /**
     * Parameter: event_id, organisasi=1 (hanya dokumen tanpa event), category, access_level,
     * index_status, q (judul, deskripsi, kategori, nama berkas), per_page.
     * Respons menyertakan "summary" dan "categories" untuk dokumen yang boleh dilihat (tanpa filter kategori dan pencarian).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $perPage = max(1, min($request->integer('per_page', 10), 100));

        $base = $this->access->restrict(Document::query(), $user)
            ->when($request->filled('event_id'), fn ($query) => $query->where('documents.event_id', $request->integer('event_id')))
            ->when($request->boolean('organisasi'), fn ($query) => $query->whereNull('documents.event_id'));

        $counts = (clone $base)->selectRaw('documents.index_status, COUNT(*) as total')->groupBy('documents.index_status')->pluck('total', 'index_status');
        $statusCounts = [];
        foreach (Document::INDEX_STATUSES as $status) {
            $statusCounts[$status] = (int) ($counts[$status] ?? 0);
        }

        $categories = (clone $base)->distinct()->orderBy('documents.category')->pluck('documents.category');

        $documents = (clone $base)
            ->with(['event:event_id,name', 'uploader:user_id,name'])
            ->when($request->filled('category'), fn ($query) => $query->where('documents.category', $request->input('category')))
            ->when($request->filled('access_level'), fn ($query) => $query->where('documents.access_level', $request->input('access_level')))
            ->when($request->filled('index_status'), fn ($query) => $query->where('documents.index_status', $request->input('index_status')))
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->input('q').'%';
                $query->where(fn ($w) => $w
                    ->where('documents.title', 'like', $term)
                    ->orWhere('documents.description', 'like', $term)
                    ->orWhere('documents.category', 'like', $term)
                    ->orWhere('documents.original_name', 'like', $term));
            })
            ->orderByDesc('documents.updated_at')
            ->orderByDesc('documents.document_id')
            ->paginate($perPage);

        $documents->getCollection()->each(fn (Document $document) => $this->decorate($document, $user));

        return DocumentResource::collection($documents)->additional([
            'summary' => ['total' => array_sum($statusCounts), 'index_status_counts' => $statusCounts],
            'categories' => $categories,
        ]);
    }

    /** Berkas atau materi tulis, salah satu. */
    public function store(StoreDocumentRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $file = $request->file('file');
        $confidential = $request->boolean('is_confidential');
        $storedPath = null;

        try {
            $document = DB::transaction(function () use ($data, $file, $user, $confidential, &$storedPath) {
                $document = Document::create([
                    'event_id' => $data['event_id'] ?? null,
                    'category' => $data['category'],
                    'title' => $data['title'],
                    'description' => $data['description'] ?? null,
                    'content_text' => $data['content_text'] ?? null,
                    'current_version' => 1,
                    'access_level' => $data['access_level'],
                    'is_confidential' => $confidential,
                    'index_status' => $confidential ? Document::INDEX_DIKECUALIKAN : Document::INDEX_BELUM,
                    'uploaded_by' => $user->user_id,
                ]);

                if ($file) {
                    $storedPath = $this->saveVersion($document, $file, 1, $user);
                }

                return $document;
            });
        } catch (Throwable $e) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath); // jangan tinggalkan berkas yatim
            }
            throw $e;
        }

        return $this->respond($document, $user)->response()->setStatusCode(201);
    }

    public function show(Request $request, Document $document): DocumentResource
    {
        $this->authorizeView($document);

        return $this->respond($document, $request->user());
    }

    public function update(UpdateDocumentRequest $request, Document $document): DocumentResource
    {
        $data = $request->validated();

        if (array_key_exists('is_confidential', $data)) {
            $confidential = (bool) $data['is_confidential'];
            $data['is_confidential'] = $confidential;
            $data['index_status'] = $confidential
                ? Document::INDEX_DIKECUALIKAN
                : ($document->index_status === Document::INDEX_DIKECUALIKAN ? Document::INDEX_BELUM : $document->index_status);
        }

        // Isi materi berubah: perlu diindeks ulang oleh AI
        if (array_key_exists('content_text', $data) && ! $document->is_confidential && ! ($data['is_confidential'] ?? false)) {
            $data['index_status'] = Document::INDEX_BELUM;
            $data['indexed_at'] = null;
        }

        $document->update($data);

        return $this->respond($document, $request->user());
    }

    public function destroy(Document $document): JsonResponse
    {
        abort_if($document->event_id && ! $document->event, 404);
        Gate::authorize('delete', $document);

        if (Transaction::where('proof_document_id', $document->document_id)->exists()) {
            throw ValidationException::withMessages([
                'document' => ['Dokumen ini dipakai sebagai bukti transaksi sehingga tidak bisa dihapus. Lepaskan dari transaksinya dulu.'],
            ]);
        }

        $document->delete(); // soft delete: berkasnya tetap ada di server

        return response()->json(['message' => 'Dokumen dihapus.']);
    }

    /** Mengunduh berkas versi terkini. */
    public function download(Document $document): StreamedResponse
    {
        $this->authorizeView($document);
        abort_if(! $document->file_path, 404, 'Dokumen ini berupa materi tulis dan tidak punya berkas.');

        $response = $this->streamFile($document->file_path, $document->original_name);
        app(\App\Services\Activity\ActivityEvents::class)->documentDownloaded($document);

        return $response;
    }

    /** Mengunggah versi baru. Versi lama tetap tersimpan dan bisa diunduh. */
    public function storeVersion(StoreDocumentVersionRequest $request, Document $document): JsonResponse
    {
        $user = $request->user();

        if (! $document->file_path) {
            throw ValidationException::withMessages([
                'file' => ['Dokumen ini berupa materi tulis dan tidak punya berkas. Ubah isi materinya langsung.'],
            ]);
        }

        $file = $request->file('file');
        $next = $document->current_version + 1;
        $storedPath = null;

        try {
            DB::transaction(function () use ($document, $file, $next, $user, &$storedPath) {
                $storedPath = $this->saveVersion($document, $file, $next, $user);

                // Berkasnya berganti: perlu diindeks ulang oleh AI, kecuali dokumen rahasia
                if (! $document->is_confidential) {
                    $document->update(['index_status' => Document::INDEX_BELUM, 'indexed_at' => null]);
                }
            });
        } catch (Throwable $e) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }

        return $this->respond($document, $user)->response()->setStatusCode(201);
    }

    /** Riwayat versi, terbaru di atas. */
    public function versions(Document $document): AnonymousResourceCollection
    {
        $this->authorizeView($document);

        $versions = $document->versions()
            ->with('uploader:user_id,name')
            ->orderByDesc('version')
            ->get();

        $versions->each(fn (DocumentVersion $item) => $item->setAttribute('is_current', $item->version === $document->current_version));

        return DocumentVersionResource::collection($versions);
    }

    public function downloadVersion(Document $document, DocumentVersion $version): StreamedResponse
    {
        $this->authorizeView($document);
        abort_unless($version->document_id === $document->document_id, 404); // versi milik dokumen lain

        $response = $this->streamFile($version->file_path, $version->original_name);
        app(\App\Services\Activity\ActivityEvents::class)->documentDownloaded($document, $version);

        return $response;
    }

    // ---------------------------------------------------------------- pembantu

    private function authorizeView(Document $document): void
    {
        abort_if($document->event_id && ! $document->event, 404); // event-nya sudah dihapus
        Gate::authorize('view', $document);
    }

    private function streamFile(string $path, string $name): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404, 'Berkas tidak ditemukan di server.');

        return response()->streamDownload(function () use ($disk, $path): void {
            $stream = $disk->readStream($path);
            abort_unless(is_resource($stream), 404, 'Berkas tidak dapat dibaca di server.');

            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $name);
    }

    /** Menyimpan berkas, mencatat versinya, dan menjadikannya versi terkini. Mengembalikan lokasi berkas. */
    private function saveVersion(Document $document, UploadedFile $file, int $version, User $user): string
    {
        $size = $file->getSize();
        $mime = $file->getMimeType() ?: $file->getClientMimeType();
        $name = mb_substr(basename($file->getClientOriginalName()), 0, 255);

        $path = $file->store("documents/{$document->document_id}", 'local');

        $document->versions()->create([
            'version' => $version,
            'file_path' => $path,
            'original_name' => $name,
            'mime_type' => $mime,
            'size_bytes' => $size,
            'uploaded_by' => $user->user_id,
        ]);

        $document->update([
            'file_path' => $path,
            'original_name' => $name,
            'mime_type' => $mime,
            'size_bytes' => $size,
            'current_version' => $version,
        ]);

        return $path;
    }

    private function decorate(Document $document, User $user): Document
    {
        $document->setAttribute('abilities', ['can_manage' => $this->access->canManage($user, $document)]);

        return $document;
    }

    private function respond(Document $document, User $user): DocumentResource
    {
        $document->refresh()->load(['event:event_id,name', 'uploader:user_id,name']);

        return new DocumentResource($this->decorate($document, $user));
    }
}