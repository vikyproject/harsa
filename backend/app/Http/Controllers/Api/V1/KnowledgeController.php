<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Services\DocumentAccess;
use App\Services\Gemini\EmbedQuota;
use App\Services\Gemini\GeminiClient;
use App\Services\Gemini\GeminiException;
use App\Services\Knowledge\KnowledgeAnswerer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

class KnowledgeController extends Controller
{
    public function __construct(
        private KnowledgeAnswerer $answerer,
        private GeminiClient $gemini,
        private DocumentAccess $access,
        private EmbedQuota $quota,
    ) {}

    /** Kesiapan layanan dan jumlah dokumen yang bisa dicari oleh pengguna ini. */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();

        $eligible = $this->access->restrict(Document::query(), $user)
            ->where('documents.is_confidential', false)
            ->where(fn ($query) => $query->whereNotNull('documents.file_path')->orWhereNotNull('documents.content_text'));

        $data = [
            'ai_ready' => $this->gemini->isConfigured() && $this->gemini->chatModel() !== null,
            'auto_index' => (bool) config('knowledge.auto_index'),
            // Dokumen yang boleh dilihat pengguna ini dan layak diindeks (bukan rahasia)
            'eligible_documents' => (clone $eligible)->count(),
            'indexed_documents' => (clone $eligible)->whereNotNull('documents.index_hash')->count(),
            'pending_documents' => (clone $eligible)->where('documents.index_status', Document::INDEX_ANTRE)->count(),
            'failed_documents' => (clone $eligible)->where('documents.index_status', Document::INDEX_GAGAL)->count(),
        ];

        // Jatah harian hanya untuk Admin (yang mengelola kunci dan kuota)
        if ($user->isAdmin()) {
            $data['quota'] = [
                'used' => $this->quota->used(),
                'limit' => $this->quota->limit(),
                'reset_time' => $this->quota->resetTimeJakarta(),
            ];
        }

        return response()->json(['data' => $data]);
    }

    /** Tanya jawab. Pertanyaan tidak disimpan di server. */
    public function ask(Request $request): JsonResponse
    {
        $user = $request->user();

        // Laju dihitung sebelum validasi, jadi permintaan asal-asalan pun ikut dibatasi
        $max = (int) config('knowledge.ask_per_minute');
        $key = 'knowledge-ask:'.$user->user_id;
        if ($max > 0) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return response()->json([
                    'message' => 'Terlalu banyak pertanyaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.',
                ], 429);
            }
            RateLimiter::hit($key, 60);
        }

        $maxQuestion = (int) config('knowledge.max_question_chars');
        $data = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:'.$maxQuestion],
            'history' => ['sometimes', 'array', 'max:'.((int) config('knowledge.history_turns') * 2)],
            'history.*.role' => ['required', Rule::in(['user', 'assistant'])],
            'history.*.text' => ['required', 'string', 'max:4000'],
            'event_id' => ['sometimes', 'nullable', 'integer', Rule::exists('events', 'event_id')->whereNull('deleted_at')],
        ], [
            'question.required' => 'Tulis pertanyaanmu.',
            'question.min' => 'Pertanyaan terlalu pendek.',
            'question.max' => "Pertanyaan maksimal {$maxQuestion} karakter.",
            'history.max' => 'Riwayat percakapan terlalu panjang.',
            'history.*.role.required' => 'Peran pada riwayat wajib diisi.',
            'history.*.role.in' => 'Peran pada riwayat harus user atau assistant.',
            'history.*.text.required' => 'Isi pesan pada riwayat wajib diisi.',
            'history.*.text.max' => 'Pesan pada riwayat terlalu panjang.',
            'event_id.exists' => 'Event tidak ditemukan.',
        ]);

        if (! $this->gemini->isConfigured() || ! $this->gemini->chatModel()) {
            return response()->json([
                'message' => $user->isAdmin()
                    ? 'Layanan AI belum dikonfigurasi. Isi GEMINI_API_KEY dan GEMINI_CHAT_MODEL di backend/.env.'
                    : 'Layanan AI belum dapat digunakan. Hubungi admin organisasi.',
            ], 503);
        }

        try {
            $result = $this->answerer->ask(
                $user,
                trim($data['question']),
                $data['history'] ?? [],
                $data['event_id'] ?? null,
            );
        } catch (GeminiException $e) {
            Log::warning('Tanya jawab Knowledge Base gagal', ['status' => $e->status, 'detail' => $e->detail]);

            // Pesan teknis (nama variabel, model) hanya untuk Admin
            $message = ($e->retryable || $user->isAdmin())
                ? $e->getMessage()
                : 'Layanan AI belum dapat digunakan saat ini. Hubungi admin organisasi.';

            return response()->json(['message' => $message], 503);
        }

        return response()->json(['data' => $result]);
    }
}