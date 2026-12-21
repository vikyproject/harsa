<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournaments', function (Blueprint $table) {
            $table->id('tournament_id');
            $table->foreignId('event_id')->constrained('events', 'event_id')->cascadeOnDelete();
            $table->string('name');
            // Nama gim yang dipertandingkan, misalnya Mobile Legends
            $table->string('game', 100);
            // Hanya gugur untuk saat ini
            $table->enum('format', ['gugur'])->default('gugur');
            // persiapan: tim didaftarkan; berjalan: bagan sudah disusun; selesai: final sudah dimainkan
            $table->enum('status', ['persiapan', 'berjalan', 'selesai'])->default('persiapan');
            $table->timestamps();

            $table->index(['event_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tournaments');
    }
};