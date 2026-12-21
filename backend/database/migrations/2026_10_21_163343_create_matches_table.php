<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('matches', function (Blueprint $table) {
            $table->id('match_id');
            $table->foreignId('tournament_id')->constrained('tournaments', 'tournament_id')->cascadeOnDelete();
            // Ronde 1 = babak pertama; ronde terakhir = final
            $table->unsignedTinyInteger('round');
            // Urutan pertandingan dalam satu ronde, mulai dari 1 (atas ke bawah di bagan)
            $table->unsignedSmallInteger('position');
            $table->foreignId('team_a_id')->nullable()->constrained('teams', 'team_id')->nullOnDelete();
            $table->foreignId('team_b_id')->nullable()->constrained('teams', 'team_id')->nullOnDelete();
            $table->unsignedSmallInteger('score_a')->nullable();
            $table->unsignedSmallInteger('score_b')->nullable();
            $table->foreignId('winner_id')->nullable()->constrained('teams', 'team_id')->nullOnDelete();
            $table->enum('status', ['menunggu', 'berlangsung', 'selesai'])->default('menunggu');
            // Pertandingan ronde 1 yang hanya punya satu tim: tim itu lolos otomatis
            $table->boolean('is_bye')->default(false);
            $table->dateTime('scheduled_at')->nullable();
            // Pertandingan tujuan pemenang, dan slot yang diisinya (a atau b). Kosong untuk final.
            $table->unsignedBigInteger('next_match_id')->nullable();
            $table->enum('next_slot', ['a', 'b'])->nullable();
            $table->timestamps();

            $table->unique(['tournament_id', 'round', 'position']);
        });

        Schema::table('matches', function (Blueprint $table) {
            $table->foreign('next_match_id')->references('match_id')->on('matches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matches');
    }
};