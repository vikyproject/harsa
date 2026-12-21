<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Activity\ActivityEvents;
use App\Services\Gemini\GeminiException;
use App\Services\RiskAi\RiskAiAnalyzer;
use App\Services\RiskAi\RiskAiException;
use App\Services\RiskAi\RiskAiQuota;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class RiskAiController extends Controller
{
    /** Kesiapan layanan, sisa jatah, dan hasil tersimpan untuk keadaan event saat ini. Tidak memanggil Gemini. */
    public function show(Request $request, Event $event, RiskAiAnalyzer $analyzer, RiskAiQuota $quota): JsonResponse
    {
        Gate::authorize('update', $event);

        return response()->json(['data' => [
            'ready' => $analyzer->ready(),
            // Nama model hanya untuk Admin
            'model' => $request->user()->isAdmin() ? $analyzer->model() : null,
            'quota' => [
                'used' => $quota->used(),
                'limit' => $quota->limit(),
                'remaining' => $quota->remaining(),
                'reset_time' => $quota->resetTimeJakarta(),
            ],
            'result' => $analyzer->ready() ? $analyzer->cached($event) : null,
        ]]);
    }

    /** Menjalankan analisis. refresh=true memaksa analisis ulang walau hasil tersimpan masih berlaku. */
    public function store(Request $request, Event $event, RiskAiAnalyzer $analyzer, ActivityEvents $activity): JsonResponse
    {
        Gate::authorize('update', $event);
        @set_time_limit(100); // panggilan ke Gemini bisa lebih lama dari batas bawaan PHP

        try {
            $result = $analyzer->analyze($event, $request->user(), $request->boolean('refresh'));
        } catch (RiskAiException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status, $e->retryAfter ? ['Retry-After' => $e->retryAfter] : []);
        } catch (GeminiException $e) {
            // Isi data event tidak dicatat di log
            Log::warning('Analisis risiko AI gagal', ['event_id' => $event->event_id, 'status' => $e->status, 'detail' => $e->detail]);

            $message = ($e->retryable || $request->user()->isAdmin())
                ? $e->getMessage()
                : 'Analisis AI belum dapat digunakan saat ini. Hubungi admin organisasi.';

            return response()->json(['message' => $message], 503);
        }

        // Hanya panggilan baru ke Gemini yang dicatat; hasil tersimpan yang dipakai ulang tidak
        if (! ($result['meta']['cached'] ?? false)) {
            $activity->riskAnalysis($event, count($result['suggestions']), $analyzer->model());
        }

        return response()->json(['data' => $result]);
    }
}