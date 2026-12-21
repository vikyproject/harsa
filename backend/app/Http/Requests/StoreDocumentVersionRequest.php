<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\DocumentFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreDocumentVersionRequest extends FormRequest
{
    use DocumentFile;

    public function authorize(): bool
    {
        $document = $this->route('document');
        abort_if($document->event_id && ! $document->event, 404);

        Gate::authorize('update', $document);

        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', ...$this->fileRules()],
        ];
    }

    public function messages(): array
    {
        return [
            ...$this->fileMessages(),
            'file.required' => 'Pilih berkas untuk versi baru.',
        ];
    }
}