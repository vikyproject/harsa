<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Rules\StrongPassword;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // hak akses dijaga oleh middleware "admin"
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', new StrongPassword],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_ANGGOTA])],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}