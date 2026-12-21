<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Transaction */
class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'transaction_id' => $this->transaction_id,
            'event_id' => $this->event_id,
            'type' => $this->type,
            'category' => $this->category,
            'amount' => $this->amount, // teks dengan dua desimal
            'transaction_date' => $this->transaction_date?->format('Y-m-d'),
            'description' => $this->description,
            'status' => $this->status,
            'sponsorship_id' => $this->sponsorship_id,
            'sponsor' => $this->whenLoaded('sponsorship', fn () => $this->sponsorship ? [
                'sponsorship_id' => $this->sponsorship->sponsorship_id,
                'sponsor_id' => $this->sponsorship->sponsor_id,
                'name' => $this->sponsorship->sponsor?->name,
                'package_name' => $this->sponsorship->package_name,
            ] : null),
            // Bukti transaksi. Bila pengguna tidak berhak atas dokumennya, hanya id dan can_view yang dikirim.
            'proof' => $this->whenLoaded('proofDocument', function () {
                $document = $this->proofDocument;
                if (! $document) {
                    return null;
                }
                $canView = (bool) $this->resource->getAttribute('proof_can_view');

                return $canView ? [
                    'document_id' => $document->document_id,
                    'title' => $document->title,
                    'original_name' => $document->original_name,
                    'mime_type' => $document->mime_type,
                    'size_bytes' => $document->size_bytes,
                    'has_file' => $document->file_path !== null,
                    'can_view' => true,
                ] : [
                    'document_id' => $document->document_id,
                    'can_view' => false,
                ];
            }),
            'recorder' => $this->whenLoaded('recorder', fn () => $this->recorder ? [
                'user_id' => $this->recorder->user_id,
                'name' => $this->recorder->name,
            ] : null),
            'approver' => $this->whenLoaded('approver', fn () => $this->approver ? [
                'user_id' => $this->approver->user_id,
                'name' => $this->approver->name,
            ] : null),
            // Apa yang boleh dilakukan pengguna yang sedang login terhadap transaksi ini
            'abilities' => $this->resource->getAttribute('abilities'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}