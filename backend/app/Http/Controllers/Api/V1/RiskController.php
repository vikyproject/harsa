<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRiskRequest;
use App\Http\Requests\UpdateRiskRequest;
use App\Http\Resources\RiskResource;
use App\Models\Event;
use App\Models\Risk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class RiskController extends Controller
{
    /**
     * Parameter: status (terbuka, dimitigasi, ditutup, atau "aktif" = belum ditutup), level (tinggi, sedang, rendah),
     * category, likelihood, impact (untuk sel matriks), q (judul, deskripsi, mitigasi), per_page.
     * Urutan: skor tertinggi dulu. Respons menyertakan "summary" untuk seluruh risiko event, tidak terpengaruh filter.
     */
    public function index(Request $request, Event $event): AnonymousResourceCollection
    {
        Gate::authorize('view', $event);

        $perPage = max(1, min($request->integer('per_page', 10), 100));

        $risks = $event->risks()
            ->with('owner:user_id,name')
            ->when($request->filled('status'), function (Builder $query) use ($request) {
                $status = $request->input('status');
                $status === 'aktif'
                    ? $query->where('status', '!=', Risk::STATUS_DITUTUP)
                    : $query->where('status', $status);
            })
            ->when($request->filled('level'), fn (Builder $query) => $this->applyLevel($query, $request->input('level')))
            ->when($request->filled('category'), fn (Builder $query) => $query->where('category', $request->input('category')))
            ->when($request->filled('likelihood'), fn (Builder $query) => $query->where('likelihood', $request->integer('likelihood')))
            ->when($request->filled('impact'), fn (Builder $query) => $query->where('impact', $request->integer('impact')))
            ->when($request->filled('q'), function (Builder $query) use ($request) {
                $term = '%'.$request->input('q').'%';
                $query->where(fn ($w) => $w
                    ->where('title', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhere('mitigation', 'like', $term));
            })
            ->orderByDesc('score')
            ->orderByDesc('risk_id')
            ->paginate($perPage);

        return RiskResource::collection($risks)->additional([
            'summary' => $this->summary($event),
            'abilities' => ['manage' => Gate::forUser($request->user())->allows('update', $event)],
        ]);
    }

    public function store(StoreRiskRequest $request, Event $event): JsonResponse
    {
        $risk = $event->risks()->create($request->validated());

        // Memuat ulang agar skor yang dihitung database ikut terbaca
        return (new RiskResource($risk->refresh()->load('owner:user_id,name')))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateRiskRequest $request, Risk $risk): RiskResource
    {
        $risk->update($request->validated());

        return new RiskResource($risk->refresh()->load('owner:user_id,name'));
    }

    public function destroy(Risk $risk): JsonResponse
    {
        $event = $risk->event;
        abort_if(! $event, 404);
        Gate::authorize('update', $event);

        $risk->delete();

        return response()->json(['message' => 'Risiko dihapus.']);
    }

    private function applyLevel(Builder $query, string $level): Builder
    {
        return match ($level) {
            Risk::LEVEL_TINGGI => $query->where('score', '>=', Risk::HIGH_FROM),
            Risk::LEVEL_SEDANG => $query->whereBetween('score', [Risk::MEDIUM_FROM, Risk::HIGH_FROM - 1]),
            Risk::LEVEL_RENDAH => $query->where('score', '<', Risk::MEDIUM_FROM),
            default => $query,
        };
    }

    /**
     * Ringkasan seluruh risiko event.
     * Matriks dan hitungan per tingkat hanya mencakup risiko yang belum ditutup; hitungan per status mencakup semuanya.
     */
    private function summary(Event $event): array
    {
        $all = $event->risks()->get(['likelihood', 'impact', 'score', 'status', 'category']);
        $active = $all->where('status', '!=', Risk::STATUS_DITUTUP);

        $statusCounts = array_fill_keys(Risk::STATUSES, 0);
        foreach ($all as $risk) {
            $statusCounts[$risk->status]++;
        }

        $levelCounts = [Risk::LEVEL_TINGGI => 0, Risk::LEVEL_SEDANG => 0, Risk::LEVEL_RENDAH => 0];
        foreach ($active as $risk) {
            $levelCounts[Risk::levelFor((int) $risk->score)]++;
        }

        // 25 sel matriks: kemungkinan 1-5 (baris) x dampak 1-5 (kolom)
        $matrix = [];
        for ($likelihood = 1; $likelihood <= 5; $likelihood++) {
            for ($impact = 1; $impact <= 5; $impact++) {
                $score = $likelihood * $impact;
                $matrix[] = [
                    'likelihood' => $likelihood,
                    'impact' => $impact,
                    'score' => $score,
                    'level' => Risk::levelFor($score),
                    'count' => $active->where('likelihood', $likelihood)->where('impact', $impact)->count(),
                ];
            }
        }

        return [
            'total' => $all->count(),
            'active_total' => $active->count(),
            'status_counts' => $statusCounts,
            'level_counts' => $levelCounts,
            'matrix' => $matrix,
            'categories' => $all->pluck('category')->filter()->unique()->sort()->values()->all(),
        ];
    }
}