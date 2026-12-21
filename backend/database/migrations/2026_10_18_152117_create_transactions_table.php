<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id('transaction_id');
            $table->foreignId('event_id')->constrained('events', 'event_id')->cascadeOnDelete();
            $table->enum('type', ['pemasukan', 'pengeluaran']);
            $table->string('category', 100);
            $table->decimal('amount', 15, 2);
            $table->date('transaction_date');
            $table->text('description')->nullable();
            // Pemasukan yang berasal dari sponsor. Kesepakatan yang sudah dicatat tidak bisa dihapus.
            $table->foreignId('sponsorship_id')->nullable()->constrained('sponsorships', 'sponsorship_id')->restrictOnDelete();
            // Bukti transaksi. Penghubung ke tabel documents ditambahkan saat modul Dokumen dibuat.
            $table->unsignedBigInteger('proof_document_id')->nullable();
            $table->enum('status', ['menunggu', 'disetujui', 'ditolak'])->default('menunggu');
            $table->foreignId('recorded_by')->constrained('users', 'user_id')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users', 'user_id')->restrictOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['event_id', 'transaction_date']);
            $table->index(['event_id', 'type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};