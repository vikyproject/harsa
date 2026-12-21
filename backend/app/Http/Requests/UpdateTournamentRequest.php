<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateTournamentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('tournament')->event;
        abort_if(! $event, 404); // event-nya sudah dihapus

        Gate::authorize('manageTournament', $event);

        return true;
    }

    /** Hanya nama dan gim. Status dan format tidak bisa diubah dari sini. */
    public function rules(): array
    {
        $tournament = $this->route('tournament');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('tournaments', 'name')
                    ->where('event_id', $tournament->event_id)
                    ->ignore($tournament->tournament_id, 'tournament_id'),
            ],
            'game' => ['sometimes', 'required', 'string', 'max:100'],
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