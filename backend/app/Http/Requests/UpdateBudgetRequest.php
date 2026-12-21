<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateBudgetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('budget')->event;
        abort_if(! $event, 404); // event-nya sudah dihapus

        Gate::authorize('manageFinance', $event);

        return true;
    }

    public function rules(): array
    {
        return [
            'planned_amount' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'planned_amount.required' => 'Jumlah anggaran wajib diisi.',
            'planned_amount.numeric' => 'Jumlah anggaran harus berupa angka.',
            'planned_amount.min' => 'Jumlah anggaran tidak boleh negatif.',
            'planned_amount.max' => 'Jumlah anggaran terlalu besar.',
        ];
    }
}