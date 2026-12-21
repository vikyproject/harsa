<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\EventFinance;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class FinancialSummaryController extends Controller
{
    public function __invoke(Event $event, EventFinance $finance): JsonResponse
    {
        Gate::authorize('view', $event);

        return response()->json(['data' => $finance->summary($event)]);
    }
}