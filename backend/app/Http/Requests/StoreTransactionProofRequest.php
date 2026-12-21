<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\DocumentFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreTransactionProofRequest extends FormRequest
{
    use DocumentFile;

    public function authorize(): bool
    {
        $event = $this->route('transaction')->event;
        abort_if(! $event, 404); // event-nya sudah dihapus

        Gate::authorize('manageFinance', $event);

        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', ...$this->fileRules()],
        ];
    }

    public function messages(): array
    {
        return [
            ...$this->fileMessages(),
            'file.required' => 'Pilih berkas bukti transaksi.',
        ];
    }
}