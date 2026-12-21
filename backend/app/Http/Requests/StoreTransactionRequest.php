<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\TransactionFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreTransactionRequest extends FormRequest
{
    use TransactionFields;

    public function authorize(): bool
    {
        Gate::authorize('manageFinance', $this->route('event'));

        return true;
    }

    public function rules(): array
    {
        return $this->fieldRules($this->route('event'));
    }

    public function messages(): array
    {
        return $this->fieldMessages();
    }
}