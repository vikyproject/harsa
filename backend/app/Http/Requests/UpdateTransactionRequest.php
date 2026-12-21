<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\TransactionFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateTransactionRequest extends FormRequest
{
    use TransactionFields;

    public function authorize(): bool
    {
        $event = $this->route('transaction')->event;
        abort_if(! $event, 404); // event-nya sudah dihapus

        Gate::authorize('manageFinance', $event);

        return true;
    }

    /** Pengubahan mengirim semua kolom, sama seperti saat mencatat. */
    public function rules(): array
    {
        return $this->fieldRules($this->route('transaction')->event);
    }

    public function messages(): array
    {
        return $this->fieldMessages();
    }
}