<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_versions', function (Blueprint $table) {
            $table->id('document_version_id');
            $table->foreignId('document_id')->constrained('documents', 'document_id')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size_bytes');
            $table->foreignId('uploaded_by')->constrained('users', 'user_id')->restrictOnDelete();
            // Riwayat versi tidak pernah diubah, jadi hanya created_at
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['document_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_versions');
    }
};