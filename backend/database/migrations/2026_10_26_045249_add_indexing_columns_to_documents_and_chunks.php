<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            // Alasan gagal, atau catatan saat menunggu kuota atau ada peringatan
            $table->text('index_error')->nullable()->after('index_status');
            // Hash potongan yang sudah selesai diindeks. Kosong = belum bisa dicari.
            $table->char('index_hash', 40)->nullable()->after('index_error');
        });

        Schema::table('document_chunks', function (Blueprint $table) {
            $table->string('section_label', 100)->nullable()->after('chunk_index');
            // "Generasi" pengindeksan: potongan dari proses yang sama berbagi hash yang sama
            $table->char('source_hash', 40)->default('')->after('section_label');
            $table->unique(['document_id', 'source_hash', 'chunk_index'], 'document_chunks_generation_unique');
        });

        // Dilepas setelah indeks baru terpasang, karena kunci asing document_id masih membutuhkan satu indeks
        Schema::table('document_chunks', function (Blueprint $table) {
            $table->dropUnique(['document_id', 'chunk_index']);
        });
    }

    public function down(): void
    {
        Schema::table('document_chunks', function (Blueprint $table) {
            $table->unique(['document_id', 'chunk_index']);
        });

        Schema::table('document_chunks', function (Blueprint $table) {
            $table->dropUnique('document_chunks_generation_unique');
            $table->dropColumn(['section_label', 'source_hash']);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn(['index_error', 'index_hash']);
        });
    }
};