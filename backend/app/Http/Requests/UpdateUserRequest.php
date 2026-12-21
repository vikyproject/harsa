<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Rules\StrongPassword;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // hak akses dijaga oleh middleware "admin"
    }

    public function rules(): array
    {
        /** @var User $target */
        $target = $this->route('user');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target->user_id, 'user_id')],
            'role' => ['sometimes', 'required', Rule::in([User::ROLE_ADMIN, User::ROLE_ANGGOTA])],
            // Diisi hanya bila admin mengatur ulang kata sandi
            'password' => ['sometimes', 'nullable', 'string', new StrongPassword],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}