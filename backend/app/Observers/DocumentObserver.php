<?php

namespace App\Observers;

use App\Models\Document;
use App\Services\Knowledge\DocumentIndexer;

class DocumentObserver
{
    public function __construct(private DocumentIndexer $indexer) {}

    public function saved(Document $document): void
    {
        // Dokumen menjadi rahasia: potongannya dihapus agar tidak bisa dicari lagi
        if (! $document->wasRecentlyCreated && $document->wasChanged('is_confidential') && $document->is_confidential) {
            $this->indexer->purge($document);

            return;
        }

        if (! config('knowledge.auto_index') || $document->is_confidential) {
            return;
        }

        // Dokumen berkas dibuat dulu tanpa berkas lalu diisi; baru setelah ada isi layak diindeks
        if ($document->file_path === null && blank($document->content_text)) {
            return;
        }

        if ($document->wasRecentlyCreated || $document->wasChanged(['file_path', 'content_text', 'is_confidential'])) {
            $this->indexer->queue($document);
        }
    }

    public function deleted(Document $document): void
    {
        $this->indexer->purge($document);
    }
}