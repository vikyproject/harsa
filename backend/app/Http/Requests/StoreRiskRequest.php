<?php

namespace App\Http\Requests;

use App\Models\Risk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreRiskRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('event'));

        return true;
    }

    public function rules(): array
    {
        $event = $this->route('event');

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'string', 'max:100'],
            'likelihood' => ['required', 'integer', 'between:1,5'],
            'impact' => ['required', 'integer', 'between:1,5'],
            'mitigation' => ['nullable', 'string', 'max:2000'],
            // Penanggung jawab harus anggota panitia event ini
            'owner_id' => [
                'nullable',
                'integer',
                Rule::exists('committee_members', 'user_id')->where('event_id', $event->event_id),
            ],
            'status' => ['sometimes', Rule::in(Risk::STATUSES)],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Judul risiko wajib diisi.',
            'title.max' => 'Judul risiko maksimal 255 karakter.',
            'description.max' => 'Deskripsi maksimal 2000 karakter.',
            'category.max' => 'Kategori maksimal 100 karakter.',
            'likelihood.required' => 'Kemungkinan wajib dipilih.',
            'likelihood.integer' => 'Kemungkinan harus berupa angka 1 sampai 5.',
            'likelihood.between' => 'Kemungkinan harus antara 1 dan 5.',
            'impact.required' => 'Dampak wajib dipilih.',
            'impact.integer' => 'Dampak harus berupa angka 1 sampai 5.',
            'impact.between' => 'Dampak harus antara 1 dan 5.',
            'mitigation.max' => 'Rencana mitigasi maksimal 2000 karakter.',
            'owner_id.exists' => 'Penanggung jawab harus anggota panitia event ini.',
            'status.in' => 'Status tidak dikenal.',
        ];
    }
}