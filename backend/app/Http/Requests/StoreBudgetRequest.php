<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreBudgetRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('manageFinance', $this->route('event'));

        return true;
    }

    public function rules(): array
    {
        $event = $this->route('event');

        return [
            'category' => [
                'required',
                'string',
                'max:100',
                // Satu kategori hanya sekali per event
                Rule::unique('budgets', 'category')->where('event_id', $event->event_id),
            ],
            'planned_amount' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'category.required' => 'Nama kategori wajib diisi.',
            'category.max' => 'Nama kategori maksimal 100 karakter.',
            'category.unique' => 'Kategori ini sudah ada di anggaran event ini.',
            'planned_amount.required' => 'Jumlah anggaran wajib diisi.',
            'planned_amount.numeric' => 'Jumlah anggaran harus berupa angka.',
            'planned_amount.min' => 'Jumlah anggaran tidak boleh negatif.',
            'planned_amount.max' => 'Jumlah anggaran terlalu besar.',
        ];
    }
}