<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class LinkTransactionProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('transaction')->event;
        abort_if(! $event, 404);

        Gate::authorize('manageFinance', $event);

        return true;
    }

    public function rules(): array
    {
        return [
            'document_id' => ['required', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'document_id.required' => 'Pilih dokumen bukti.',
            'document_id.integer' => 'Dokumen tidak valid.',
        ];
    }
}