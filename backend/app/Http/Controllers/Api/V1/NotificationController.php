<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Alerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __invoke(Request $request, Alerts $alerts): JsonResponse
    {
        return response()->json(['data' => $alerts->for($request->user())]);
    }
}