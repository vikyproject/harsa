<?php

namespace App\Http\Requests;

use App\Services\TeamImport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ImportTeamsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('tournament')->event;
        abort_if(! $event, 404); // event-nya sudah dihapus

        Gate::authorize('manageTournament', $event);

        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.TeamImport::MAX_FILE_KB, 'extensions:xlsx'],
            'preview' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Pilih berkas Excel (.xlsx) yang akan diimpor.',
            'file.file' => 'Berkas tidak dapat dibaca.',
            'file.uploaded' => 'Berkas gagal diunggah. Ukuran maksimal 2 MB.',
            'file.max' => 'Ukuran berkas maksimal 2 MB.',
            'file.extensions' => 'Berkas harus berformat .xlsx. Gunakan template yang tersedia.',
        ];
    }
}