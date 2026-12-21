<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSponsorshipRequest;
use App\Http\Requests\UpdateSponsorshipRequest;
use App\Http\Resources\SponsorshipResource;
use App\Models\Event;
use App\Models\Sponsorship;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SponsorshipController extends Controller
{
    /** Semua kesepakatan sponsor sebuah event (jumlahnya kecil, tanpa penomoran halaman). */
    public function index(Event $event): AnonymousResourceCollection
    {
        Gate::authorize('view', $event);

        $items = $event->sponsorships()
            ->with('sponsor:sponsor_id,name,contact_person')
            ->orderBy('sponsorship_id')
            ->get();

        $counts = array_fill_keys(Sponsorship::STATUSES, 0);
        $dealTotal = '0.00';
        foreach ($items as $item) {
            $counts[$item->status]++;
            if ($item->status === Sponsorship::STATUS_DEAL) {
                $dealTotal = bcadd($dealTotal, $item->value, 2);
            }
        }

        return SponsorshipResource::collection($items)->additional([
            'summary' => [
                'total' => $items->count(),
                'status_counts' => $counts,
                'deal_total_value' => $dealTotal,
            ],
        ]);
    }

    public function store(StoreSponsorshipRequest $request, Event $event): JsonResponse
    {
        $sponsorship = $event->sponsorships()->create($request->validated());

        return (new SponsorshipResource($sponsorship->load('sponsor:sponsor_id,name,contact_person')))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateSponsorshipRequest $request, Sponsorship $sponsorship): SponsorshipResource
    {
        $sponsorship->update($request->validated());

        return new SponsorshipResource($sponsorship->refresh()->load('sponsor:sponsor_id,name,contact_person'));
    }

    public function destroy(Sponsorship $sponsorship): JsonResponse
    {
        $event = $sponsorship->event;
        abort_if(! $event, 404);
        Gate::authorize('update', $event);

        // Termasuk transaksi yang sudah dihapus lunak, karena database tetap menyimpannya
        if (Transaction::withTrashed()->where('sponsorship_id', $sponsorship->sponsorship_id)->exists()) {
            throw ValidationException::withMessages([
                'sponsorship' => ['Kesepakatan ini sudah dicatat sebagai pemasukan sehingga tidak bisa dihapus.'],
            ]);
        }

        $sponsorship->delete();

        return response()->json(['message' => 'Kesepakatan sponsor dihapus.']);
    }
}