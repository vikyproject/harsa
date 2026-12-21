<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id('document_id');
            // Kosong untuk dokumen organisasi (SOP umum, panduan, dan sebagainya)
            $table->foreignId('event_id')->nullable()->constrained('events', 'event_id')->cascadeOnDelete();
            $table->string('category', 100);
            $table->string('title');
            $table->text('description')->nullable();
            // Isi materi yang ditulis langsung (SOP, FAQ). Kosong bila dokumennya berupa berkas.
            $table->longText('content_text')->nullable();
            // Berkas versi terkini
            $table->string('file_path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedInteger('current_version')->default(1);
            $table->enum('access_level', ['semua_pengguna', 'panitia_event', 'pengurus'])->default('panitia_event');
            // Dokumen rahasia tidak dibaca dan tidak diindeks oleh AI
            $table->boolean('is_confidential')->default(false);
            $table->enum('index_status', ['belum', 'antre', 'terindeks', 'gagal', 'dikecualikan'])->default('belum');
            $table->timestamp('indexed_at')->nullable();
            $table->foreignId('uploaded_by')->constrained('users', 'user_id')->restrictOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['event_id', 'index_status']);
            $table->index('category');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};