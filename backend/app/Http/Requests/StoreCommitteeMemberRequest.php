<?php

namespace App\Http\Requests;

use App\Models\CommitteeMember;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreCommitteeMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('event'));

        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', Rule::exists('users', 'user_id')->where('is_active', true)],
            'division' => ['nullable', 'string', 'max:100'],
            'position' => ['required', Rule::in(CommitteeMember::POSITIONS)],
        ];
    }

    public function messages(): array
    {
        return [
            'user_id.required' => 'Pengguna wajib dipilih.',
            'user_id.exists' => 'Pengguna tidak ditemukan atau akunnya nonaktif.',
            'division.max' => 'Nama divisi maksimal 100 karakter.',
            'position.required' => 'Jabatan wajib dipilih.',
            'position.in' => 'Jabatan tidak dikenal.',
        ];
    }
}