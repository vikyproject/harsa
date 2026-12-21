<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\DocumentFile;
use App\Models\Document;
use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreDocumentRequest extends FormRequest
{
    use DocumentFile;

    public function authorize(): bool
    {
        $event = $this->filled('event_id') ? Event::find($this->input('event_id')) : null;

        // Event yang tidak ada akan ditolak oleh validasi (422), bukan di sini
        if ($this->filled('event_id') && ! $event) {
            return true;
        }

        Gate::authorize('create', [Document::class, $event]);

        return true;
    }

    public function rules(): array
    {
        return [
            'event_id' => [
                'nullable',
                'integer',
                'required_if:access_level,'.Document::ACCESS_PANITIA,
                Rule::exists('events', 'event_id')->whereNull('deleted_at'),
            ],
            'category' => ['required', 'string', 'max:100'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'access_level' => ['required', Rule::in(Document::ACCESS_LEVELS)],
            'is_confidential' => ['sometimes', 'boolean'],
            // Berkas atau materi tulis, salah satu
            'file' => ['nullable', 'required_without:content_text', 'prohibits:content_text', ...$this->fileRules()],
            'content_text' => ['nullable', 'required_without:file', 'string', 'max:200000'],
        ];
    }

    public function messages(): array
    {
        return [
            ...$this->fileMessages(),
            'event_id.required_if' => 'Dokumen untuk panitia event harus dikaitkan dengan sebuah event.',
            'event_id.exists' => 'Event tidak ditemukan.',
            'category.required' => 'Kategori wajib diisi.',
            'title.required' => 'Judul dokumen wajib diisi.',
            'access_level.required' => 'Tingkat akses wajib dipilih.',
            'access_level.in' => 'Tingkat akses tidak dikenal.',
            'file.required_without' => 'Pilih berkas, atau tulis isi materi.',
            'file.prohibits' => 'Pilih berkas atau tulis materi, tidak keduanya.',
            'content_text.required_without' => 'Pilih berkas, atau tulis isi materi.',
            'content_text.max' => 'Isi materi terlalu panjang.',
        ];
    }
}