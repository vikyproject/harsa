<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreTournamentRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('manageTournament', $this->route('event'));

        return true;
    }

    public function rules(): array
    {
        $event = $this->route('event');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                // Nama turnamen unik di dalam satu event
                Rule::unique('tournaments', 'name')->where('event_id', $event->event_id),
            ],
            'game' => ['required', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama turnamen wajib diisi.',
            'name.max' => 'Nama turnamen maksimal 255 karakter.',
            'name.unique' => 'Event ini sudah punya turnamen dengan nama yang sama.',
            'game.required' => 'Nama gim wajib diisi.',
            'game.max' => 'Nama gim maksimal 100 karakter.',
        ];
    }
}