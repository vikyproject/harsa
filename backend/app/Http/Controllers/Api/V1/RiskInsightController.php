<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\RiskInsights;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class RiskInsightController extends Controller
{
    /** Pemeriksaan risiko berbasis aturan. Hanya yang berhak mengelola risiko: Admin, ketua, dan koordinator. */
    public function __invoke(Event $event, RiskInsights $insights): JsonResponse
    {
        Gate::authorize('update', $event);

        return response()->json(['data' => $insights->for($event)]);
    }
}