<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risks', function (Blueprint $table) {
            $table->id('risk_id');
            $table->foreignId('event_id')->constrained('events', 'event_id')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('category', 100)->nullable();
            $table->unsignedTinyInteger('likelihood');
            $table->unsignedTinyInteger('impact');
            // Kolom turunan: dihitung database dari dua kolom di atas, tidak bisa diisi manual
            $table->unsignedTinyInteger('score')->storedAs('likelihood * impact');
            $table->text('mitigation')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users', 'user_id')->nullOnDelete();
            $table->enum('status', ['terbuka', 'dimitigasi', 'ditutup'])->default('terbuka');
            $table->timestamps();

            $table->index(['event_id', 'score']);
        });

        // Skala kemungkinan dan dampak dijaga langsung oleh database
        DB::statement(
            'ALTER TABLE risks ADD CONSTRAINT chk_risks_scale CHECK (likelihood BETWEEN 1 AND 5 AND impact BETWEEN 1 AND 5)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('risks');
    }
};