<?php

namespace App\Http\Requests;

use App\Models\Sponsor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use App\Rules\MaxText;
use App\Rules\PhoneNumber;

class StoreSponsorRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('create', Sponsor::class);

        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('sponsors', 'name')],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:13', new PhoneNumber],
            'notes' => ['nullable', 'string', new MaxText(2000)],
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