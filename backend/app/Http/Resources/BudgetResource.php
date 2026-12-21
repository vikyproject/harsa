<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Budget */
class BudgetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $planned = $this->planned_amount;
        $spent = $this->resource->getAttribute('spent') ?? '0.00';

        return [
            'budget_id' => $this->budget_id,
            'event_id' => $this->event_id,
            'category' => $this->category,
            'planned_amount' => $planned,
            // Pengeluaran yang sudah disetujui untuk kategori ini
            'spent' => $spent,
            // Bisa negatif bila pengeluaran melebihi anggaran
            'remaining' => bcsub($planned, $spent, 2),
            'percent' => (float) $planned > 0 ? round((float) $spent / (float) $planned * 100, 1) : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}