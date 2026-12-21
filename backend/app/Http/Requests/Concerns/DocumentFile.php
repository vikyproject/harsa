<?php

namespace App\Http\Requests\Concerns;

trait DocumentFile
{
    /** Ukuran maksimal dalam kilobita: 20 MB, sesuai batas PHP di Docker. */
    protected const MAX_FILE_KB = 20480;

    protected const FILE_TYPES = 'pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,png,jpg,jpeg';

    protected function fileRules(): array
    {
        return ['file', 'max:'.self::MAX_FILE_KB, 'mimes:'.self::FILE_TYPES];
    }

    protected function fileMessages(): array
    {
        return [
            'file.file' => 'Berkas tidak dapat dibaca.',
            'file.uploaded' => 'Berkas gagal diunggah. Ukuran maksimal 20 MB.',
            'file.max' => 'Ukuran berkas maksimal 20 MB.',
            'file.mimes' => 'Jenis berkas tidak didukung. Gunakan PDF, Word, Excel, PowerPoint, teks, CSV, atau gambar PNG dan JPG.',
        ];
    }
}