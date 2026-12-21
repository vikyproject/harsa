<?php

namespace App\Http\Requests;

use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use App\Rules\MaxText;

class StoreEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Dicek sebelum validasi, supaya yang tidak berhak langsung mendapat 403
        Gate::authorize('create', Event::class);

        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', new MaxText(5000)],
            'location' => ['nullable', 'string', 'max:255'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'ketua_id' => ['required', 'integer', Rule::exists('users', 'user_id')->where('is_active', true)],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama event wajib diisi.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'start_date.date_format' => 'Format tanggal mulai harus YYYY-MM-DD.',
            'end_date.required' => 'Tanggal selesai wajib diisi.',
            'end_date.date_format' => 'Format tanggal selesai harus YYYY-MM-DD.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'ketua_id.required' => 'Ketua event wajib dipilih.',
            'ketua_id.exists' => 'Ketua yang dipilih tidak ditemukan atau akunnya nonaktif.',
        ];
    }
}