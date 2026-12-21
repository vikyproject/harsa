<?php

namespace App\Http\Requests;

use App\Models\CommitteeMember;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateCommitteeMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('event'));

        return true;
    }

    public function rules(): array
    {
        return [
            'division' => ['sometimes', 'nullable', 'string', 'max:100'],
            'position' => ['sometimes', 'required', Rule::in(CommitteeMember::POSITIONS)],
        ];
    }

    public function messages(): array
    {
        return [
            'division.max' => 'Nama divisi maksimal 100 karakter.',
            'position.required' => 'Jabatan wajib dipilih.',
            'position.in' => 'Jabatan tidak dikenal.',
        ];
    }
}