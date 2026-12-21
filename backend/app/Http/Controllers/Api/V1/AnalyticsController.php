<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Analytics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AnalyticsController extends Controller
{
    /** Agregat lintas event. Parameter opsional: year. Admin melihat semua event, pengguna lain yang diikuti. */
    public function overview(Request $request, Analytics $analytics): JsonResponse
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2100'],
        ], [
            'year.integer' => 'Tahun harus berupa angka.',
            'year.between' => 'Tahun harus antara 2000 dan 2100.',
        ]);

        return response()->json(['data' => $analytics->overview($request->user(), isset($data['year']) ? (int) $data['year'] : null)]);
    }

    /** Analytics satu event: Admin dan panitia event itu. */
    public function event(Event $event, Analytics $analytics): JsonResponse
    {
        Gate::authorize('view', $event);

        return response()->json(['data' => $analytics->event($event)]);
    }
}