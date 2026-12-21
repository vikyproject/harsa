<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\TransactionLog */
class TransactionLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'transaction_log_id' => $this->transaction_log_id,
            'action' => $this->action,
            // dibuat: gambaran transaksi; diubah: { kolom: { dari, ke } }; disetujui atau ditolak: { catatan }
            'changes' => $this->changes,
            'user' => $this->whenLoaded('user', fn () => $this->user ? [
                'user_id' => $this->user->user_id,
                'name' => $this->user->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}