<?php

namespace App\Http\Requests;

use App\Models\Document;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $document = $this->route('document');
        abort_if($document->event_id && ! $document->event, 404); // event-nya sudah dihapus

        Gate::authorize('update', $document);

        return true;
    }

    public function rules(): array
    {
        return [
            'category' => ['sometimes', 'required', 'string', 'max:100'],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'access_level' => ['sometimes', 'required', Rule::in(Document::ACCESS_LEVELS)],
            'is_confidential' => ['sometimes', 'boolean'],
            // Hanya untuk dokumen berupa materi tulis
            'content_text' => ['sometimes', 'required', 'string', 'max:200000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            /** @var Document $document */
            $document = $this->route('document');

            if ($this->input('access_level') === Document::ACCESS_PANITIA && $document->event_id === null) {
                $validator->errors()->add('access_level', 'Dokumen organisasi tidak bisa dibatasi untuk panitia event. Pilih Semua pengguna atau Pengurus.');
            }
            if ($this->has('content_text') && $document->file_path !== null) {
                $validator->errors()->add('content_text', 'Isi materi hanya bisa diubah pada dokumen berupa materi tulis.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'category.required' => 'Kategori wajib diisi.',
            'title.required' => 'Judul dokumen wajib diisi.',
            'access_level.in' => 'Tingkat akses tidak dikenal.',
            'content_text.required' => 'Isi materi tidak boleh kosong.',
            'content_text.max' => 'Isi materi terlalu panjang.',
        ];
    }
}