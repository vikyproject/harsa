<?php

namespace App\Http\Requests;

use App\Models\Risk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateRiskRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('risk')->event;
        abort_if(! $event, 404); // event-nya sudah dihapus

        Gate::authorize('update', $event);

        return true;
    }

    public function rules(): array
    {
        $eventId = $this->route('risk')->event_id;

        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'category' => ['sometimes', 'nullable', 'string', 'max:100'],
            'likelihood' => ['sometimes', 'required', 'integer', 'between:1,5'],
            'impact' => ['sometimes', 'required', 'integer', 'between:1,5'],
            'mitigation' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'owner_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('committee_members', 'user_id')->where('event_id', $eventId),
            ],
            'status' => ['sometimes', 'required', Rule::in(Risk::STATUSES)],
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
            'status.required' => 'Status wajib dipilih.',
            'status.in' => 'Status tidak dikenal.',
        ];
    }
}