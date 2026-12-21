<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_chunks', function (Blueprint $table) {
            $table->id('document_chunk_id');
            // Dihapus berantai bersama dokumennya
            $table->foreignId('document_id')->constrained('documents', 'document_id')->cascadeOnDelete();
            $table->unsignedInteger('chunk_index');
            $table->text('content');
            // Vektor dari Gemini, disimpan sebagai larik JSON. Diisi di Tahap 6.
            $table->json('embedding');
            // Misalnya gemini-embedding-001, agar bisa diindeks ulang bila model berganti
            $table->string('embedding_model', 100);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['document_id', 'chunk_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_chunks');
    }
};