<?php

namespace App\Services;

use App\Models\Document;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class DocumentStorage
{
    /**
     * Membuat dokumen baru dari satu berkas (versi 1).
     * $attributes memuat event_id, category, title, access_level, dan seterusnya.
     */
    public function createFromUpload(UploadedFile $file, array $attributes, User $user): Document
    {
        $path = null;

        try {
            return DB::transaction(function () use ($file, $attributes, $user, &$path) {
                $size = $file->getSize();
                $mime = $file->getMimeType() ?: $file->getClientMimeType();
                $name = mb_substr(basename($file->getClientOriginalName()), 0, 255);

                $document = Document::create([
                    ...$attributes,
                    'current_version' => 1,
                    'uploaded_by' => $user->user_id,
                ]);

                $path = $file->store("documents/{$document->document_id}", 'local');

                $document->versions()->create([
                    'version' => 1,
                    'file_path' => $path,
                    'original_name' => $name,
                    'mime_type' => $mime,
                    'size_bytes' => $size,
                    'uploaded_by' => $user->user_id,
                ]);

                $document->update([
                    'file_path' => $path,
                    'original_name' => $name,
                    'mime_type' => $mime,
                    'size_bytes' => $size,
                ]);

                return $document;
            });
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path); // jangan tinggalkan berkas yatim
            }
            throw $e;
        }
    }
}