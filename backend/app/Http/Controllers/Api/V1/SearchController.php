<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\GlobalSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __invoke(Request $request, GlobalSearch $search): JsonResponse
    {
        // Spasi di awal dan akhir tidak dihitung
        $request->merge(['q' => trim((string) $request->input('q', ''))]);

        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ], [
            'q.required' => 'Tulis kata kunci pencarian.',
            'q.min' => 'Kata kunci minimal 2 huruf.',
            'q.max' => 'Kata kunci maksimal 100 karakter.',
        ]);

        return response()->json(['data' => $search->search($request->user(), $data['q'])]);
    }
}