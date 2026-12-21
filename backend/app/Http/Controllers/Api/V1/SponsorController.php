<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSponsorRequest;
use App\Http\Requests\UpdateSponsorRequest;
use App\Http\Resources\SponsorResource;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SponsorController extends Controller
{
    /** Kesepakatan berstatus deal di event yang belum dihapus. */
    private function dealScope(): \Closure
    {
        return fn ($query) => $query->where('status', Sponsorship::STATUS_DEAL)->whereHas('event');
    }

    /**
     * Parameter: q (nama atau kontak), deal=1 (hanya yang pernah deal), event_id (pernah deal di event itu),
     * sort=nilai|event|nama (bawaan nama), per_page.
     * Respons menyertakan "summary" untuk seluruh data, tidak terpengaruh filter.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Sponsor::class);

        $perPage = max(1, min($request->integer('per_page', 10), 100));
        $scope = $this->dealScope();

        $query = Sponsor::query()
            ->withCount(['sponsorships as deal_events_count' => $scope])
            ->withSum(['sponsorships as deal_total_value' => $scope], 'value')
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->input('q').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('contact_person', 'like', $term));
            })
            ->when($request->boolean('deal'), fn ($q) => $q->whereHas('sponsorships', $scope))
            ->when($request->filled('event_id'), function ($q) use ($request) {
                $eventId = $request->integer('event_id');
                $q->whereHas('sponsorships', fn ($s) => $s
                    ->where('event_id', $eventId)
                    ->where('status', Sponsorship::STATUS_DEAL));
            });

        match ($request->input('sort')) {
            'nilai' => $query->orderByDesc('deal_total_value')->orderBy('name'),
            'event' => $query->orderByDesc('deal_events_count')->orderBy('name'),
            default => $query->orderBy('name'),
        };

        $sponsors = $query->paginate($perPage);

        // Event terakhir yang didukung masing-masing sponsor (berdasarkan tanggal mulai event)
        $latest = Sponsorship::query()
            ->join('events', 'events.event_id', '=', 'sponsorships.event_id')
            ->whereNull('events.deleted_at')
            ->where('sponsorships.status', Sponsorship::STATUS_DEAL)
            ->whereIn('sponsorships.sponsor_id', $sponsors->getCollection()->pluck('sponsor_id'))
            ->orderByDesc('events.start_date')
            ->get(['sponsorships.sponsor_id', 'events.event_id', 'events.name', 'events.start_date'])
            ->unique('sponsor_id')
            ->keyBy('sponsor_id');

        $sponsors->getCollection()->each(
            fn (Sponsor $sponsor) => $sponsor->setAttribute('last_deal_event', $latest->get($sponsor->sponsor_id))
        );

        return SponsorResource::collection($sponsors)->additional(['summary' => $this->summary()]);
    }

    /** Angka ringkasan seluruh kesepakatan deal (di event yang belum dihapus). */
    private function summary(): array
    {
        $deals = Sponsorship::query()
            ->where('status', Sponsorship::STATUS_DEAL)
            ->whereHas('event');

        return [
            'sponsor_count' => (clone $deals)->distinct()->count('sponsor_id'),
            'deal_count' => (clone $deals)->count(),
            'event_count' => (clone $deals)->distinct()->count('event_id'),
            'total_deal_value' => number_format((float) (clone $deals)->sum('value'), 2, '.', ''),
            // Sponsor yang mendukung lebih dari satu event
            'repeat_count' => (clone $deals)->select('sponsor_id')
                ->groupBy('sponsor_id')
                ->havingRaw('COUNT(*) >= 2')
                ->get()
                ->count(),
        ];
    }

    public function store(StoreSponsorRequest $request): JsonResponse
    {
        $sponsor = Sponsor::create($request->validated());

        return (new SponsorResource($sponsor))->response()->setStatusCode(201);
    }

    /** Detail sponsor beserta riwayat dukungannya di semua event yang masih ada. */
    public function show(Sponsor $sponsor): SponsorResource
    {
        Gate::authorize('view', $sponsor);

        $scope = $this->dealScope();
        $sponsor->loadCount(['sponsorships as deal_events_count' => $scope]);
        $sponsor->loadSum(['sponsorships as deal_total_value' => $scope], 'value');

        $history = $sponsor->sponsorships()
            ->whereHas('event')
            ->with('event')
            ->get()
            ->sortByDesc(fn (Sponsorship $item) => $item->event->start_date)
            ->values();
        $sponsor->setRelation('sponsorships', $history);

        return new SponsorResource($sponsor);
    }

    public function update(UpdateSponsorRequest $request, Sponsor $sponsor): SponsorResource
    {
        $sponsor->update($request->validated());

        return new SponsorResource($sponsor->refresh());
    }

    public function destroy(Sponsor $sponsor): JsonResponse
    {
        Gate::authorize('delete', $sponsor);

        if ($sponsor->sponsorships()->exists()) {
            throw ValidationException::withMessages([
                'sponsor' => ['Sponsor ini sudah pernah punya kesepakatan sehingga tidak bisa dihapus.'],
            ]);
        }

        $sponsor->delete();

        return response()->json(['message' => 'Sponsor dihapus.']);
    }
}