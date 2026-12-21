<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use App\Rules\MaxText;
use App\Rules\PhoneNumber;

class UpdateSponsorRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('sponsor'));

        return true;
    }

    public function rules(): array
    {
        $sponsor = $this->route('sponsor');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('sponsors', 'name')->ignore($sponsor->sponsor_id, 'sponsor_id')],
            'contact_person' => ['sometimes', 'nullable', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:13', new PhoneNumber],
            'notes' => ['sometimes', 'nullable', 'string', new MaxText(2000)],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama sponsor wajib diisi.',
            'name.unique' => 'Sponsor dengan nama ini sudah ada.',
            'email.email' => 'Format email tidak valid.',
            'phone.max' => 'Nomor telepon maksimal 50 karakter.',
        ];
    }
}