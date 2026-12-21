<?php

namespace App\Http\Requests;

use App\Models\Tournament;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreTeamRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('tournament')->event;
        abort_if(! $event, 404);

        Gate::authorize('manageTournament', $event);

        return true;
    }

    public function rules(): array
    {
        $tournamentId = $this->route('tournament')->tournament_id;

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('teams', 'name')->where('tournament_id', $tournamentId),
            ],
            'captain_name' => ['nullable', 'string', 'max:255'],
            'seed' => [
                'nullable',
                'integer',
                'between:1,'.Tournament::MAX_TEAMS,
                Rule::unique('teams', 'seed')->where('tournament_id', $tournamentId),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama tim wajib diisi.',
            'name.max' => 'Nama tim maksimal 255 karakter.',
            'name.unique' => 'Turnamen ini sudah punya tim dengan nama yang sama.',
            'captain_name.max' => 'Nama kapten maksimal 255 karakter.',
            'seed.integer' => 'Nomor unggulan harus berupa angka.',
            'seed.between' => 'Nomor unggulan harus antara 1 dan '.Tournament::MAX_TEAMS.'.',
            'seed.unique' => 'Nomor unggulan ini sudah dipakai tim lain.',
        ];
    }
}