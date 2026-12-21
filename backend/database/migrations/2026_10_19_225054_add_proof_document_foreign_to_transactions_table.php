<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kolom proof_document_id sudah ada sejak Langkah 4.6; di sini baru dihubungkan ke documents.
        // Bila dokumennya terhapus permanen, kolom ini dikosongkan dan transaksinya tetap ada.
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreign('proof_document_id')
                ->references('document_id')
                ->on('documents')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['proof_document_id']);
        });
    }
};